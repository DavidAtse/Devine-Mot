<?php
/**
 * forgot_password.php — Demande de réinitialisation de mot de passe par email.
 * Sécurisé : CSRF, honeypot, rate-limiting, anti-énumération, token SHA-256 256 bits valable 30 min.
 * Préserve 100 % de l'avancement, des scores et des pièces du joueur.
 */
session_start();
require_once __DIR__ . '/../php/config.php';
require_once __DIR__ . '/../php/csrf.php';
require_once __DIR__ . '/../php/security.php';
appliquer_headers_securite();
verifier_maintenance('site');

$conn   = db_connect();
$erreur = '';
$succes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check_form();

    // Rate-limiting : max 3 demandes par tranche de 10 minutes
    $now = time();
    $hist = $_SESSION['reset_req_ts'] ?? [];
    $hist = array_values(array_filter($hist, static fn($ts) => ($now - (int)$ts) < 600));

    if (!empty($_POST['website'])) {
        // Honeypot anti-bot
        $succes = '📧 Si un compte correspond à cette information, un lien de réinitialisation (valable 30 min) vient d\'être envoyé par email.';
    } elseif (count($hist) >= 3) {
        $erreur = '⏳ Trop de demandes en peu de temps. Patiente quelques minutes avant de réessayer.';
    } else {
        $identifiant = trim($_POST['identifiant'] ?? '');
        if ($identifiant === '' || mb_strlen($identifiant, 'UTF-8') > 120) {
            $erreur = '❌ Entre ton adresse email ou ton pseudo.';
        } else {
            $hist[] = $now;
            $_SESSION['reset_req_ts'] = $hist;

            $stmt = $conn->prepare('SELECT id, username, email FROM users WHERE email = ? OR username = ? LIMIT 1');
            $stmt->bind_param('ss', $identifiant, $identifiant);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();

            if ($user && !empty($user['email']) && filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
                $userId    = (int) $user['id'];
                $rawToken  = bin2hex(random_bytes(32)); // 256 bits
                $tokenHash = hash('sha256', $rawToken);
                $expiresAt = date('Y-m-d H:i:s', time() + 1800); // 30 minutes

                // Invalider les anciens tokens non utilisés de cet utilisateur
                $inv = $conn->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL');
                $inv->bind_param('i', $userId);
                $inv->execute();

                // Enregistrer uniquement le hash SHA-256 du token en base
                $ins = $conn->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)');
                $ins->bind_param('iss', $userId, $tokenHash, $expiresAt);
                $ins->execute();

                // Construire l'URL absolue de réinitialisation
                $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host     = $_SERVER['HTTP_HOST'] ?? 'davedev.alwaysdata.net';
                $dir      = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/inscription/forgot_password.php')), '/');
                $resetUrl = $scheme . '://' . $host . $dir . '/reset_password.php?token=' . $rawToken;

                $safeUser = htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8');
                $safeUrl  = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');

                $subject = '=?UTF-8?B?' . base64_encode('🔑 Réinitialise ton mot de passe — iMots CI') . '?=';
                $htmlBody = '<!DOCTYPE html><html lang="fr"><body style="margin:0;padding:24px;background:#0F0C07;font-family:Arial,sans-serif;color:#FDF8F0;">'
                    . '<div style="max-width:520px;margin:0 auto;background:#1A1008;border:2px solid #F77F00;border-radius:16px;padding:28px;">'
                    . '<h2 style="margin-top:0;color:#FFD700;text-align:center;">🇨🇮 iMots CI</h2>'
                    . '<p style="font-size:15px;line-height:1.6;">Salut <strong>' . $safeUser . '</strong>,</p>'
                    . '<p style="font-size:15px;line-height:1.6;">Tu as demandé à changer ton mot de passe sur <strong>iMots CI</strong>. Pas de panique : <strong>tes victoires, tes pièces et ton rang sont 100 % intacts !</strong></p>'
                    . '<p style="text-align:center;margin:28px 0;">'
                    . '<a href="' . $safeUrl . '" style="display:inline-block;padding:14px 26px;background:#009E60;color:#ffffff;text-decoration:none;font-weight:bold;border-radius:10px;font-size:15px;">🔑 Choisir un nouveau mot de passe</a>'
                    . '</p>'
                    . '<p style="font-size:13px;color:#B8A99A;line-height:1.5;">Ce lien est valable <strong>30 minutes</strong> et utilisable une seule fois. Si tu n\'es pas à l\'origine de cette demande, ignore simplement cet email.</p>'
                    . '<p style="font-size:12px;color:#8a7b6d;word-break:break-all;">Lien direct : ' . $safeUrl . '</p>'
                    . '</div></body></html>';

                $headers = [
                    'MIME-Version: 1.0',
                    'Content-Type: text/html; charset=UTF-8',
                    'From: iMots CI <davedev@alwaysdata.net>',
                    'Reply-To: davedev@alwaysdata.net',
                ];

                $sent = @mail($user['email'], $subject, $htmlBody, implode("\r\n", $headers));
                if (!$sent) {
                    error_log('[iMots] Echec envoi mail reset pour user_id=' . $userId);
                }
            }

            // Message identique que le compte existe ou non (anti-énumération)
            $succes = '📧 Si un compte correspond à cette information, un lien de réinitialisation (valable 30 min) vient d\'être envoyé par email. Pense à vérifier tes spams !';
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
    <title>iMots CI – Mot de passe oublié</title>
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
        <span class="bg-float-item wax-tri"></span>
        <span class="bg-float-item">A</span>
        <span class="bg-float-item">W</span>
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
                <p class="logo-slogan">Récupère ton compte sans rien perdre <span class="emoji-bounce">🔑</span></p>
            </div>
            <p>Mot de passe oublié ? Entre ton email ou ton pseudo :</p>
        </div>

        <?php if ($erreur): ?>
            <div class="msg erreur"><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>
        <?php if ($succes): ?>
            <div class="msg succes"><?= htmlspecialchars($succes) ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="off" novalidate>
            <?= csrf_field() ?>
            <div style="position:absolute;left:-9999px;top:-9999px;opacity:0;" aria-hidden="true" tabindex="-1">
                <label for="website">Ne pas remplir</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="form-group">
                <label for="identifiant">Email ou Pseudo</label>
                <div class="input-wrap">
                    <input
                        type="text"
                        id="identifiant"
                        name="identifiant"
                        placeholder="ton@email.com ou ton pseudo"
                        required
                        maxlength="120"
                        value="<?= isset($_POST['identifiant']) ? htmlspecialchars($_POST['identifiant']) : '' ?>"
                    >
                    <i class="fa-solid fa-envelope"></i>
                </div>
            </div>

            <button type="submit" class="btn-principal">📧 RECEVOIR LE LIEN</button>
        </form>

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
