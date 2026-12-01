<?php
/**
 * paiement_webhook.php — Notification serveur-à-serveur (IPN) CinetPay.
 *
 * Sécurité :
 * 1. Ne fait JAMAIS confiance au payload brut seul : appelle systématiquement
 *    l'API CinetPay /v2/payment/check pour vérifier le statut officiel.
 * 2. Vérifie le montant et la devise (XOF).
 * 3. Utilise une transaction SQL + SELECT ... FOR UPDATE pour empêcher tout double crédit.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/payment_config.php';

header('Content-Type: application/json; charset=utf-8');

// CinetPay ping parfois l'URL en GET lors de la validation du webhook
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    http_response_code(200);
    echo json_encode(['ok' => true, 'service' => 'iMots CinetPay Webhook']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'erreur' => 'Méthode non autorisée.']);
    exit;
}

$rawBody = file_get_contents('php://input') ?: '';
$data    = $_POST;
if (empty($data) && $rawBody !== '') {
    $json = json_decode($rawBody, true);
    if (is_array($json)) {
        $data = $json;
    }
}

$reference = trim((string) ($data['cpm_trans_id'] ?? $data['transaction_id'] ?? ''));
if ($reference === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erreur' => 'Référence de transaction manquante.']);
    exit;
}

$payCfg = charger_config_paiement();
if (!$payCfg['configured']) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'erreur' => 'Passerelle CinetPay non configurée.']);
    exit;
}

// Vérification optionnelle de la signature HMAC CinetPay (header x-token) si secret_key configurée
$xToken = $_SERVER['HTTP_X_TOKEN'] ?? '';
if ($payCfg['secret_key'] !== '' && $xToken !== '') {
    $hmacFields =
        ($data['cpm_site_id'] ?? '') .
        ($data['cpm_trans_id'] ?? '') .
        ($data['cpm_trans_date'] ?? '') .
        ($data['cpm_amount'] ?? '') .
        ($data['cpm_currency'] ?? '') .
        ($data['signature'] ?? '') .
        ($data['payment_method'] ?? '') .
        ($data['cel_phone_num'] ?? '') .
        ($data['cpm_phone_prefixe'] ?? '') .
        ($data['cpm_language'] ?? '') .
        ($data['cpm_version'] ?? '') .
        ($data['cpm_payment_config'] ?? '') .
        ($data['cpm_page_action'] ?? '') .
        ($data['cpm_custom'] ?? '') .
        ($data['cpm_designation'] ?? '') .
        ($data['cpm_error_message'] ?? '');
    $expected = hash_hmac('sha256', $hmacFields, $payCfg['secret_key']);
    if (!hash_equals($expected, $xToken)) {
        error_log('[iMots][CinetPay webhook] Signature HMAC invalide pour ref=' . $reference);
        http_response_code(401);
        echo json_encode(['ok' => false, 'erreur' => 'Signature invalide.']);
        exit;
    }
}

// Vérification serveur-à-serveur obligatoire auprès de CinetPay
$checkResp = cinetpay_post_json('https://api-checkout.cinetpay.com/v2/payment/check', [
    'apikey'         => $payCfg['api_key'],
    'site_id'        => $payCfg['site_id'],
    'transaction_id' => $reference,
]);

if (!$checkResp['ok'] || !is_array($checkResp['data'])) {
    error_log('[iMots][CinetPay check] Echec verification ref=' . $reference);
    http_response_code(502);
    echo json_encode(['ok' => false, 'erreur' => 'Vérification CinetPay impossible.']);
    exit;
}

$checkData   = $checkResp['data'];
$checkCode   = (string) ($checkData['code'] ?? '');
$checkStatus = strtoupper((string) ($checkData['data']['status'] ?? ''));
$paidAmount  = (int) ($checkData['data']['amount'] ?? 0);
$currency    = strtoupper((string) ($checkData['data']['currency'] ?? 'XOF'));
$methodUsed  = strtoupper((string) ($checkData['data']['payment_method'] ?? ''));
$rawToStore  = substr(json_encode($checkData), 0, 4000);

$conn = db_connect();
$conn->begin_transaction();

try {
    // Verrouillage ligne par ligne : anti double-crédit garanti
    $stTx = $conn->prepare('SELECT id, user_id, coins, montant_fcfa, statut FROM transactions WHERE reference = ? FOR UPDATE');
    $stTx->bind_param('s', $reference);
    $stTx->execute();
    $tx = $stTx->get_result()->fetch_assoc();

    if (!$tx) {
        $conn->rollback();
        $conn->close();
        http_response_code(404);
        echo json_encode(['ok' => false, 'erreur' => 'Transaction inconnue.']);
        exit;
    }

    // Déjà créditée ? On répond 200 OK de manière idempotente
    if ($tx['statut'] === 'paye') {
        $conn->commit();
        $conn->close();
        echo json_encode(['ok' => true, 'statut' => 'deja_traite']);
        exit;
    }

    $expectedAmount = (int) $tx['montant_fcfa'];

    if ($checkCode === '00' && $checkStatus === 'ACCEPTED' && $currency === 'XOF' && $paidAmount >= $expectedAmount) {
        $now = date('Y-m-d H:i:s');
        $stUpd = $conn->prepare("
            UPDATE transactions
            SET statut = 'paye',
                paid_at = ?,
                moyen_paiement = COALESCE(NULLIF(?, ''), moyen_paiement),
                raw_webhook = ?
            WHERE id = ?
        ");
        $txId = (int) $tx['id'];
        $stUpd->bind_param('sssi', $now, $methodUsed, $rawToStore, $txId);
        $stUpd->execute();

        // Créditer les pièces sur le compte du joueur
        modifier_pieces($conn, (int) $tx['user_id'], (int) $tx['coins'], 'achat_pack', $reference);

        $conn->commit();
        $conn->close();
        echo json_encode(['ok' => true, 'statut' => 'paye']);
        exit;
    }

    // Paiement refusé ou annulé
    $newStatut = in_array($checkStatus, ['REFUSED', 'CANCELED', 'CANCELLED', 'EXPIRED'], true) ? 'echoue' : 'en_attente';
    $stUpdFail = $conn->prepare('UPDATE transactions SET statut = ?, raw_webhook = ? WHERE id = ?');
    $txId = (int) $tx['id'];
    $stUpdFail->bind_param('ssi', $newStatut, $rawToStore, $txId);
    $stUpdFail->execute();

    $conn->commit();
    $conn->close();
    echo json_encode(['ok' => true, 'statut' => $newStatut]);
} catch (Throwable $e) {
    $conn->rollback();
    error_log('[iMots][CinetPay webhook] Exception : ' . $e->getMessage());
    $conn->close();
    http_response_code(500);
    echo json_encode(['ok' => false, 'erreur' => 'Erreur interne.']);
}
