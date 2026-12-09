<?php
/**
 * feedback.php — Boîte à questions, suggestions, signalements et propositions de mots vers l'Admin.
 *
 * GET  : retourne les derniers messages du joueur connecté + les réponses de l'admin.
 * POST : envoie un nouveau message à l'admin (protégé CSRF + anti-spam).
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

$conn   = db_connect();
$userId = (int) $_SESSION['user_id'];

// ============================================================
// GET : Mes messages & réponses de l'admin
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $st = $conn->prepare('
        SELECT id, categorie, message, reponse_admin, statut, created_at, repondu_at
        FROM messages_admin
        WHERE user_id = ?
        ORDER BY id DESC
        LIMIT 15
    ');
    $st->bind_param('i', $userId);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $conn->close();

    echo json_encode([
        'ok'       => true,
        'messages' => $rows,
    ]);
    exit;
}

// ============================================================
// POST : Envoyer un message à l'admin
// ============================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $conn->close();
    http_response_code(405);
    echo json_encode(['ok' => false, 'erreur' => 'Méthode non autorisée.']);
    exit;
}

csrf_check_ajax();

// Anti-spam simple : max 1 message toutes les 60 secondes par session
$now = time();
$lastSent = (int) ($_SESSION['last_feedback_ts'] ?? 0);
if (($now - $lastSent) < 60) {
    $reste = 60 - ($now - $lastSent);
    $conn->close();
    http_response_code(429);
    echo json_encode(['ok' => false, 'erreur' => "Patiente encore {$reste} seconde(s) avant d'envoyer un autre message."]);
    exit;
}

$categoriesAutorisees = ['suggestion', 'question', 'bug', 'mot_propose'];
$categorie = trim($_POST['categorie'] ?? 'suggestion');
if (!in_array($categorie, $categoriesAutorisees, true)) {
    $categorie = 'suggestion';
}

$message = trim($_POST['message'] ?? '');
$len     = mb_strlen($message, 'UTF-8');
if ($len < 5 || $len > 1000) {
    $conn->close();
    echo json_encode(['ok' => false, 'erreur' => 'Ton message doit contenir entre 5 et 1000 caractères.']);
    exit;
}

$stU = $conn->prepare('SELECT username FROM users WHERE id = ? LIMIT 1');
$stU->bind_param('i', $userId);
$stU->execute();
$uRow     = $stU->get_result()->fetch_assoc();
$username = $uRow['username'] ?? ($_SESSION['username'] ?? 'Joueur');

$stIns = $conn->prepare('INSERT INTO messages_admin (user_id, username, categorie, message, statut) VALUES (?, ?, ?, ?, \'nouveau\')');
$stIns->bind_param('isss', $userId, $username, $categorie, $message);
if (!$stIns->execute()) {
    $conn->close();
    http_response_code(500);
    echo json_encode(['ok' => false, 'erreur' => 'Impossible d\'enregistrer ton message. Réessaie.']);
    exit;
}

$_SESSION['last_feedback_ts'] = $now;
$newId = (int) $conn->insert_id;
$conn->close();

echo json_encode([
    'ok'      => true,
    'id'      => $newId,
    'message' => '✅ Merci ! Ton message a bien été envoyé à l\'équipe iMots CI.',
]);
