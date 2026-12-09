<?php
/**
 * webhook_deploy.php — Déploiement automatique lors d'un `git push` sur GitHub.
 * Sécurisé : lit DEPLOY_SECRET depuis l'environnement ou /home/davedev/env_payment.php (jamais en dur dans Git).
 */
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Méthode non autorisée.']);
    exit;
}

$secret = (string) (getenv('DEPLOY_SECRET') ?: '');
if ($secret === '') {
    $homeDir = getenv('HOME') ?: (is_dir('/home/davedev') ? '/home/davedev' : '');
    $envFile = $homeDir ? rtrim($homeDir, '/\\') . '/env_payment.php' : '';
    if ($envFile && file_exists($envFile)) {
        $loaded = require $envFile;
        if (is_array($loaded) && !empty($loaded['DEPLOY_SECRET'])) {
            $secret = (string) $loaded['DEPLOY_SECRET'];
        }
    }
}

// Fail-closed : si aucun secret n'est configuré hors-webroot, refuser toute requête
if ($secret === '') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Webhook de déploiement désactivé.']);
    exit;
}

// Vérification HMAC-SHA256 GitHub obligatoire (timing-safe)
$sigHeader = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
$payload   = file_get_contents('php://input') ?: '';
$expected  = 'sha256=' . hash_hmac('sha256', $payload, $secret);

if ($sigHeader === '' || !hash_equals($expected, $sigHeader)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Accès refusé. Signature invalide.']);
    exit;
}

// Déploiement via Git
$repoDir = escapeshellarg(__DIR__);
$cmd     = "cd $repoDir && git fetch origin main 2>&1 && git reset --hard origin/main 2>&1";
$output  = shell_exec($cmd);

echo json_encode([
    'ok'         => true,
    'message'    => 'Déploiement terminé avec succès !',
    'timestamp'  => date('Y-m-d H:i:s'),
    'git_output' => trim($output ?? '')
]);
