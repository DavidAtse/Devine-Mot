<?php
session_start();
require_once __DIR__ . '/../php/config.php';
require_once __DIR__ . '/../php/csrf.php';
require_once __DIR__ . '/../php/security.php';
appliquer_headers_securite();

// Si le site est en maintenance et qu'il ne s'agit pas d'un accès administrateur explicite (?admin=1)
if (!isset($_GET['admin']) && !isset($_GET['admin_bypass'])) {
    verifier_maintenance('site');
}

$conn = db_connect();

$erreur = '';
$succes = '';

// Message de bienvenue après inscription ou réinitialisation mot de passe
if (isset($_GET['nouveau'])) {
    $succes = '✅ Compte créé avec succès, connecte-toi !';
} elseif (isset($_GET['reset'])) {
    $succes = '✅ Mot de passe modifié ! Ton avancement et tes pièces sont intacts. Connecte-toi !';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // --- CSRF ---
    csrf_check_form();

    // --- Rate-limiting simple via session ---
    $now = time();
    if (!isset($_SESSION['login_attempts'])) $_SESSION['login_attempts'] = 0;
    if (!isset($_SESSION['login_lockout']))  $_SESSION['login_lockout']  = 0;

    if ($_SESSION['login_lockout'] > $now) {
        $reste = ceil(($_SESSION['login_lockout'] - $now) / 60);
        $erreur = "Trop de tentatives. Réessaie dans {$reste} minute(s).";
    } else {

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        // Honeypot anti-bot : le champ "website" doit rester vide
        if (!empty($_POST['website'])) {
            // Un bot a rempli le champ caché → on ignore silencieusement
            $erreur = '❌ Pseudo ou mot de passe incorrect.';
        } elseif ($username === '' || $password === '') {
            $erreur = '❌ Pseudo (ou email) et mot de passe requis.';
        } else {
            $stmt = $conn->prepare('SELECT id, username, password, is_admin FROM users WHERE username = ? OR email = ?');
            $stmt->bind_param('ss', $username, $username);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();

            // Message identique que l'utilisateur existe ou non → anti-énumération
            if ($user && password_verify($password, $user['password'])) {
                $estAdmin = (bool) ($user['is_admin'] ?? false);

                // Si le site est suspendu/en maintenance, SEUL l'administrateur peut se connecter
                if (maintenance_est_active('site') && !$estAdmin) {
                    $erreur = '⛔ Accès refusé : Seul l\'administrateur peut se connecter pendant la maintenance du site.';
                } else {
                    $_SESSION['user_id']  = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['is_admin'] = $estAdmin;
                    if ($estAdmin) {
                        $_SESSION['admin_bypass'] = true;
                    }
                    $_SESSION['login_attempts'] = 0;
                    session_regenerate_id(true); // Prévenir la fixation de session
                    header('Location: ../index.php');
                    exit();
                }
            } else {
                $_SESSION['login_attempts']++;
                if ($_SESSION['login_attempts'] >= 5) {
                    $_SESSION['login_lockout']  = $now + 10 * 60; // 10 min
                    $_SESSION['login_attempts'] = 0;
                    $erreur = '❌ Trop de tentatives. Compte bloqué 10 minutes.';
                } else {
                    $erreur = '❌ Pseudo ou mot de passe incorrect.';
                }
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
    <title>iMots CI – Connexion</title>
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
        <span class="bg-float-item wax-diamond"></span>
        <span class="bg-float-item">Z</span>
    </div>
    <div class="deco deco-1"></div>
    <div class="deco deco-2"></div>
    <div class="deco deco-3"></div>

    <div class="card">
        <div class="flag-stripe"></div>

        <div class="card-header">
            <div class="logo-showcase">
                <img class="logo-img" src="../assets/logo.png" alt="iMots CI - Les mots d'ici, un défi chaque jour" width="240" height="137">
                <svg class="imots-svg-logo" viewBox="0 0 280 68" role="img" aria-label="iMots CI">
                    <g class="tile-group tile-1">
                        <rect x="6" y="8" width="46" height="50" rx="12" fill="#F77F00" stroke="#FFD700" stroke-width="2"/>
                        <text x="29" y="42" text-anchor="middle" font-family="'Paytone One', sans-serif" font-size="30" fill="#FDF8F0">i</text>
                    </g>
                    <g class="tile-group tile-2">
                        <rect x="60" y="8" width="48" height="50" rx="12" fill="#FDF8F0" stroke="#F77F00" stroke-width="2"/>
                        <text x="84" y="42" text-anchor="middle" font-family="'Paytone One', sans-serif" font-size="28" fill="#1A1008">M</text>
                    </g>
                    <g class="tile-group tile-3">
                        <rect x="116" y="8" width="46" height="50" rx="12" fill="#009E60" stroke="#FFD700" stroke-width="2"/>
                        <text x="139" y="42" text-anchor="middle" font-family="'Paytone One', sans-serif" font-size="30" fill="#FDF8F0">o</text>
                    </g>
                    <g class="tile-group tile-4">
                        <rect x="170" y="8" width="46" height="50" rx="12" fill="#F77F00" stroke="#FDF8F0" stroke-width="2"/>
                        <text x="193" y="42" text-anchor="middle" font-family="'Paytone One', sans-serif" font-size="30" fill="#FDF8F0">t</text>
                    </g>
                    <g class="tile-group tile-5">
                        <rect x="224" y="8" width="46" height="50" rx="12" fill="#009E60" stroke="#FFD700" stroke-width="2"/>
                        <text x="247" y="42" text-anchor="middle" font-family="'Paytone One', sans-serif" font-size="30" fill="#FDF8F0">s</text>
                    </g>
                </svg>
                <p class="logo-slogan">Les mots d'ici, un défi chaque jour <span class="emoji-bounce">🇨🇮</span></p>
            </div>
            <p>Connecte-toi pour jouer <span class="emoji-bounce">🥁</span></p>
        </div>

        <?php if (isset($_GET['admin'])): ?>
            <div class="msg" style="background:rgba(247,127,0,0.15); border:1px solid var(--orange); color:var(--orange); font-size:0.85rem; padding:10px 14px; border-radius:10px; margin-bottom:16px;">
                <i class="fa-solid fa-shield-halved"></i> <strong>Espace Équipe Technique</strong> (Site en maintenance)
            </div>
        <?php endif; ?>

        <?php if ($erreur): ?>
            <div class="msg erreur"><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>
        <?php if ($succes): ?>
            <div class="msg succes"><?= htmlspecialchars($succes) ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="off" novalidate>
            <?= csrf_field() ?>
            <!-- Honeypot anti-bot (ne pas supprimer) -->
            <div style="position:absolute;left:-9999px;top:-9999px;opacity:0;" aria-hidden="true" tabindex="-1">
                <label for="website">Ne pas remplir</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="form-group">
                <label for="username">Pseudo ou Email</label>
                <div class="input-wrap">
                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Ton pseudo ou adresse email"
                        required
                        maxlength="100"
                        value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>"
                    >
                    <i class="fa-solid fa-user"></i>
                </div>
            </div>

            <div class="form-group">
                <label for="password">Mot de passe</label>
                <div class="input-wrap">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="••••••••"
                        required
                    >
                    <i class="fa-solid fa-lock"></i>
                </div>
                <div style="text-align:right; margin-top:8px;">
                    <a href="forgot_password.php" style="color:var(--orange); font-size:0.86rem; font-weight:700; text-decoration:none;">
                        🔑 Mot de passe oublié ?
                    </a>
                </div>
            </div>

            <button type="submit" class="btn-principal">🔥 ENTRER AU JEU</button>
        </form>

        <div class="separator">OU</div>

        <div class="card-footer">
            <?php if (maintenance_est_active('inscriptions')): ?>
                <span style="color:rgba(253,248,240,0.6); font-size:0.9rem;">
                    Inscriptions momentanément suspendues 🚧 <br>
                    <a href="register.php" style="color:var(--orange); font-weight:700;">Voir l'annonce</a>
                </span>
            <?php else: ?>
                Pas encore inscrit ? <a href="register.php">Créer un compte 🚀</a>
            <?php endif; ?>
        </div>
    </div>

    <footer style="text-align:center;padding:24px 16px 32px;margin-top:16px;">
        <nav aria-label="Liens légaux" style="display:flex;justify-content:center;gap:20px;flex-wrap:wrap;">
            <a href="../legal/confidentialite.php" style="color:rgba(232,224,212,0.45);font-size:0.8rem;text-decoration:none;">🔒 Confidentialité</a>
            <a href="../legal/conditions.php"      style="color:rgba(232,224,212,0.45);font-size:0.8rem;text-decoration:none;">📜 CGU</a>
            <a href="../legal/cookies.php"         style="color:rgba(232,224,212,0.45);font-size:0.8rem;text-decoration:none;">🍪 Cookies</a>
        </nav>
        <p style="color:rgba(232,224,212,0.25);font-size:0.75rem;margin-top:10px;">© <?= date('Y') ?> iMots CI 🇨🇮</p>
    </footer>
</body>
</html>
