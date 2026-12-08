<?php
/**
 * paiement_init.php — Création d'une transaction d'achat de pièces côté serveur
 * et initialisation du paiement via l'API Jèko Africa (Wave, Orange Money, MTN, Moov).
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

// Correspondance vers les codes paymentMethod officiels de Jèko
$jekoMethodMap = [
    'WAVE'         => 'wave',
    'ORANGE_MONEY' => 'orange',
    'MTN_MOMO'     => 'mtn',
    'MOOV_MONEY'   => 'moov',
];

if ($packId <= 0 || !isset($jekoMethodMap[$moyen])) {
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
    VALUES (?, ?, ?, ?, ?, ?, 'jeko_link', 'en_attente')
");
$stIns->bind_param('siiiis', $reference, $userId, $packId, $coins, $montantFcfa, $moyen);
if (!$stIns->execute()) {
    $conn->close();
    http_response_code(500);
    echo json_encode(['ok' => false, 'erreur' => 'Impossible de créer la transaction.']);
    exit;
}

$payCfg = charger_config_paiement();
$conn->close();

// Construction directe du lien de paiement Jèko (100, 200 ou 300 FCFA) — aucune API Partenaire requise
$baseLink = trim((string) ($payCfg['payment_link'] ?? ''));
if ($baseLink === '') {
    http_response_code(500);
    echo json_encode(['ok' => false, 'erreur' => 'Lien de paiement Jèko non configuré.']);
    exit;
}

$sep        = str_contains($baseLink, '?') ? '&' : '?';
$paymentUrl = $baseLink . $sep . 'amount=' . $montantFcfa . '&reference=' . rawurlencode($reference);

echo json_encode([
    'ok'           => true,
    'mode'         => 'live',
    'reference'    => $reference,
    'payment_url'  => $paymentUrl,
    'montant_fcfa' => $montantFcfa,
    'coins'        => $coins,
    'pack_nom'     => $pack['nom'],
]);
