<?php
/**
 * coffre.php — Coffre Quotidien (Daily Check-in 7 jours, 100 % côté serveur).
 *
 * Paliers progressifs :
 *   Jour 1 : +5  🪙 | Jour 2 : +10 🪙 | Jour 3 : +15 🪙 | Jour 4 : +20 🪙
 *   Jour 5 : +25 🪙 | Jour 6 : +35 🪙 | Jour 7 : +50 🪙
 *
 * GET  : retourne l'état du coffre (disponible aujourd'hui ?, jour actuel, paliers)
 * POST : ouvre le coffre une seule fois par jour (atomique avec FOR UPDATE)
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/security.php';

session_start();
appliquer_headers_securite(true);
header('Content-Type: application/json; charset=utf-8');

verifier_maintenance('site');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'erreur' => 'Non connecté.']);
    exit;
}

$paliers = [
    1 => 5,
    2 => 10,
    3 => 15,
    4 => 20,
    5 => 25,
    6 => 35,
    7 => 50,
];

$conn       = db_connect();
$userId     = (int) $_SESSION['user_id'];
$aujourdhui = date('Y-m-d');
$hier       = date('Y-m-d', strtotime('-1 day'));

// ============================================================
// GET : Consulter l'état du coffre quotidien
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $st = $conn->prepare('SELECT coins, daily_chest_day, daily_chest_last FROM users WHERE id = ? LIMIT 1');
    $st->bind_param('i', $userId);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $conn->close();

    $lastDate = $u['daily_chest_last'] ?? null;
    $lastDay  = (int) ($u['daily_chest_day'] ?? 0);
    $dejaPris = ($lastDate === $aujourdhui);

    if ($dejaPris) {
        $jourActuel = max(1, min(7, $lastDay));
        $prochainJour = ($jourActuel >= 7) ? 1 : ($jourActuel + 1);
    } else {
        if ($lastDate === $hier && $lastDay >= 1 && $lastDay < 7) {
            $jourActuel = $lastDay + 1;
        } else {
            $jourActuel = 1;
        }
        $prochainJour = $jourActuel;
    }

    echo json_encode([
        'ok'             => true,
        'disponible'     => !$dejaPris,
        'jour_actuel'    => $jourActuel,
        'prochain_jour'  => $prochainJour,
        'recompense_jour'=> $paliers[$jourActuel],
        'paliers'        => $paliers,
        'coins'          => (int) ($u['coins'] ?? 0),
    ]);
    exit;
}

// ============================================================
// POST : Ouvrir le coffre du jour (atomique côté serveur)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $conn->close();
    http_response_code(405);
    echo json_encode(['ok' => false, 'erreur' => 'Méthode non autorisée.']);
    exit;
}

csrf_check_ajax();

$conn->begin_transaction();
try {
    $st = $conn->prepare('SELECT coins, daily_chest_day, daily_chest_last FROM users WHERE id = ? FOR UPDATE');
    $st->bind_param('i', $userId);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();

    if (!$u) {
        $conn->rollback();
        $conn->close();
        http_response_code(404);
        echo json_encode(['ok' => false, 'erreur' => 'Utilisateur introuvable.']);
        exit;
    }

    $lastDate = $u['daily_chest_last'] ?? null;
    $lastDay  = (int) ($u['daily_chest_day'] ?? 0);

    if ($lastDate === $aujourdhui) {
        $conn->rollback();
        $conn->close();
        echo json_encode([
            'ok'         => false,
            'deja_pris'  => true,
            'erreur'     => 'Tu as déjà ouvert ton coffre aujourd\'hui ! Reviens demain 🎁',
            'coins'      => (int) $u['coins'],
            'jour_actuel'=> max(1, min(7, $lastDay)),
        ]);
        exit;
    }

    // Calcul du jour courant (1 à 7)
    if ($lastDate === $hier && $lastDay >= 1 && $lastDay < 7) {
        $jour = $lastDay + 1;
    } else {
        $jour = 1;
    }

    $recompense = $paliers[$jour];

    $upd = $conn->prepare('UPDATE users SET daily_chest_day = ?, daily_chest_last = ? WHERE id = ?');
    $upd->bind_param('isi', $jour, $aujourdhui, $userId);
    $upd->execute();

    $nouveauSolde = modifier_pieces($conn, $userId, $recompense, 'coffre_quotidien', "jour_{$jour}_{$aujourdhui}");

    $conn->commit();
    $conn->close();

    echo json_encode([
        'ok'            => true,
        'jour'          => $jour,
        'coins_gagnes'  => $recompense,
        'coins'         => $nouveauSolde,
        'paliers'       => $paliers,
        'message'       => "🎁 Coffre Jour {$jour} ouvert ! +{$recompense} 🪙 ajoutées à ton solde !",
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    error_log('[iMots][Coffre] Exception : ' . $e->getMessage());
    $conn->close();
    http_response_code(500);
    echo json_encode(['ok' => false, 'erreur' => 'Erreur serveur lors de l\'ouverture du coffre.']);
}
