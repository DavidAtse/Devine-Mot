<?php
/**
 * paiement_status.php — Vérification du statut d'une transaction d'achat de pièces.
 *
 * GET  ?ref=... : retourne le statut de la transaction (avec fallback check CinetPay si live).
 * POST ref=... & action=simulate_test : (ADMIN UNIQUEMENT et uniquement si mode test actif)
 *      simule la confirmation du webhook pour tester le crédit de pièces sans débiter.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/payment_config.php';

session_start();
appliquer_headers_securite(true);
header('Content-Type: application/json; charset=utf-8');

verifier_maintenance('site');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'erreur' => 'Non connecté.']);
    exit;
}

$conn   = db_connect();
$userId = (int) $_SESSION['user_id'];
$payCfg = charger_config_paiement();

// ============================================================
// POST : Simulation en mode test (Admin uniquement)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check_ajax();

    $action    = trim($_POST['action'] ?? '');
    $reference = trim($_POST['ref'] ?? '');

    if ($action !== 'simulate_test' || $reference === '') {
        $conn->close();
        http_response_code(400);
        echo json_encode(['ok' => false, 'erreur' => 'Paramètres invalides.']);
        exit;
    }

    // Strictement réservé à l'admin ET uniquement quand le mode test est actif
    $stAdm = $conn->prepare('SELECT is_admin FROM users WHERE id = ? LIMIT 1');
    $stAdm->bind_param('i', $userId);
    $stAdm->execute();
    $admRow = $stAdm->get_result()->fetch_assoc();
    if (!$payCfg['test_mode'] || !$admRow || !(bool) $admRow['is_admin']) {
        $conn->close();
        http_response_code(403);
        echo json_encode(['ok' => false, 'erreur' => 'Action non autorisée.']);
        exit;
    }

    $conn->begin_transaction();
    try {
        $stTx = $conn->prepare('SELECT id, user_id, coins, statut FROM transactions WHERE reference = ? AND user_id = ? FOR UPDATE');
        $stTx->bind_param('si', $reference, $userId);
        $stTx->execute();
        $tx = $stTx->get_result()->fetch_assoc();

        if (!$tx) {
            $conn->rollback();
            $conn->close();
            http_response_code(404);
            echo json_encode(['ok' => false, 'erreur' => 'Transaction introuvable.']);
            exit;
        }

        if ($tx['statut'] === 'paye') {
            $solde = obtenir_solde_pieces($conn, $userId);
            $conn->commit();
            $conn->close();
            echo json_encode(['ok' => true, 'statut' => 'paye', 'coins' => $solde, 'coins_ajoutes' => 0]);
            exit;
        }

        $now = date('Y-m-d H:i:s');
        $raw = json_encode(['simulated_by_admin' => true, 'at' => $now]);
        $txId = (int) $tx['id'];
        $stUpd = $conn->prepare("UPDATE transactions SET statut = 'paye', paid_at = ?, raw_webhook = ? WHERE id = ?");
        $stUpd->bind_param('ssi', $now, $raw, $txId);
        $stUpd->execute();

        $nouveauSolde = modifier_pieces($conn, $userId, (int) $tx['coins'], 'achat_pack', $reference);
        $conn->commit();
        $conn->close();

        echo json_encode([
            'ok'            => true,
            'statut'        => 'paye',
            'coins'         => $nouveauSolde,
            'coins_ajoutes' => (int) $tx['coins'],
        ]);
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        $conn->close();
        http_response_code(500);
        echo json_encode(['ok' => false, 'erreur' => 'Erreur lors de la simulation.']);
        exit;
    }
}

// ============================================================
// GET : Consulter le statut d'une transaction
// ============================================================
$reference = trim($_GET['ref'] ?? '');
if ($reference === '') {
    $conn->close();
    http_response_code(400);
    echo json_encode(['ok' => false, 'erreur' => 'Référence manquante.']);
    exit;
}

$st = $conn->prepare('SELECT id, reference, coins, montant_fcfa, moyen_paiement, statut FROM transactions WHERE reference = ? AND user_id = ? LIMIT 1');
$st->bind_param('si', $reference, $userId);
$st->execute();
$tx = $st->get_result()->fetch_assoc();

if (!$tx) {
    $conn->close();
    http_response_code(404);
    echo json_encode(['ok' => false, 'erreur' => 'Transaction introuvable.']);
    exit;
}

// Si toujours en attente et CinetPay configuré, on vérifie directement auprès de CinetPay
if ($tx['statut'] === 'en_attente' && $payCfg['configured']) {
    $checkResp = cinetpay_post_json('https://api-checkout.cinetpay.com/v2/payment/check', [
        'apikey'         => $payCfg['api_key'],
        'site_id'        => $payCfg['site_id'],
        'transaction_id' => $reference,
    ]);
    if ($checkResp['ok'] && is_array($checkResp['data'])) {
        $code   = (string) ($checkResp['data']['code'] ?? '');
        $status = strtoupper((string) ($checkResp['data']['data']['status'] ?? ''));
        $amt    = (int) ($checkResp['data']['data']['amount'] ?? 0);
        $curr   = strtoupper((string) ($checkResp['data']['data']['currency'] ?? 'XOF'));

        if ($code === '00' && $status === 'ACCEPTED' && $curr === 'XOF' && $amt >= (int) $tx['montant_fcfa']) {
            $conn->begin_transaction();
            try {
                $stLock = $conn->prepare('SELECT id, coins, statut FROM transactions WHERE reference = ? FOR UPDATE');
                $stLock->bind_param('s', $reference);
                $stLock->execute();
                $locked = $stLock->get_result()->fetch_assoc();
                if ($locked && $locked['statut'] !== 'paye') {
                    $now = date('Y-m-d H:i:s');
                    $raw = substr(json_encode($checkResp['data']), 0, 4000);
                    $txId = (int) $locked['id'];
                    $stUpd = $conn->prepare("UPDATE transactions SET statut = 'paye', paid_at = ?, raw_webhook = ? WHERE id = ?");
                    $stUpd->bind_param('ssi', $now, $raw, $txId);
                    $stUpd->execute();
                    modifier_pieces($conn, $userId, (int) $locked['coins'], 'achat_pack', $reference);
                }
                $conn->commit();
                $tx['statut'] = 'paye';
            } catch (Throwable $e) {
                $conn->rollback();
            }
        }
    }
}

$solde = obtenir_solde_pieces($conn, $userId);
$conn->close();

echo json_encode([
    'ok'           => true,
    'reference'    => $tx['reference'],
    'statut'       => $tx['statut'],
    'coins_pack'   => (int) $tx['coins'],
    'montant_fcfa' => (int) $tx['montant_fcfa'],
    'coins'        => $solde,
]);
