<?php
session_start();
require_once __DIR__ . '/../php/config.php';
require_once __DIR__ . '/../php/csrf.php';
require_once __DIR__ . '/../php/security.php';
appliquer_headers_securite();

// Vérification de la suspension des inscriptions / mode maintenance
verifier_maintenance('inscriptions');

$conn = db_connect();

$erreur = '';

// Gestion du lien de parrainage (?ref=PSEUDO)
$refCode = trim($_GET['ref'] ?? $_POST['ref'] ?? ($_SESSION['pending_ref'] ?? ''));
$parrainId = null;
$parrainNom = '';
if ($refCode !== '' && preg_match('/^[a-zA-Z0-9_\-]{2,30}$/', $refCode)) {
    $stRef = $conn->prepare('SELECT id, username FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1');
    $stRef->bind_param('s', $refCode);
    $stRef->execute();
    $refRow = $stRef->get_result()->fetch_assoc();
    if ($refRow) {
        $parrainId  = (int) $refRow['id'];
        $parrainNom = $refRow['username'];
        $_SESSION['pending_ref'] = $parrainNom;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // --- CSRF ---
    csrf_check_form();

    // --- Rate-limiting (anti-spam mass register) ---
    $now = time();
    if (!isset($_SESSION['reg_lockout'])) $_SESSION['reg_lockout'] = 0;
    if (!isset($_SESSION['reg_attempts'])) $_SESSION['reg_attempts'] = 0;

    if ($_SESSION['reg_lockout'] > $now) {
        $reste = ceil(($_SESSION['reg_lockout'] - $now) / 60);
        $erreur = "Trop de tentatives. Réessaie dans {$reste} minute(s).";
    } else {
        $username = trim($_POST['username'] ?? '');
        $email    = trim($_POST['email']    ?? '');
        $password = $_POST['password']      ?? '';

        // Honeypot anti-bot : le champ "website" doit rester vide
        if (!empty($_POST['website'])) {
            $erreur = '❌ Inscription invalide.';
        } elseif ($username === '' || $email === '' || $password === '') {
            $erreur = '❌ Tous les champs sont obligatoires.';
    } elseif (mb_strlen($username) < 2 || mb_strlen($username) > 30) {
        $erreur = '❌ Le pseudo doit faire entre 2 et 30 caractères.';
    } elseif (!preg_match('/^[a-zA-Z0-9_\-]+$/', $username)) {
        $erreur = '❌ Pseudo invalide (lettres, chiffres, tirets et underscores uniquement).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreur = '❌ Adresse email invalide.';
    } elseif (strlen($email) > 100) {
        $erreur = '❌ Email trop long.';
    } elseif (mb_strlen($password) < 6) {
        $erreur = '❌ Le mot de passe doit faire au moins 6 caractères.';
    } else {
        // Vérifier unicité pseudo / email
        $chk = $conn->prepare('SELECT id FROM users WHERE username = ? OR email = ?');
        $chk->bind_param('ss', $username, $email);
        $chk->execute();

        if ($chk->get_result()->num_rows > 0) {
            $erreur = '❌ Ce pseudo ou cet email est déjà pris.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $bonusCoins = COINS_BONUS_INSCRIPTION;
            if ($parrainId !== null) {
                $ins = $conn->prepare('INSERT INTO users (username, email, password, coins, referred_by) VALUES (?, ?, ?, ?, ?)');
                $ins->bind_param('sssii', $username, $email, $hash, $bonusCoins, $parrainId);
            } else {
                $ins = $conn->prepare('INSERT INTO users (username, email, password, coins) VALUES (?, ?, ?, ?)');
                $ins->bind_param('sssi', $username, $email, $hash, $bonusCoins);
            }

            if ($ins->execute()) {
                $newUserId = (int) $conn->insert_id;
                if ($newUserId > 0) {
                    $stLed = $conn->prepare("INSERT INTO coin_ledger (user_id, delta, raison, meta) VALUES (?, ?, 'bonus_inscription', 'Bienvenue iMots CI')");
                    $stLed->bind_param('ii', $newUserId, $bonusCoins);
                    $stLed->execute();
                }
                unset($_SESSION['pending_ref']);
                header('Location: login.php?nouveau=1');
                exit();
            } else {
                $erreur = '❌ Erreur lors de la création du compte, réessaie.';
            }
        }
        }
    }
    
    // Si on arrive ici avec une erreur, c'est un échec d'inscription
    if ($erreur) {
        $_SESSION['reg_attempts']++;
        if ($_SESSION['reg_attempts'] >= 5) {
            $_SESSION['reg_lockout'] = time() + 5 * 60; // 5 min block
            $_SESSION['reg_attempts'] = 0;
            $erreur = '❌ Trop de tentatives. Inscriptions bloquées 5 minutes.';
        }
    } else {
        $_SESSION['reg_attempts'] = 0;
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
    <title>iMots CI – Inscription</title>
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
            <p>Crée ton compte gratuitement <span class="emoji-bounce">✨</span></p>
        </div>

        <?php if ($parrainNom !== ''): ?>
            <div class="msg succes" style="background:rgba(0,158,96,0.16);border:1px solid rgba(0,158,96,0.5);color:#70EFB4;margin-bottom:14px;">
                🤝 Invité par <strong><?= htmlspecialchars($parrainNom) ?></strong> !<br>
                <small>+<?= COINS_BONUS_INSCRIPTION ?> 🪙 à l'inscription + <strong><?= COINS_BONUS_PARRAINAGE ?> 🪙 bonus</strong> dès ton 1er mot trouvé !</small>
            </div>
        <?php endif; ?>

        <?php if ($erreur): ?>
            <div class="msg erreur"><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="off" novalidate>
            <?= csrf_field() ?>
            <?php if ($parrainNom !== ''): ?>
                <input type="hidden" name="ref" value="<?= htmlspecialchars($parrainNom) ?>">
            <?php endif; ?>
            <!-- Honeypot anti-bot (ne pas supprimer) -->
            <div style="position:absolute;left:-9999px;top:-9999px;opacity:0;" aria-hidden="true" tabindex="-1">
                <label for="website">Ne pas remplir</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="form-group">
                <label for="username">Pseudo</label>
                <div class="input-wrap">
                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Entre 2 et 30 caractères"
                        required
                        minlength="2"
                        maxlength="30"
                        pattern="[a-zA-Z0-9_\-]+"
                        title="Lettres, chiffres, tirets, underscores"
                        value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>"
                    >
                    <i class="fa-solid fa-user"></i>
                </div>
            </div>

            <div class="form-group">
                <label for="email">Email</label>
                <div class="input-wrap">
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="ton@email.com"
                        required
                        maxlength="100"
                        value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>"
                    >
                    <i class="fa-solid fa-envelope"></i>
                </div>
            </div>

            <div class="form-group">
                <label for="password">Mot de passe <small style="color:rgba(253,248,240,.4);font-weight:600">(6 caractères min.)</small></label>
                <div class="input-wrap">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="••••••••"
                        required
                        minlength="6"
                    >
                    <i class="fa-solid fa-lock"></i>
                </div>
            </div>

            <button type="submit" class="btn-principal">🚀 CRÉER MON COMPTE</button>
        </form>

        <div class="separator">OU</div>

        <div class="card-footer">
            Déjà inscrit ? <a href="login.php">Se connecter 🔥</a>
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
