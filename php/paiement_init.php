<?php
/**
 * paiement_init.php — Création d'une transaction d'achat de pièces côté serveur
 * et initialisation du paiement via CinetPay v2 (Wave, Orange Money, Moov, MTN).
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'erreur' => 'Méthode non autorisée.']);
    exit;
}

csrf_check_ajax();

$packId = (int) ($_POST['pack_id'] ?? 0);
$moyen  = strtoupper(trim($_POST['moyen_paiement'] ?? ''));

$moyensAutorises = ['WAVE', 'ORANGE_MONEY', 'MOOV_MONEY', 'MTN_MOMO'];
if ($packId <= 0 || !in_array($moyen, $moyensAutorises, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erreur' => 'Pack ou moyen de paiement invalide.']);
    exit;
}

$conn   = db_connect();
$userId = (int) $_SESSION['user_id'];

// Lire le pack depuis la BDD (ne JAMAIS faire confiance au prix envoyé par le client)
$stP = $conn->prepare('SELECT id, code, nom, coins, prix_fcfa FROM coin_packs WHERE id = ? AND actif = 1 LIMIT 1');
$stP->bind_param('i', $packId);
$stP->execute();
$pack = $stP->get_result()->fetch_assoc();

if (!$pack) {
    $conn->close();
    http_response_code(404);
    echo json_encode(['ok' => false, 'erreur' => 'Pack introuvable ou inactif.']);
    exit;
}

// Infos joueur
$stU = $conn->prepare('SELECT username, email, is_admin FROM users WHERE id = ? LIMIT 1');
$stU->bind_param('i', $userId);
$stU->execute();
$user = $stU->get_result()->fetch_assoc();
if (!$user) {
    $conn->close();
    http_response_code(404);
    echo json_encode(['ok' => false, 'erreur' => 'Utilisateur introuvable.']);
    exit;
}

$coins       = (int) $pack['coins'];
$montantFcfa = (int) $pack['prix_fcfa'];
$reference   = 'IMOTS_' . date('YmdHis') . '_' . $userId . '_' . strtoupper(bin2hex(random_bytes(4)));

// Enregistrer la transaction en attente côté serveur
$stIns = $conn->prepare("
    INSERT INTO transactions (reference, user_id, pack_id, coins, montant_fcfa, moyen_paiement, provider, statut)
    VALUES (?, ?, ?, ?, ?, ?, 'cinetpay', 'en_attente')
");
$stIns->bind_param('siiiis', $reference, $userId, $packId, $coins, $montantFcfa, $moyen);
if (!$stIns->execute()) {
    $conn->close();
    http_response_code(500);
    echo json_encode(['ok' => false, 'erreur' => 'Impossible de créer la transaction.']);
    exit;
}

$payCfg  = charger_config_paiement();
$baseUrl = url_base_site();

// Si CinetPay n'est pas encore configuré (clés API absentes), bascule propre en mode test
if (!$payCfg['configured']) {
    $conn->close();
    echo json_encode([
        'ok'           => true,
        'mode'         => 'test',
        'reference'    => $reference,
        'pack_nom'     => $pack['nom'],
        'coins'        => $coins,
        'montant_fcfa' => $montantFcfa,
        'moyen'        => $moyen,
        'can_simulate' => (bool) ($user['is_admin'] ?? false),
        'message'      => 'Mode Test actif : les clés API CinetPay ne sont pas encore configurées sur le serveur.',
    ]);
    exit;
}

// Appel API CinetPay v2 (https://api-checkout.cinetpay.com/v2/payment)
$payload = [
    'apikey'              => $payCfg['api_key'],
    'site_id'             => $payCfg['site_id'],
    'transaction_id'      => $reference,
    'amount'              => $montantFcfa,
    'currency'            => 'XOF',
    'description'         => "iMots CI - {$pack['nom']} ({$coins} pieces)",
    'notify_url'          => $baseUrl . '/php/paiement_webhook.php',
    'return_url'          => $baseUrl . '/?payment_ref=' . rawurlencode($reference),
    'channels'            => 'MOBILE_MONEY',
    'lang'                => 'fr',
    'metadata'            => json_encode([
        'user_id' => $userId,
        'pack_id' => $packId,
        'moyen'   => $moyen,
    ]),
    'customer_id'         => (string) $userId,
    'customer_name'       => $user['username'],
    'customer_surname'    => $user['username'],
    'customer_email'      => $user['email'] ?: 'joueur@imots.ci',
    'customer_country'    => 'CI',
];

$resp = cinetpay_post_json('https://api-checkout.cinetpay.com/v2/payment', $payload);
$data = $resp['data'] ?? null;

if (!$resp['ok'] || !is_array($data) || (($data['code'] ?? '') !== '201') || empty($data['data']['payment_url'])) {
    $errMsg = $data['message'] ?? $data['description'] ?? ($resp['error'] ?? 'Erreur de communication avec CinetPay.');
    error_log('[iMots][CinetPay init] Echec ref=' . $reference . ' : ' . json_encode($resp));

    $stFail = $conn->prepare("UPDATE transactions SET statut = 'echoue', raw_webhook = ? WHERE reference = ?");
    $rawErr = substr((string) ($resp['raw'] ?? $errMsg), 0, 2000);
    $stFail->bind_param('ss', $rawErr, $reference);
    $stFail->execute();
    $conn->close();

    http_response_code(502);
    echo json_encode([
        'ok'     => false,
        'erreur' => 'Impossible d\'ouvrir le paiement CinetPay : ' . $errMsg,
    ]);
    exit;
}

$paymentUrl   = (string) $data['data']['payment_url'];
$paymentToken = (string) ($data['data']['payment_token'] ?? '');

if ($paymentToken !== '') {
    $stTok = $conn->prepare('UPDATE transactions SET provider_tx_id = ? WHERE reference = ?');
    $stTok->bind_param('ss', $paymentToken, $reference);
    $stTok->execute();
}

$conn->close();

echo json_encode([
    'ok'           => true,
    'mode'         => 'live',
    'reference'    => $reference,
    'payment_url'  => $paymentUrl,
    'montant_fcfa' => $montantFcfa,
    'coins'        => $coins,
]);
