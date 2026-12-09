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

error_log('[iMots][Jeko webhook] Reçu event=' . ($_SERVER['HTTP_JEKO_EVENT'] ?? 'none') . ' body=' . substr($rawBody, 0, 500));

$payCfg = charger_config_paiement();

// Vérification obligatoire de la signature HMAC-SHA256 Jèko (fail-closed en production)
$signature = $_SERVER['HTTP_JEKO_SIGNATURE'] ?? $_SERVER['HTTP_X_JEKO_SIGNATURE'] ?? '';
if ($payCfg['webhook_secret'] === '') {
    if (empty($payCfg['test_mode'])) {
        error_log('[iMots][Jeko webhook] JEKO_WEBHOOK_SECRET non configuré en production.');
        http_response_code(503);
        echo json_encode(['ok' => false, 'erreur' => 'Webhook non configuré.']);
        exit;
    }
} else {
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

// Extraction de la référence, du statut, du storeId et du montant (doc officielle Jèko)
$jekoEvent    = strtolower(trim((string) ($_SERVER['HTTP_JEKO_EVENT'] ?? '')));
$dataNode     = (isset($payload['data']) && is_array($payload['data'])) ? $payload['data'] : $payload;
$reference    = trim((string) ($dataNode['reference'] ?? $payload['reference'] ?? ''));
$providerTxId = trim((string) ($dataNode['id'] ?? $payload['id'] ?? ''));
$storeIdRecv  = trim((string) ($dataNode['storeId'] ?? $payload['storeId'] ?? ''));
$status       = strtolower(trim((string) ($dataNode['status'] ?? $payload['status'] ?? $payload['event'] ?? $jekoEvent)));

// Vérifier que le webhook appartient bien au magasin iMots game si storeId est fourni
if ($storeIdRecv !== '' && !empty($payCfg['store_id']) && !hash_equals($payCfg['store_id'], $storeIdRecv)) {
    http_response_code(200);
    echo json_encode(['ok' => true, 'statut' => 'ignore_autre_magasin']);
    exit;
}

// Jèko envoie amount: { amount: 10000, currency: 'XOF' } (en centimes : 10000 = 100 FCFA)
$amountFcfa = 0;
if (isset($dataNode['amountCents'])) {
    $amountFcfa = intdiv((int) $dataNode['amountCents'], 100);
} elseif (isset($payload['amountCents'])) {
    $amountFcfa = intdiv((int) $payload['amountCents'], 100);
} elseif (isset($dataNode['amount']) && is_array($dataNode['amount'])) {
    $rawAmt = (int) ($dataNode['amount']['amount'] ?? 0);
    $amountFcfa = ($rawAmt >= 1000 && $rawAmt % 100 === 0) ? intdiv($rawAmt, 100) : $rawAmt;
} else {
    $rawAmt = (int) ($dataNode['amount'] ?? $payload['amount'] ?? $dataNode['totalAmount'] ?? 0);
    $amountFcfa = ($rawAmt >= 1000 && $rawAmt % 100 === 0) ? intdiv($rawAmt, 100) : $rawAmt;
}

$methodUsed = strtoupper(trim((string) ($dataNode['paymentMethod'] ?? $payload['paymentMethod'] ?? '')));

$isSuccess = in_array($status, ['success', 'successful', 'paid', 'completed', 'succeeded', 'payment.success', 'transaction.completed', 'transaction_completed'], true)
          || in_array($jekoEvent, ['transaction_completed', 'transaction.completed', 'payment.success'], true);
$isFailed  = in_array($status, ['failed', 'error', 'cancelled', 'canceled', 'expired', 'refused', 'payment.failed', 'transaction_failed'], true);

if ($reference === '' && $providerTxId === '' && $amountFcfa <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erreur' => 'Données de transaction insuffisantes.']);
    exit;
}

$conn = db_connect();
$conn->begin_transaction();

try {
    $tx = null;

    // 1. Recherche exacte par reference
    if ($reference !== '') {
        $stTx = $conn->prepare('SELECT id, reference, user_id, coins, montant_fcfa, statut FROM transactions WHERE reference = ? FOR UPDATE');
        $stTx->bind_param('s', $reference);
        $stTx->execute();
        $tx = $stTx->get_result()->fetch_assoc();
    }

    // 2. Sinon par provider_tx_id
    if (!$tx && $providerTxId !== '') {
        $stTx = $conn->prepare('SELECT id, reference, user_id, coins, montant_fcfa, statut FROM transactions WHERE provider_tx_id = ? FOR UPDATE');
        $stTx->bind_param('s', $providerTxId);
        $stTx->execute();
        $tx = $stTx->get_result()->fetch_assoc();
    }

    // 3. Sinon (Lien de paiement Jèko) : dernière transaction en_attente correspondant au montant (dans les 2 dernières heures)
    if (!$tx && $amountFcfa > 0) {
        $stTx = $conn->prepare("
            SELECT id, reference, user_id, coins, montant_fcfa, statut
            FROM transactions
            WHERE statut = 'en_attente'
              AND montant_fcfa = ?
              AND created_at >= DATE_SUB(NOW(), INTERVAL 2 HOUR)
            ORDER BY id DESC
            LIMIT 1
            FOR UPDATE
        ");
        $stTx->bind_param('i', $amountFcfa);
        $stTx->execute();
        $tx = $stTx->get_result()->fetch_assoc();
    }

    if (!$tx) {
        $conn->rollback();
        $conn->close();
        // Répondre 200 OK si c'est un autre paiement du magasin (ex: un don) pour éviter les retries Jèko
        http_response_code(200);
        echo json_encode(['ok' => true, 'statut' => 'ignore_aucune_commande_en_attente']);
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
