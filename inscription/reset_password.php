<?php
/**
 * reset_password.php — Définition d'un nouveau mot de passe via lien sécurisé à usage unique.
 * Met à jour uniquement `users.password` : 100 % des scores, pièces, séries et rangs sont conservés.
 */
session_start();
require_once __DIR__ . '/../php/config.php';
require_once __DIR__ . '/../php/csrf.php';
require_once __DIR__ . '/../php/security.php';
appliquer_headers_securite();
verifier_maintenance('site');

$conn   = db_connect();
$erreur = '';
$token  = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));

$resetRow = null;
if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $tokenHash = hash('sha256', $token);
    $st = $conn->prepare('
        SELECT pr.id, pr.user_id, u.username
        FROM password_resets pr
        JOIN users u ON u.id = pr.user_id
        WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()
        LIMIT 1
    ');
    $st->bind_param('s', $tokenHash);
    $st->execute();
    $resetRow = $st->get_result()->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check_form();

    if (!$resetRow) {
        $erreur = '❌ Ce lien est invalide ou a expiré. Fais une nouvelle demande.';
    } else {
        $pass1 = (string) ($_POST['password'] ?? '');
        $pass2 = (string) ($_POST['password_confirm'] ?? '');

        if (strlen($pass1) < 6) {
            $erreur = '❌ Le nouveau mot de passe doit contenir au moins 6 caractères.';
        } elseif ($pass1 !== $pass2) {
            $erreur = '❌ Les deux mots de passe ne correspondent pas.';
        } else {
            $userId  = (int) $resetRow['user_id'];
            $resetId = (int) $resetRow['id'];
            $hash    = password_hash($pass1, PASSWORD_DEFAULT);

            $conn->begin_transaction();
            try {
                // Mise à jour UNIQUEMENT du mot de passe (avancement, pièces, scores et rangs intacts)
                $upd = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
                $upd->bind_param('si', $hash, $userId);
                $upd->execute();

                // Marquer le token comme utilisé + invalider les autres tokens éventuels
                $mark = $conn->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL');
                $mark->bind_param('i', $userId);
                $mark->execute();

                $conn->commit();
                $conn->close();

                header('Location: login.php?reset=1');
                exit();
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('[iMots] Erreur reset_password : ' . $e->getMessage());
                $erreur = '❌ Une erreur est survenue. Réessaie dans quelques instants.';
            }
        }
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="../favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/icons/favicon-32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="../assets/icons/icon-192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="../assets/icons/icon-180.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iMots CI – Nouveau mot de passe</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="stylesheet" href="style.css?v=4">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <meta name="theme-color" content="#0F0C07">
</head>
<body>
    <div class="bg-float-layer" aria-hidden="true">
        <span class="bg-float-item">M</span>
        <span class="bg-float-item">O</span>
        <span class="bg-float-item wax-diamond"></span>
        <span class="bg-float-item">T</span>
        <span class="bg-float-item">I</span>
    </div>
    <div class="deco deco-1"></div>
    <div class="deco deco-2"></div>
    <div class="deco deco-3"></div>

    <div class="card">
        <div class="flag-stripe"></div>

        <div class="card-header">
            <div class="logo-showcase">
                <img class="logo-img" src="../assets/logo.png" alt="iMots CI" width="240" height="137">
                <svg class="imots-svg-logo" viewBox="0 0 280 68" role="img" aria-label="iMots CI">
                    <g class="tile-group tile-1"><rect x="6" y="8" width="46" height="50" rx="12" fill="#F77F00" stroke="#FFD700" stroke-width="2"/><text x="29" y="42" text-anchor="middle" font-family="'Paytone One', sans-serif" font-size="30" fill="#FDF8F0">i</text></g>
                    <g class="tile-group tile-2"><rect x="60" y="8" width="48" height="50" rx="12" fill="#FDF8F0" stroke="#F77F00" stroke-width="2"/><text x="84" y="42" text-anchor="middle" font-family="'Paytone One', sans-serif" font-size="28" fill="#1A1008">M</text></g>
                    <g class="tile-group tile-3"><rect x="116" y="8" width="46" height="50" rx="12" fill="#009E60" stroke="#FFD700" stroke-width="2"/><text x="139" y="42" text-anchor="middle" font-family="'Paytone One', sans-serif" font-size="30" fill="#FDF8F0">o</text></g>
                    <g class="tile-group tile-4"><rect x="170" y="8" width="46" height="50" rx="12" fill="#F77F00" stroke="#FDF8F0" stroke-width="2"/><text x="193" y="42" text-anchor="middle" font-family="'Paytone One', sans-serif" font-size="30" fill="#FDF8F0">t</text></g>
                    <g class="tile-group tile-5"><rect x="224" y="8" width="46" height="50" rx="12" fill="#009E60" stroke="#FFD700" stroke-width="2"/><text x="247" y="42" text-anchor="middle" font-family="'Paytone One', sans-serif" font-size="30" fill="#FDF8F0">s</text></g>
                </svg>
                <p class="logo-slogan">Choisis ton nouveau mot de passe <span class="emoji-bounce">🔒</span></p>
            </div>
            <?php if ($resetRow): ?>
                <p>Compte : <strong><?= htmlspecialchars($resetRow['username']) ?></strong> — ton avancement reste intact !</p>
            <?php endif; ?>
        </div>

        <?php if ($erreur): ?>
            <div class="msg erreur"><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <?php if ($resetRow): ?>
            <form method="POST" autocomplete="off" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                <div class="form-group">
                    <label for="password">Nouveau mot de passe (6 car. min.)</label>
                    <div class="input-wrap">
                        <input type="password" id="password" name="password" placeholder="••••••••" required minlength="6">
                        <i class="fa-solid fa-lock"></i>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password_confirm">Confirmer le mot de passe</label>
                    <div class="input-wrap">
                        <input type="password" id="password_confirm" name="password_confirm" placeholder="••••••••" required minlength="6">
                        <i class="fa-solid fa-shield-halved"></i>
                    </div>
                </div>

                <button type="submit" class="btn-principal">✅ VALIDER MON NOUVEAU MOT DE PASSE</button>
            </form>
        <?php else: ?>
            <div class="msg erreur">
                ❌ Ce lien de réinitialisation est invalide ou a expiré (durée max : 30 min).
            </div>
            <a href="forgot_password.php" class="btn-principal" style="display:block; text-align:center; text-decoration:none; margin-top:12px;">
                📧 Demander un nouveau lien
            </a>
        <?php endif; ?>

        <div class="separator">OU</div>

        <div class="card-footer">
            <a href="login.php">← Retour à la connexion 🔥</a>
        </div>
    </div>

    <footer style="text-align:center;padding:24px 16px 32px;margin-top:16px;">
        <p style="color:rgba(232,224,212,0.25);font-size:0.75rem;">© <?= date('Y') ?> iMots CI 🇨🇮</p>
    </footer>
</body>
</html>
