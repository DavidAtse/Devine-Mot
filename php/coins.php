<?php
/**
 * coins.php — Retourne le solde de pièces, la série, les packs de la boutique
 * et les indices déjà achetés pour le créneau courant (100% lecture serveur).
 */
require_once __DIR__ . '/config.php';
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

$conn       = db_connect();
$userId     = (int) $_SESSION['user_id'];
$aujourdhui = date('Y-m-d');
$creneau    = creneau_actuel();

// Solde & série de l'utilisateur
$stU = $conn->prepare('SELECT coins, streak_jours, last_win_date, is_admin FROM users WHERE id = ?');
$stU->bind_param('i', $userId);
$stU->execute();
$uRow = $stU->get_result()->fetch_assoc();

$coins       = $uRow ? (int) $uRow['coins'] : 0;
$streakJours = $uRow ? (int) $uRow['streak_jours'] : 0;
$isAdmin     = $uRow ? (bool) $uRow['is_admin'] : false;

// Packs actifs
$packs = [];
$resP = $conn->query('SELECT id, code, nom, coins, prix_fcfa, badge FROM coin_packs WHERE actif = 1 ORDER BY ordre ASC, prix_fcfa ASC');
if ($resP) {
    while ($p = $resP->fetch_assoc()) {
        $packs[] = [
            'id'        => (int) $p['id'],
            'code'      => $p['code'],
            'nom'       => $p['nom'],
            'coins'     => (int) $p['coins'],
            'prix_fcfa' => (int) $p['prix_fcfa'],
            'badge'     => $p['badge'],
        ];
    }
}

// Indices déjà achetés sur ce créneau (sync multi-appareils)
$indicesLettres = [];
$indiceDef      = null;
$stI = $conn->prepare('SELECT type_indice, position_lettre, valeur FROM indices_utilises WHERE user_id = ? AND date_jour = ? AND creneau = ? ORDER BY id ASC');
$stI->bind_param('isi', $userId, $aujourdhui, $creneau);
$stI->execute();
$resI = $stI->get_result();
while ($rowI = $resI->fetch_assoc()) {
    if ($rowI['type_indice'] === 'lettre' && $rowI['position_lettre'] !== null) {
        $indicesLettres[(string) $rowI['position_lettre']] = $rowI['valeur'];
    } elseif ($rowI['type_indice'] === 'definition') {
        $indiceDef = $rowI['valeur'];
    }
}

$payCfg = charger_config_paiement();
$conn->close();

echo json_encode([
    'ok'                 => true,
    'coins'              => $coins,
    'streak_jours'       => $streakJours,
    'cout_lettre'        => COINS_COST_LETTRE,
    'cout_definition'    => COINS_COST_DEFINITION,
    'reward_victoire'    => COINS_REWARD_VICTOIRE,
    'packs'              => $packs,
    'indices_lettres'    => (object) $indicesLettres,
    'indice_definition'  => $indiceDef,
    'paiement_test_mode' => $payCfg['test_mode'],
    'is_admin'           => $isAdmin,
]);
