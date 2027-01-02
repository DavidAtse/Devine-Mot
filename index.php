<?php
session_start();
require_once __DIR__ . '/php/config.php';
require_once __DIR__ . '/php/csrf.php';
require_once __DIR__ . '/php/security.php';

// Headers de sécurité
appliquer_headers_securite();

// Vérification du mode maintenance (intercepte les accès au site hors admin)
verifier_maintenance('site');

// Empêche le cache navigateur — critique pour la sécurité multi-utilisateur
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

if (!isset($_SESSION['user_id'])) {
    header('Location: inscription/login.php');
    exit();
}

$conn   = db_connect();
$userId = (int) $_SESSION['user_id'];
$stmt   = $conn->prepare('SELECT username, is_admin, coins, streak_jours FROM users WHERE id = ?');
$stmt->bind_param('i', $userId);
$stmt->execute();
$user        = $stmt->get_result()->fetch_assoc();
$rawUsername = $user['username'] ?? 'Joueur';
$username    = htmlspecialchars($rawUsername);
$isAdmin     = (bool) ($user['is_admin'] ?? false);
$userCoins   = (int) ($user['coins'] ?? 0);
$userStreak  = (int) ($user['streak_jours'] ?? 0);
$csrfToken   = csrf_token();
$jourNum     = jour_numero();

// Rang ivoirien du joueur + Podium Top 3 du créneau + Stats parrainage
$stVic = $conn->prepare('SELECT COUNT(*) FROM scores WHERE user_id = ? AND trouve = 1');
$stVic->bind_param('i', $userId);
$stVic->execute();
$userVictoires = (int) ($stVic->get_result()->fetch_row()[0] ?? 0);
$userRang      = calculer_rang_joueur($userVictoires);
$podiumCreneau = obtenir_podium_creneau($conn, date('Y-m-d'), creneau_actuel());

$stRef = $conn->prepare('SELECT COUNT(*) AS total_ref, SUM(referral_rewarded = 1) AS valides FROM users WHERE referred_by = ?');
$stRef->bind_param('i', $userId);
$stRef->execute();
$refRow     = $stRef->get_result()->fetch_assoc();
$refTotal   = (int) ($refRow['total_ref'] ?? 0);
$refValides = (int) ($refRow['valides'] ?? 0);

// Packs de pièces actifs pour la boutique
$coinPacks = [];
$resPacks = $conn->query('SELECT id, code, nom, coins, prix_fcfa, badge FROM coin_packs WHERE actif = 1 ORDER BY ordre ASC, prix_fcfa ASC');
if ($resPacks) {
    while ($p = $resPacks->fetch_assoc()) {
        $coinPacks[] = [
            'id'        => (int) $p['id'],
            'code'      => $p['code'],
            'nom'       => $p['nom'],
            'coins'     => (int) $p['coins'],
            'prix_fcfa' => (int) $p['prix_fcfa'],
            'badge'     => $p['badge'],
        ];
    }
}

// Lien de paiement (Jeko / Mobile Money / Wave) — lu depuis env_payment.php hors-webroot
require_once __DIR__ . '/php/payment_config.php';
$_payCfg      = charger_config_paiement();
$payment_link = $_payCfg['payment_link'] ?? '';

$base_dir  = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$site_url  = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'davedev.alwaysdata.net') . $base_dir . '/';
$inviteUrl = $site_url . 'inscription/register.php?ref=' . rawurlencode($rawUsername);
$waInvite  = 'https://wa.me/?text=' . rawurlencode("🇨🇮🔥 Viens tester ton vocabulaire ivoirien sur *iMots CI* !\n\nInscris-toi avec mon lien et gagne *+" . COINS_BONUS_INSCRIPTION . " 🪙* + *+" . COINS_BONUS_PARRAINAGE . " 🪙 bonus* dès ton 1er mot trouvé :\n👉 " . $inviteUrl);

// Mot du créneau précédent (pour éliminer la frustration quand un mot a été raté)
$prevWordInfo = obtenir_mot_creneau_precedent($conn);

// Indice mystère gratuit affiché automatiquement sur chaque créneau
$motCourantAuto = jeu_est_lance() ? assigner_mot_creneau($conn, date('Y-m-d'), creneau_actuel()) : '';
$indiceGratuitAuto = ($motCourantAuto !== '')
    ? generer_indice_gratuit_creneau($conn, date('Y-m-d'), creneau_actuel(), $motCourantAuto)
    : '';

$conn->close();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/icons/favicon-32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="assets/icons/icon-192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/icons/icon-180.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iMots CI 🇨🇮 – Les mots d'ici, un défi chaque jour</title>
    <meta name="description" content="Les mots d ici, un defi chaque jour ! ! Le jeu de mots ivoirien 100% local. Un nouveau défi chaque jour.">
    <meta name="robots" content="noindex, nofollow"><!-- Protège les pages authentifiées des moteurs de recherche -->

    <!-- ===== Open Graph (Facebook, WhatsApp, LinkedIn) ===== -->
    <meta property="og:type"        content="website">
    <meta property="og:url"         content="<?= htmlspecialchars($site_url) ?>">
    <meta property="og:title" content="iMots CI 🇨🇮 – Les mots d'ici, un défi chaque jour">
    <meta property="og:description" content="Devine le mot ivoirien du jour ! Un défi culturel 100% local. Rejoins la communauté !">
    <meta property="og:image"       content="<?= htmlspecialchars($site_url) ?>assets/og-preview.jpg">
    <meta property="og:image:width"  content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt"   content="iMots CI — Jeu de mots ivoirien">
    <meta property="og:locale"      content="fr_CI">
    <meta property="og:site_name" content="iMots CI">

    <!-- ===== Twitter / X Card ===== -->
    <meta name="twitter:card"        content="summary_large_image">
    <meta name="twitter:title" content="iMots CI 🇨🇮 – Les mots d'ici, un défi chaque jour">
    <meta name="twitter:description" content="Un nouveau mot ivoirien à deviner chaque jour !">
    <meta name="twitter:image"       content="<?= htmlspecialchars($site_url) ?>assets/og-preview.jpg">
    <meta name="twitter:image:alt"   content="iMots CI — Jeu de mots ivoirien">

    

    <!-- ===== PWA ===== -->
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color"                   content="#1B7A3E">
    <meta name="apple-mobile-web-app-capable"  content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title"    content="iMots CI">
    <meta name="mobile-web-app-capable"        content="yes">
    <meta name="application-name"              content="iMots CI">

    <!-- ===== Styles ===== -->
    <link rel="stylesheet" href="style/main.css?v=20261209">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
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
    <!-- ===== BULLE DE NOTIFICATION EN HAUT DE L'APPLICATION ===== -->
    <div id="topNotifBubble" class="top-notif-bubble" style="display:none;" role="alert" aria-live="polite">
        <div class="bubble-content">
            <div class="bubble-icon-wrap">
                <span class="bubble-icon-pulse"></span>
                <i class="fa-solid fa-clock bubble-icon" id="bubbleIcon"></i>
            </div>
            <div class="bubble-text-wrap">
                <div class="bubble-tag" id="bubbleTag">⏰ DERNIÈRES 20 MINUTES</div>
                <div class="bubble-message" id="bubbleMessage">
                    Plus que <span id="bubbleTimer" class="bubble-timer">--:--</span> pour trouver le mot de ce créneau !
                </div>
            </div>
            <div class="bubble-actions">
                <button type="button" class="bubble-action-btn" id="bubbleActionBtn">🎯 Jouer</button>
                <button type="button" class="bubble-close-btn" id="bubbleCloseBtn" aria-label="Fermer"><i class="fa-solid fa-xmark"></i></button>
            </div>
        </div>
    </div>

    <!-- Mini-pastille rétractable quand la bulle est minimisée -->
    <div id="topNotifPill" class="top-notif-pill" style="display:none;" title="Cliquer pour afficher le rappel">
        <span class="pill-pulse"></span>
        <span id="pillText">⏰ 20m</span>
    </div>

    <main>
        <!-- ===== SIDEBAR GAUCHE ===== -->
        <div class="infos">

            <!-- Barre navigation -->
            <div class="info-logo">
                <a href="#" id="openRules" title="Règles du jeu">
                    <i class="fa-solid fa-circle-info"></i> Règles
                </a>

                <div class="nav-links">
                    <a href="dashboard/profile.php">📊 Profil</a>
                    <a href="dashboard/leaderboard.php">🏆 Classement</a>
                    <?php if ($isAdmin): ?>
                    <a href="admin/mots.php" style="color:#F77F00;border-color:rgba(247,127,0,0.4)">⚙️ Admin</a>
                    <?php endif; ?>
                </div>

                <a href="inscription/logout.php" class="btn-deconnect">
                    <i class="fa-solid fa-right-from-bracket"></i> Déco
                </a>
            </div>

            <!-- Bloc instruction + tableau température -->
            <div class="instruction">
                <div class="instruction-flag-stripe" aria-hidden="true"></div>
                <h3><?= jeu_est_lance() ? ('Jour n°' . ($jourNum + 1) . ' · Mot ' . (creneau_actuel() + 1) . '/4 (' . creneau_libelle(creneau_actuel()) . ')') : 'Jour n°0 · Ouverture le 1er janvier 2027 🇨🇮' ?></h3>

                <p>🥶 → 🌤️ → 🥵 → 🔥 → 🎉</p>
                <h3>ÉCHELLE DE TEMPÉRATURE</h3>
                <table>
                    <thead>
                        <tr id="en-tete">
                            <th>%</th>
                            <th>Niveau</th>
                            <th>Température</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="tier-row tier-100"><td>100</td>   <td>🎉</td><td>Trouvé !</td></tr>
                        <tr class="tier-row tier-75"><td>75–99</td>  <td>🔥</td><td>Brûlant</td></tr>
                        <tr class="tier-row tier-50"><td>50–74</td>  <td>🥵</td><td>Chaud</td></tr>
                        <tr class="tier-row tier-25"><td>25–49</td>  <td>🌤️</td><td>Tiède</td></tr>
                        <tr class="tier-row tier-0"><td>0–24</td>    <td>🥶</td><td>Glacial</td></tr>
                    </tbody>
                </table>
                <div class="coins-sidebar-info">
                    <strong>🪙 Pièces & Bonus</strong>
                    <span>🏆 Mot trouvé : <b>+<?= COINS_REWARD_VICTOIRE ?> 🪙</b></span>
                    <span>⚡ Top 3 rapide du créneau : <b>+<?= COINS_BONUS_TOP3 ?> 🪙</b></span>
                    <span>🔥 Série quotidienne : <b>+<?= COINS_STREAK_STEP ?> à +<?= COINS_STREAK_MAX ?> 🪙</b></span>
                    <span>🤝 Parrainage ami : <b>+<?= COINS_BONUS_PARRAINAGE ?> 🪙</b></span>
                </div>

                <!-- Podium Top 3 rapide du créneau en cours -->
                <div class="sidebar-podium" id="sidebarPodium">
                    <div class="sidebar-podium-head">
                        <span>⚡ Top 3 du créneau</span>
                        <span class="sidebar-podium-tag">+<?= COINS_BONUS_TOP3 ?> 🪙</span>
                    </div>
                    <div id="sidebarPodiumList" class="sidebar-podium-list">
                        <?php if (empty($podiumCreneau)): ?>
                            <span class="sidebar-podium-empty">Sois dans les 3 premiers ! 🚀</span>
                        <?php else: ?>
                            <?php $meds = ['🥇', '🥈', '🥉']; foreach ($podiumCreneau as $p): ?>
                                <div class="sidebar-podium-row">
                                    <span><?= $meds[$p['place'] - 1] ?? '' ?> <b><?= htmlspecialchars($p['username']) ?></b> <small><?= $p['rang_emoji'] ?></small></span>
                                    <span class="sp-time"><?= htmlspecialchars($p['heure']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <button type="button" class="btn-sidebar-invite" onclick="ouvrirParrainage()">
                    🤝 Inviter un ami (+<?= COINS_BONUS_PARRAINAGE ?> 🪙)
                </button>
                <button type="button" class="btn-sidebar-feedback" onclick="ouvrirFeedbackModal()">
                    💬 Questions & Suggestions
                </button>
                <p>Bonne chance ! 💪</p>
            </div>
        </div>

        <!-- ===== ZONE JEU ===== -->
        <div class="game">
            <div class="game-flag-stripe" aria-hidden="true"></div>
            <header>
                <div class="game-logo-showcase">
                    <img class="logo-img" src="assets/logo.png?v=2027" alt="iMots CI - Les mots d'ici, un défi chaque jour" width="260" height="149">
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
                </div>
                <p>Les mots d'ici, un défi chaque jour <span class="emoji-bounce">🇨🇮</span> <span class="emoji-bounce">🥁</span></p>
                <p id="countdown"></p>
                <div class="player-status-bar">
                    <span class="bienvenue">👋 <?= $username ?></span>
                    <span class="rank-badge-mini" style="color:<?= $userRang['color'] ?>;background:<?= $userRang['bg'] ?>;border-color:<?= $userRang['color'] ?>55;" title="Ton rang iMots CI">
                        <?= $userRang['emoji'] ?> <?= htmlspecialchars($userRang['nom']) ?>
                    </span>
                    <button type="button" id="coinBadgeBtn" class="coin-badge" onclick="ouvrirBoutique()" title="Voir la boutique de pièces">
                        <span class="coin-icon">🪙</span>
                        <span id="coinBalance"><?= $userCoins ?></span>
                        <span class="coin-plus">+</span>
                    </button>
                    <button type="button" id="chestBtn" class="chest-badge" onclick="ouvrirCoffreModal()" title="Coffre quotidien gratuit">
                        <span>🎁</span>
                        <span class="chest-label">Coffre</span>
                        <span id="chestDot" class="chest-dot" style="display:none;"></span>
                    </button>
                    <span id="streakBadge" class="streak-badge" <?= $userStreak > 0 ? '' : 'style="display:none;"' ?> title="Série de jours consécutifs">
                        🔥 <span id="streakCount"><?= $userStreak ?></span>j
                    </span>
                    <button type="button" id="soundToggleBtn" class="sound-toggle-btn" onclick="toggleSoundEffects()" title="Activer / désactiver les sons">
                        🔊
                    </button>
                </div>
            </header>

            <?php if ($prevWordInfo): ?>
            <div class="prev-word-banner" role="region" aria-label="Mot du créneau précédent">
                <div class="prev-word-top">
                    <span class="prev-word-tag">⏮️ Mot précédent (<?= htmlspecialchars($prevWordInfo['libelle']) ?>)</span>
                    <strong class="prev-word-val"><?= htmlspecialchars($prevWordInfo['mot']) ?></strong>
                </div>
                <?php if ($prevWordInfo['definition'] !== ''): ?>
                    <p class="prev-word-def">📚 <?= htmlspecialchars(mb_strimwidth($prevWordInfo['definition'], 0, 170, '…', 'UTF-8')) ?></p>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Tuiles indices : longueur + lettres confirmées -->
            <div class="tuiles-wrapper">
                <div id="tuiles" class="tuiles" aria-label="Indices">
                    <!-- Générées par JS après fetch de la longueur -->
                </div>
                <p class="tuiles-hint">Les lettres <span style="color:#22c55e">vertes</span> sont à la bonne position</p>

                <!-- Encart indice mystère gratuit (affiché automatiquement à chaque créneau) -->
                <?php if ($indiceGratuitAuto !== ''): ?>
                <div id="hintFreeBox" class="hint-def-box hint-free-box" style="display:block;">
                    <span class="hint-def-tag hint-free-tag">🎲 Indice du créneau</span>
                    <p id="hintFreeText"><?= htmlspecialchars($indiceGratuitAuto) ?></p>
                </div>
                <?php endif; ?>

                <!-- Barre d'indices (payables en pièces côté serveur) -->
                <div class="hints-bar" id="hintsBar">
                    <button type="button" id="btnHintLettre" class="btn-hint" onclick="acheterIndice('lettre')">
                        <span class="btn-hint-ico">💡</span>
                        <span>Révéler 1 lettre</span>
                        <span class="btn-hint-cost"><?= COINS_COST_LETTRE ?> 🪙</span>
                    </button>
                    <button type="button" id="btnHintDef" class="btn-hint btn-hint-def" onclick="acheterIndice('definition')">
                        <span class="btn-hint-ico">📖</span>
                        <span>Indice définition</span>
                        <span class="btn-hint-cost"><?= COINS_COST_DEFINITION ?> 🪙</span>
                    </button>
                    <button type="button" id="btnOpenShopInline" class="btn-hint btn-hint-shop" onclick="ouvrirBoutique()">
                        <span class="btn-hint-ico">🛒</span>
                        <span>Boutique</span>
                    </button>
                </div>

                <!-- Encart indice de définition (affiché dès achat ou reload) -->
                <div id="hintDefBox" class="hint-def-box" style="display:none;">
                    <span class="hint-def-tag">📖 Indice définition</span>
                    <p id="hintDefText"></p>
                </div>

                <!-- Rappel clair quand le joueur n'a plus assez de pièces -->
                <div id="lowCoinsAlert" class="low-coins-alert" <?= $userCoins < COINS_COST_LETTRE ? '' : 'style="display:none;"' ?>>
                    <div class="low-coins-text">
                        <span>🪙</span>
                        <span id="lowCoinsMsg">Tu n'as plus assez de pièces pour les indices ! Recharge dès 100 FCFA.</span>
                    </div>
                    <button type="button" class="btn-buy-coins-cta" onclick="ouvrirBoutique()">
                        🛒 Acheter des pièces
                    </button>
                </div>
            </div>

            <!-- NOUVELLE JAUGE DE TEMPÉRATURE HORIZONTALE -->
            <div class="temp-gauge-wrap" id="tempGaugeWrap" aria-label="Jauge de température">
                <div class="temp-gauge-header">
                    <span class="temp-gauge-title">🌡️ Température du dernier essai</span>
                    <span class="temp-gauge-readout">
                        <span id="tempEmoji" class="temp-emoji-main">🥶</span>
                        <span id="tempLabel" class="temp-label-main">En attente…</span>
                        <strong id="tempPercent" class="temp-percent-main">0%</strong>
                    </span>
                </div>
                <div class="temp-gauge-track">
                    <div class="temp-gauge-fill" id="tempGaugeFill"></div>
                    <div class="temp-gauge-cursor" id="tempGaugeCursor" style="left: 0%;">
                        <span class="temp-cursor-emoji" id="tempCursorEmoji">🥶</span>
                    </div>
                </div>
                <div class="temp-gauge-ticks">
                    <span>0% 🥶</span>
                    <span>25% 🌤️</span>
                    <span>50% 🥵</span>
                    <span>75% 🔥</span>
                    <span>100% 🎉</span>
                </div>
            </div>

            <!-- Zone input -->
            <div class="guess-box">
                <input type="text" id="guessInput" placeholder="Entre un mot…" autocomplete="off" spellcheck="false">
                <button id="guessBtn">Valider</button>
            </div>
            <p id="message"></p>

            <!-- Tableau des tentatives -->
            <div class="results-wrapper">
                <table class="results">
                    <thead>
                        <tr>
                            <th>N°</th>
                            <th>Mot</th>
                            <th>🌡️</th>
                            <th>%</th>
                        </tr>
                    </thead>
                    <tbody id="resultsBody"></tbody>
                </table>
            </div>

            <!-- Bouton partager + notification -->
            <div style="padding:16px 24px; display:flex; flex-direction:column; gap:12px;">
                <button onclick="partagerScore()" id="shareButton" class="btn-principal" style="width:100%; padding: 15px; font-size: 15px; border-radius: 10px; font-weight: 700; background: #22c55e; color: #fff; box-shadow: 0 4px 10px rgba(34, 197, 94, 0.3); text-transform: uppercase;">
                    PARTAGER MON SCORE
                </button>
                <button id="defBtn" onclick="ouvrirDefinition()" class="btn-secondaire" style="display:none; width:100%; padding: 15px; font-size: 15px; border-radius: 10px; border: 2px solid #22c55e; color: #22c55e; font-weight: 700;">
                    Voir la définition du mot
                </button>
                <button id="notifBtn" onclick="toggleNotification()" class="btn-principal" style="display:none; width:100%; padding: 15px; font-size: 15px; border-radius: 10px; background: #FACC15; color: #1a1008; font-weight: 700; box-shadow: 0 4px 10px rgba(250, 204, 21, 0.3);">
                    🔔 Activer les rappels (+10 🪙)
                </button>
                <button id="pwaManualInstallBtn" onclick="installerPwaManuel()" class="btn-secondaire" style="display:none; width:100%; padding: 14px; font-size: 15px; border-radius: 10px; border: 2px solid #38bdf8; color: #38bdf8; font-weight: 700;">
                    📱 Installer l'application (Android / iPhone)
                </button>
                <button id="donateOpenBtn" onclick="ouvrirDonate()" class="btn-principal" style="width:100%; padding: 15px; font-size: 15px; border-radius: 10px; background: linear-gradient(135deg, #FF9900, #F77F00); color: #1a1008; font-weight: 700; box-shadow: 0 4px 10px rgba(247, 127, 0, 0.3); text-transform: uppercase;">
                    SOUTENIR LE JEU
                </button>
            </div>
        </div>


            <!-- DÉFINITION PERMANENTE (reste affichée jusqu'au prochain mot) -->
            <div class="def-inline" id="defInline" hidden>
                <div class="def-inline-top">
                    <span class="def-inline-badge" id="defInlinePartenaire" hidden>⭐ Partenaire officiel</span>
                    <span class="def-inline-label">📚 Mot trouvé</span>
                </div>
                <h3 id="defInlineMot" class="def-inline-mot"></h3>
                <div id="defInlineTexte" class="def-inline-texte"></div>
                <p class="def-inline-note">Un nouveau mot arrive au prochain créneau 🇨🇮</p>
            </div>
    </main>

    

            <!-- MODAL GUIDE INSTALLATION / RÉINSTALLATION PWA -->
            <div class="modal" id="pwaGuideModal">
                <div class="modal-content def-modal-content" style="max-width: 460px;">
                    <span class="close" data-close="pwaGuideModal" onclick="document.getElementById('pwaGuideModal').style.display='none'">&times;</span>
                    <div class="def-header">
                        <span class="def-icon" style="font-size:38px;">📱</span>
                        <h3 style="font-size:20px; color:var(--orange);">Installer / Réinstaller iMots CI</h3>
                    </div>
                    <div class="def-corps" style="padding: 14px 16px; text-align: left; font-size: 13.5px; line-height: 1.55;">
                        <p style="margin:0 0 10px; color:var(--texte);">
                            Si tu avais déjà installé puis désinstallé l'application, Chrome peut masquer la fenêtre automatique pendant quelques jours. Tu peux toujours l'installer manuellement en 5 secondes :
                        </p>
                        <div style="background:rgba(34,197,94,0.12); border-left:3px solid #22c55e; padding:10px 12px; border-radius:8px; margin-bottom:10px;">
                            <strong>🤖 Android (Chrome) :</strong><br>
                            1. Appuie sur les <strong>3 points (⋮)</strong> en haut à droite.<br>
                            2. Choisis <strong>« Installer l'application »</strong> ou <strong>« Ajouter à l'écran d'accueil »</strong>.<br>
                            3. Confirme en appuyant sur <strong>Installer</strong>.
                        </div>
                        <div style="background:rgba(56,189,248,0.12); border-left:3px solid #38bdf8; padding:10px 12px; border-radius:8px; margin-bottom:10px;">
                            <strong>🍎 iPhone (Safari) :</strong><br>
                            1. Ouvre le site dans <strong>Safari</strong>.<br>
                            2. Appuie sur le bouton <strong>Partager (⬆️)</strong> en bas.<br>
                            3. Choisis <strong>« Sur l'écran d'accueil »</strong> puis <strong>Ajouter</strong>.
                        </div>
                        <p style="margin:0; font-size:12.5px; color:#FDE047;">
                            🔔 Une fois l'appli ouverte depuis ton écran d'accueil, clique sur <strong>« Activer les rappels (+10 🪙) »</strong> !
                        </p>
                    </div>
                    <button type="button" onclick="document.getElementById('pwaGuideModal').style.display='none'" class="btn-principal" style="width:100%; padding:13px; font-size:15px; font-weight:800; background:linear-gradient(135deg, var(--vert), var(--vert2)); border:none; border-radius:10px; color:#fff; cursor:pointer;">
                        J'ai compris ✅
                    </button>
                </div>
            </div>

            <!-- MODAL RÈGLES -->
            <div class="modal" id="rulesModal">
                <div class="modal-content">
                    <span class="close" data-close="rulesModal">&times;</span>
                    <h3>🇨🇮 Règles du jeu — iMots CI</h3>
                    <p>
                        Devine le <strong>mot ivoirien</strong> du créneau en cours !<br>
                        À chaque essai, la <strong>jauge de température</strong> avance selon ta proximité avec le mot secret.
                    </p>
                    <p><strong>⏰ 4 mots par jour</strong> (un nouveau mot toutes les 6h, heure d'Abidjan) :</p>
                    <p style="font-size:13px; margin-top:-6px;">
                        🕛 00h–06h &nbsp;|&nbsp; 🌅 06h–12h &nbsp;|&nbsp; ☀️ 12h–18h &nbsp;|&nbsp; 🌙 18h–00h
                    </p>
                    <p><strong>🎯 Comment ça marche ?</strong></p>
                    <ul>
                        <li>Les lettres <span style="color:#22c55e;font-weight:bold">vertes</span> sont à la <strong>bonne position</strong>.</li>
                        <li><strong>Accents facultatifs :</strong> écrire <code>ECOLE</code> ou <code>ÉCOLE</code> passe dans les deux cas !</li>
                        <li><strong>Jauge de température :</strong> 🥶 0–24% · 🌤️ 25–49% · 🥵 50–74% · 🔥 75–99% · 🎉 100%</li>
                    </ul>
                    <p><strong>🪙 Pièces, Coffre & Indices :</strong></p>
                    <ul>
                        <li><strong>+30 🪙</strong> offerts à l'inscription · <strong>+15 🪙</strong> par mot trouvé · <strong>+10 🪙</strong> bonus <em>Top 3 rapide</em> du créneau.</li>
                        <li><strong>Série quotidienne :</strong> jusqu'à <strong>+25 🪙/jour</strong> + un <strong>Coffre quotidien</strong> sur 7 jours.</li>
                        <li><strong>Parrainage WhatsApp :</strong> <strong>+25 🪙</strong> pour toi et ton ami dès sa 1re victoire.</li>
                        <li><strong>Indices :</strong> 1 lettre révélée (15 🪙) ou indice de définition (25 🪙).</li>
                    </ul>
                    <p><strong>🏆 Classements & Rangs ivoiriens :</strong></p>
                    <ul>
                        <li><strong>2 classements :</strong> <em>Cette semaine</em> (remis à zéro chaque lundi) + <em>Classement général</em> (toute la vie).</li>
                        <li><strong>5 rangs :</strong> 🌱 Apprenti → 🚌 Gbaka (3) → 🔥 Boss du Quartier (10) → 🦁 Vieux Père (25) → 👑 Légende CI (50 victoires).</li>
                    </ul>
                </div>
            </div>

            <!-- MODAL BIENVENUE & RÈGLES (1re entrée uniquement) -->
            <div class="modal" id="accentUpdateModal">
                <div class="modal-content def-modal-content" style="max-width: 470px;">
                    <span class="close" data-close="accentUpdateModal">&times;</span>
                    <div class="def-header">
                        <span class="def-icon" style="font-size:40px;">🇨🇮</span>
                        <h3 style="font-size:21px; color:var(--orange);">Bonne arrivée sur iMots CI ! 🎉</h3>
                    </div>
                    <div class="def-corps" style="padding: 14px 16px; text-align: left; max-height: 60vh; overflow-y: auto;">
                        <p style="font-size: 14.5px; line-height: 1.55; margin-bottom: 12px; color: var(--texte);">
                            Bienvenue <strong><?= $username ?></strong> ! Content de te voir dans l'aventure <strong>iMots CI 2027</strong>. Tu démarres avec <strong>+30 🪙 offertes</strong> !
                        </p>
                        <div style="background: rgba(247,127,0,0.12); border-left: 3px solid var(--orange); padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; font-size: 13.5px; line-height: 1.55; color: var(--texte);">
                            <strong>📖 Les règles en 30 secondes :</strong><br>
                            • <strong>4 mots ivoiriens par jour</strong> (un nouveau toutes les 6h : 00h, 06h, 12h, 18h).<br>
                            • Les lettres <span style="color:#22c55e;font-weight:800;">vertes</span> sont à la bonne position. Les <strong>accents sont facultatifs</strong> (<code>ECOLE</code> = <code>ÉCOLE</code>).<br>
                            • Suis la <strong>jauge de température</strong> : 🥶 0–24% · 🌤️ 25–49% · 🥵 50–74% · 🔥 75–99% · 🎉 100%.<br>
                            • Gagne des <strong>pièces 🪙</strong> (victoires, Top 3 rapide, coffre quotidien, parrainage WhatsApp) pour débloquer des <strong>indices</strong> !<br>
                            • Grimpe dans les <strong>2 classements</strong> (Semaine + Général) et débloque les <strong>5 rangs ivoiriens</strong> jusqu'à <strong>👑 Légende CI</strong>.
                        </div>
                        <p style="font-size: 12.5px; color: var(--gris); margin: 0;">
                            💡 Tu pourras relire les règles à tout moment en cliquant sur le bouton <strong>Règles</strong>. Bon jeu !
                        </p>
                    </div>
                    <button id="btnComprisAccents" class="btn-principal" style="width:100%; padding:14px; font-size:15px; font-weight:800; background:linear-gradient(135deg, var(--vert), var(--vert2)); border:none; border-radius:10px; color:#fff; cursor:pointer;">
                        C'est parti, je joue ! 🚀
                    </button>
                </div>
            </div>

            <!-- MODAL DÉFINITION DU MOT -->
            <div class="modal" id="definitionModal">
                <div class="modal-content def-modal-content">
                    <span class="close" data-close="definitionModal">&times;</span>
                    <div class="def-header">
                        <span class="def-icon">&#128218;</span>
                        <h3 id="defMotTitre"></h3>
                    </div>
                    <div id="defContenu" class="def-corps"></div>
                    <p class="def-footer">iMots CI &#127464;&#127470;</p>
                </div>
            </div>

    <!-- MODAL COFFRE QUOTIDIEN (7 jours progressifs) -->
    <div class="modal" id="chestModal">
        <div class="modal-content chest-modal-content">
            <span class="close" data-close="chestModal">&times;</span>
            <div class="def-header">
                <span class="def-icon emoji-bounce" style="font-size:44px;">🎁</span>
                <h3 style="font-size:21px; color:var(--or);">Coffre Quotidien</h3>
            </div>
            <p class="chest-subtitle">Connecte-toi chaque jour pour rafler de plus en plus de pièces gratuites ! 🇨🇮</p>
            <div class="chest-grid" id="chestGrid">
                <!-- Généré par JS -->
            </div>
            <div id="chestFeedback" class="shop-feedback" style="display:none;"></div>
            <button type="button" id="btnClaimChest" class="btn-chest-claim" onclick="reclamerCoffre()">
                🎁 Ouvrir mon coffre du jour
            </button>
        </div>
    </div>

    <!-- MODAL QUESTIONS & SUGGESTIONS VERS L'ADMIN -->
    <div class="modal" id="feedbackModal">
        <div class="modal-content feedback-modal-content">
            <span class="close" data-close="feedbackModal">&times;</span>
            <div class="def-header">
                <span class="def-icon" style="font-size:38px;">💬</span>
                <h3 style="font-size:20px; color:var(--orange);">Questions & Suggestions</h3>
            </div>
            <p class="feedback-subtitle">Une idée pour améliorer iMots, un mot ivoirien à proposer ou une question ? Écris directement à l'admin !</p>

            <form id="feedbackForm" onsubmit="envoyerFeedback(event)">
                <div class="fb-cats">
                    <label class="fb-cat-pill">
                        <input type="radio" name="fb_cat" value="suggestion" checked>
                        <span>💡 Suggestion</span>
                    </label>
                    <label class="fb-cat-pill">
                        <input type="radio" name="fb_cat" value="question">
                        <span>❓ Question</span>
                    </label>
                    <label class="fb-cat-pill">
                        <input type="radio" name="fb_cat" value="mot_propose">
                        <span>📝 Proposer un mot</span>
                    </label>
                    <label class="fb-cat-pill">
                        <input type="radio" name="fb_cat" value="bug">
                        <span>🐞 Bug</span>
                    </label>
                </div>

                <textarea id="feedbackText" rows="3" maxlength="1000" required
                    placeholder="Écris ta question, ton idée ou le mot ivoirien que tu veux voir dans le jeu…"></textarea>

                <div id="feedbackStatus" class="shop-feedback" style="display:none;"></div>

                <button type="submit" id="btnSendFeedback" class="btn-principal" style="width:100%;padding:13px;border-radius:12px;font-size:15px;">
                    📨 Envoyer à l'admin
                </button>
            </form>

            <div class="fb-history-wrap">
                <h4>📬 Mes messages & réponses</h4>
                <div id="feedbackHistoryList" class="fb-history-list">
                    <p class="fb-empty">Chargement…</p>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL PARRAINAGE WHATSAPP (+25 pièces par ami) -->
    <div class="modal" id="referralModal">
        <div class="modal-content def-modal-content" style="max-width: 450px;">
            <span class="close" data-close="referralModal">&times;</span>
            <div class="def-header">
                <span class="def-icon" style="font-size:38px;">🤝</span>
                <h3 style="font-size:20px; color:#4ade80;">Invite tes amis !</h3>
            </div>
            <div class="def-corps" style="padding: 14px 16px; text-align:center;">
                <p style="font-size:14px; line-height:1.55; margin-bottom:14px; color:var(--texte);">
                    Partage ton lien sur WhatsApp : dès qu'un ami s'inscrit et trouve son <strong>1er mot</strong>, vous gagnez chacun <strong style="color:#FDE047;">+<?= COINS_BONUS_PARRAINAGE ?> 🪙</strong> !
                </p>

                <div class="ref-mini-stats">
                    <span>👥 <b><?= $refTotal ?></b> invité<?= $refTotal > 1 ? 's' : '' ?></span>
                    <span>✅ <b><?= $refValides ?></b> validé<?= $refValides > 1 ? 's' : '' ?></span>
                    <span style="color:#FDE047;">🪙 <b>+<?= $refValides * COINS_BONUS_PARRAINAGE ?></b></span>
                </div>

                <div class="ref-modal-link-row">
                    <input type="text" id="modalRefLink" value="<?= htmlspecialchars($inviteUrl) ?>" readonly>
                    <button type="button" id="btnCopyModalRef" onclick="copierLienParrainage()">Copier</button>
                </div>

                <a href="<?= htmlspecialchars($waInvite) ?>" target="_blank" rel="noopener noreferrer" class="btn-wa-modal-invite">
                    <i class="fa-brands fa-whatsapp" style="font-size:18px;"></i> Partager sur WhatsApp
                </a>
            </div>
        </div>
    </div>

    <!-- MODAL BOUTIQUE DE PIÈCES (Wave, Orange Money, MTN, Moov via CinetPay) -->
    <div class="modal" id="shopModal">
        <div class="modal-content shop-modal-content">
            <span class="close" data-close="shopModal">&times;</span>
            <div class="shop-header">
                <div class="shop-title-row">
                    <span class="shop-icon">🪙</span>
                    <div>
                        <h3>Boutique iMots CI</h3>
                        <p class="shop-subtitle">Achète des pièces pour débloquer des indices</p>
                    </div>
                </div>
                <div class="shop-balance-pill">
                    Ton solde : <strong id="shopModalBalance"><?= $userCoins ?></strong> 🪙
                </div>
            </div>

            <!-- 1. Choix du pack (100 à 300 FCFA) -->
            <div class="shop-section-label">1. Choisis ton pack de pièces</div>
            <div class="shop-packs-grid" id="shopPacksGrid">
                <?php foreach ($coinPacks as $idx => $pk): ?>
                <button
                    type="button"
                    class="shop-pack-card <?= $idx === 1 ? 'selected' : '' ?>"
                    data-pack-id="<?= (int) $pk['id'] ?>"
                    data-pack-coins="<?= (int) $pk['coins'] ?>"
                    data-pack-prix="<?= (int) $pk['prix_fcfa'] ?>"
                    data-pack-nom="<?= htmlspecialchars($pk['nom']) ?>"
                >
                    <?php if (!empty($pk['badge'])): ?>
                        <span class="pack-badge"><?= htmlspecialchars($pk['badge']) ?></span>
                    <?php endif; ?>
                    <div class="pack-coins">🪙 <?= (int) $pk['coins'] ?></div>
                    <div class="pack-name"><?= htmlspecialchars($pk['nom']) ?></div>
                    <div class="pack-price"><?= number_format((int) $pk['prix_fcfa'], 0, ',', ' ') ?> FCFA</div>
                </button>
                <?php endforeach; ?>
            </div>

            <!-- 2. Choix du moyen de paiement Mobile Money CI -->
            <div class="shop-section-label">2. Choisis ton moyen de paiement</div>
            <div class="shop-methods-grid" id="shopMethodsGrid">
                <button type="button" class="pay-method-btn selected" data-method="WAVE">
                    <span class="pm-logo pm-wave">🌊</span>
                    <span class="pm-name">Wave</span>
                </button>
                <button type="button" class="pay-method-btn" data-method="ORANGE_MONEY">
                    <span class="pm-logo pm-orange">🍊</span>
                    <span class="pm-name">Orange Money</span>
                </button>
                <button type="button" class="pay-method-btn" data-method="MTN_MOMO">
                    <span class="pm-logo pm-mtn">🟡</span>
                    <span class="pm-name">MTN MoMo</span>
                </button>
                <button type="button" class="pay-method-btn" data-method="MOOV_MONEY">
                    <span class="pm-logo pm-moov">🔵</span>
                    <span class="pm-name">Moov Money</span>
                </button>
            </div>

            <!-- Feedback / Statut paiement -->
            <div id="shopFeedback" class="shop-feedback" style="display:none;"></div>

            <!-- Bouton Payer -->
            <button type="button" id="btnBuyPack" class="btn-shop-pay">
                <i class="fa-solid fa-lock"></i>
                <span id="btnBuyPackLabel">Payer 200 FCFA avec Wave</span>
            </button>

            <!-- Zone simulation mode test (affichée uniquement en mode test admin) -->
            <div id="shopTestSimulateWrap" class="shop-test-box" style="display:none;">
                <p id="shopTestMsg"></p>
                <button type="button" id="btnSimulatePay" class="btn-shop-simulate">
                    ✅ Simuler paiement réussi (Mode Test Admin)
                </button>
            </div>

            <p class="shop-secure-note">
                <i class="fa-solid fa-shield-halved"></i> Paiement 100% sécurisé via Jèko Africa · Crédit instantané après confirmation
            </p>
        </div>
    </div>

    <!-- MODAL SOUTENIR (Dons) -->
    <div class="modal" id="donateModal">
        <div class="modal-content def-modal-content" style="max-width: 440px;">
            <span class="close" data-close="donateModal">&times;</span>
            <div class="def-header">
                <span class="def-icon" style="font-size:38px;">☕</span>
                <h3 style="font-size:20px;">Soutenir iMots CI</h3>
            </div>
            <div class="def-corps" style="text-align: center; padding: 15px;">
                <p style="font-size: 14px; margin-bottom: 16px; color: var(--texte); opacity: 0.9;">
                    Le jeu est 100% gratuit et sans publicité intrusive. Offrez-nous un garba pour soutenir les serveurs ! 🇨🇮
                </p>
                
                <div id="donateStep1">
                    <p style="font-size:13px; text-align:left; color:var(--orange); margin-bottom:8px; font-weight:bold;">Montant de ton soutien (FCFA) :</p>
                    <input type="number" id="customAmount" placeholder="Saisis le montant (ex: 1000)..." value="" min="100" style="width:100%; padding:12px; border-radius:8px; border:2px solid rgba(247,127,0,0.5); background:rgba(253,248,240,0.05); color:var(--texte); font-size:18px; font-weight:bold; margin-bottom:18px; text-align:center; outline:none;">
                    
                    <button id="btnProceedDonate" class="btn-principal" style="width:100%; padding:14px; font-size:15px; font-weight:800; background:linear-gradient(135deg, #FF9900, #F77F00);">
                        Continuer vers le paiement <i class="fa-solid fa-arrow-right" style="margin-left:6px;"></i>
                    </button>
                </div>

                <div id="donateStep2" style="display:none; padding: 10px 0;">
                    <p style="font-size: 14px; margin-bottom: 14px;">Montant sélectionné : <strong id="donateAmountStr" style="color:var(--orange); font-size:18px;">1 000</strong> <span style="color:var(--orange); font-weight:700;">FCFA</span></p>
                    
                    <button id="payJeko" class="btn-principal" style="background: linear-gradient(135deg, #10B981, #059669); color: white; padding:14px; margin-bottom: 12px; display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%; font-size:15px; font-weight:800; box-shadow: 0 4px 14px rgba(16, 185, 129, 0.35);">
                        <i class="fa-solid fa-lock"></i> Payer en toute sécurité (Jeko)
                    </button>

                    <div style="display:flex; flex-wrap:wrap; justify-content:center; gap:6px; margin-top:8px;">
                        <span style="background:rgba(20,185,252,0.15); color:#14B9FC; border:1px solid rgba(20,185,252,0.3); padding:4px 8px; border-radius:6px; font-size:11px; font-weight:700;">🌊 Wave</span>
                        <span style="background:rgba(255,102,0,0.15); color:#ff8533; border:1px solid rgba(255,102,0,0.3); padding:4px 8px; border-radius:6px; font-size:11px; font-weight:700;">🍊 Orange</span>
                        <span style="background:rgba(234,179,8,0.15); color:#facc15; border:1px solid rgba(234,179,8,0.3); padding:4px 8px; border-radius:6px; font-size:11px; font-weight:700;">🟡 MTN</span>
                        <span style="background:rgba(59,130,246,0.15); color:#60a5fa; border:1px solid rgba(59,130,246,0.3); padding:4px 8px; border-radius:6px; font-size:11px; font-weight:700;">🔵 Moov</span>
                        <span style="background:rgba(255,255,255,0.1); color:#fff; border:1px solid rgba(255,255,255,0.2); padding:4px 8px; border-radius:6px; font-size:11px; font-weight:700;">💳 Carte Visa/MC</span>
                    </div>

                    <button type="button" id="btnBackToStep1" style="margin-top:16px; background:none; border:none; color:var(--gris); font-size:12px; cursor:pointer; text-decoration:underline;">
                        ← Modifier le montant
                    </button>
                </div>

                <div id="donateLoading" style="display:none; padding: 20px;">
                    <i class="fa-solid fa-spinner fa-spin" style="font-size: 34px; color: var(--orange); margin-bottom: 12px;"></i>
                    <p style="font-size:14px;">Ouverture du portail sécurisé Jeko...</p>
                </div>

                <div id="donateSuccess" style="display:none; padding: 20px;">
                    <span class="def-icon" style="font-size: 46px; margin-bottom: 10px;">🎉</span>
                    <h4 style="color: var(--vert); margin-bottom: 10px; font-size:18px;">Merci beaucoup !</h4>
                    <p style="font-size: 14px;">Ton soutien fait grandir le jeu et motive toute l'équipe.</p>
                </div>
            </div>
        </div>
    </div>

    <footer style="text-align:center;padding:20px 16px 32px;">
        <nav aria-label="Liens légaux" style="display:flex;justify-content:center;gap:20px;flex-wrap:wrap;">
            <a href="legal/confidentialite.php" style="color:rgba(232,224,212,0.35);font-size:0.78rem;text-decoration:none;">🔒 Confidentialité</a>
            <a href="legal/conditions.php"      style="color:rgba(232,224,212,0.35);font-size:0.78rem;text-decoration:none;">📜 CGU</a>
            <a href="legal/cookies.php"         style="color:rgba(232,224,212,0.35);font-size:0.78rem;text-decoration:none;">🍪 Cookies</a>
        </nav>
        <p style="color:rgba(232,224,212,0.2);font-size:0.72rem;margin-top:8px;">© <?= date('Y') ?> iMots CI 🇨🇮 — Fait avec ❤️ en Côte d'Ivoire</p>
    </footer>

    <script>
        window.username   = <?= json_encode($username) ?>;
        window.csrfToken  = <?= json_encode($csrfToken) ?>;
        window.vapidKey   = 'BHpcuD9GQ0Q6PoQHujWBr3l-vKzQPr4YhBYY5HqJHK5Z6iFy23f-q8kmN22PKI3F8n3UYcHHpf2leBjP5GDe3-w';
        
        // Lien de paiement (Jeko / Mobile Money / Wave)
        window.paymentLink     = <?= json_encode($payment_link) ?>;
        window.wavePaymentLink = <?= json_encode($payment_link) ?>; // alias
        
        // BASE_PATH calculé dynamiquement : '/' en prod Railway, chemin local en XAMPP
        window.BASE_PATH  = <?= json_encode(rtrim(dirname($_SERVER['SCRIPT_NAME']), '/')) ?>;
        window.CRENEAU           = <?= creneau_actuel() ?>;
        window.PROCHAIN_MOT_DANS = <?= creneau_secondes_restantes() ?>;

        // Système de pièces, indices & boutique
        window.initialCoins  = <?= (int) $userCoins ?>;
        window.initialStreak = <?= (int) $userStreak ?>;
        window.coinCosts     = {
            lettre: <?= (int) COINS_COST_LETTRE ?>,
            definition: <?= (int) COINS_COST_DEFINITION ?>
        };
        window.coinPacks     = <?= json_encode($coinPacks, JSON_UNESCAPED_UNICODE) ?>;
    </script>
    <script src="js/main.js?v=20261209"></script>

    <!-- BANNIERE PWA -->
    <div id="pwaInstallBanner" style="display:none; position:fixed; bottom:20px; left:50%; transform:translateX(-50%); width:90%; max-width:400px; background:var(--sombre2); border: 2px solid var(--vert); border-radius:12px; padding:15px; box-shadow:0 10px 30px rgba(0,0,0,0.5); z-index:9999; text-align:center;">
        <button onclick="fermerPwaBanner()" style="position:absolute; top:5px; right:10px; background:none; border:none; color:var(--texte); font-size:24px; cursor:pointer; line-height:1;">&times;</button>
        <div style="display:flex; align-items:center; gap:10px; text-align:left;">
            <img src="assets/icons/icon-76.png" style="width:50px; height:50px; border-radius:10px; box-shadow: 0 4px 10px rgba(0,0,0,0.3);">
            <div>
                <h3 style="margin:0; font-size:16px; color:var(--orange);">Installer iMots CI</h3>
                <p id="pwaInstallText" style="margin:5px 0 0 0; font-size:13px; color:var(--blanc); line-height:1.4;">Joue plus facilement, installe le jeu directement sur ton écran d'accueil !</p>
            </div>
        </div>
        <button id="pwaInstallBtn" class="btn-principal" style="width:100%; margin-top:15px; padding:10px; font-size:14px; display:none; background:var(--vert); box-shadow:none;">Installer l'application</button>
    </div>
</body>
</html>
