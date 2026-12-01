<?php
/**
 * paiement_webhook.php — Notification serveur-à-serveur (Webhook) Jèko Africa.
 *
 * Sécurité :
 * 1. Vérifie la signature HMAC-SHA256 (`Jeko-Signature`) avec `JEKO_WEBHOOK_SECRET`.
 * 2. Vérifie le statut officiel de paiement et le montant.
 * 3. Utilise une transaction SQL + SELECT ... FOR UPDATE pour empêcher tout double crédit.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/payment_config.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    http_response_code(200);
    echo json_encode(['ok' => true, 'service' => 'iMots Jeko Coins Webhook']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'erreur' => 'Méthode non autorisée.']);
    exit;
}

$rawBody = file_get_contents('php://input') ?: '';
if ($rawBody === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erreur' => 'Corps de requête vide.']);
    exit;
}

$payCfg = charger_config_paiement();

// Vérification obligatoire de la signature HMAC-SHA256 Jèko si secret configuré
$signature = $_SERVER['HTTP_JEKO_SIGNATURE'] ?? $_SERVER['HTTP_X_JEKO_SIGNATURE'] ?? '';
if ($payCfg['webhook_secret'] !== '') {
    if ($signature === '') {
        error_log('[iMots][Jeko webhook] En-tête Jeko-Signature manquant.');
        http_response_code(401);
        echo json_encode(['ok' => false, 'erreur' => 'Signature manquante.']);
        exit;
    }
    $expected = hash_hmac('sha256', $rawBody, $payCfg['webhook_secret']);
    if (!hash_equals($expected, $signature)) {
        error_log('[iMots][Jeko webhook] Signature HMAC invalide.');
        http_response_code(401);
        echo json_encode(['ok' => false, 'erreur' => 'Signature invalide.']);
        exit;
    }
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erreur' => 'JSON invalide.']);
    exit;
}

// Extraction de la référence, du statut et du montant (racine ou sous-objet data)
$dataNode     = (isset($payload['data']) && is_array($payload['data'])) ? $payload['data'] : $payload;
$reference    = trim((string) ($dataNode['reference'] ?? $payload['reference'] ?? ''));
$providerTxId = trim((string) ($dataNode['id'] ?? $payload['id'] ?? ''));
$status       = strtolower(trim((string) ($dataNode['status'] ?? $payload['status'] ?? $payload['event'] ?? '')));
$amountCents  = (int) ($dataNode['amountCents'] ?? $payload['amountCents'] ?? 0);
$amountFcfa   = $amountCents > 0 ? intdiv($amountCents, 100) : (int) ($dataNode['amount'] ?? $payload['amount'] ?? 0);
$methodUsed   = strtoupper(trim((string) ($dataNode['paymentMethod'] ?? $payload['paymentMethod'] ?? '')));

if ($reference === '' && $providerTxId === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erreur' => 'Référence introuvable dans le webhook.']);
    exit;
}

$isSuccess = in_array($status, ['success', 'successful', 'paid', 'completed', 'succeeded', 'payment.success', 'transaction.completed'], true);
$isFailed  = in_array($status, ['failed', 'error', 'cancelled', 'canceled', 'expired', 'refused', 'payment.failed'], true);

$conn = db_connect();
$conn->begin_transaction();

try {
    if ($reference !== '') {
        $stTx = $conn->prepare('SELECT id, user_id, coins, montant_fcfa, statut FROM transactions WHERE reference = ? FOR UPDATE');
        $stTx->bind_param('s', $reference);
    } else {
        $stTx = $conn->prepare('SELECT id, user_id, coins, montant_fcfa, statut FROM transactions WHERE provider_tx_id = ? FOR UPDATE');
        $stTx->bind_param('s', $providerTxId);
    }
    $stTx->execute();
    $tx = $stTx->get_result()->fetch_assoc();

    if (!$tx) {
        $conn->rollback();
        $conn->close();
        http_response_code(404);
        echo json_encode(['ok' => false, 'erreur' => 'Transaction inconnue.']);
        exit;
    }

    // Idempotence : déjà payée -> on ne recrédite jamais deux fois
    if ($tx['statut'] === 'paye') {
        $conn->commit();
        $conn->close();
        echo json_encode(['ok' => true, 'statut' => 'deja_traite']);
        exit;
    }

    $txId       = (int) $tx['id'];
    $rawToStore = substr($rawBody, 0, 4000);

    if ($isSuccess && ($amountFcfa === 0 || $amountFcfa >= (int) $tx['montant_fcfa'])) {
        $now = date('Y-m-d H:i:s');
        $stUpd = $conn->prepare("
            UPDATE transactions
            SET statut = 'paye',
                paid_at = ?,
                provider_tx_id = COALESCE(NULLIF(?, ''), provider_tx_id),
                moyen_paiement = COALESCE(NULLIF(?, ''), moyen_paiement),
                raw_webhook = ?
            WHERE id = ?
        ");
        $stUpd->bind_param('ssssi', $now, $providerTxId, $methodUsed, $rawToStore, $txId);
        $stUpd->execute();

        modifier_pieces($conn, (int) $tx['user_id'], (int) $tx['coins'], 'achat_pack', $reference ?: $providerTxId);

        $conn->commit();
        $conn->close();
        echo json_encode(['ok' => true, 'statut' => 'paye']);
        exit;
    }

    if ($isFailed) {
        $stUpdFail = $conn->prepare("UPDATE transactions SET statut = 'echoue', raw_webhook = ? WHERE id = ?");
        $stUpdFail->bind_param('si', $rawToStore, $txId);
        $stUpdFail->execute();
        $conn->commit();
        $conn->close();
        echo json_encode(['ok' => true, 'statut' => 'echoue']);
        exit;
    }

    $conn->commit();
    $conn->close();
    echo json_encode(['ok' => true, 'statut' => 'en_attente']);
} catch (Throwable $e) {
    $conn->rollback();
    error_log('[iMots][Jeko webhook] Exception : ' . $e->getMessage());
    $conn->close();
    http_response_code(500);
    echo json_encode(['ok' => false, 'erreur' => 'Erreur interne.']);
}
