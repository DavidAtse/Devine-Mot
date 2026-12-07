<?php
session_start();
require_once __DIR__ . '/../php/config.php';

// Vérification du mode maintenance
verifier_maintenance('site');

if (!isset($_SESSION['user_id'])) {
    header('Location: ../inscription/login.php');
    exit();
}

$conn   = db_connect();
$userId = (int) $_SESSION['user_id'];

$stmt = $conn->prepare('
    SELECT
        COUNT(*)                                AS total,
        SUM(trouve = 1)                         AS victoires,
        MIN(CASE WHEN trouve = 1 THEN tentatives END) AS meilleur
    FROM scores
    WHERE user_id = ?
');
$stmt->bind_param('i', $userId);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();

$total     = (int) ($data['total'] ?? 0);
$victoires = (int) ($data['victoires'] ?? 0);
$meilleur  = $data['meilleur'] !== null ? (int) $data['meilleur'] : null;
$serie     = _calculer_serie($conn, $userId);
$rang      = calculer_rang_joueur($victoires);

$stmt2 = $conn->prepare('SELECT username, coins FROM users WHERE id = ?');
$stmt2->bind_param('i', $userId);
$stmt2->execute();
$user       = $stmt2->get_result()->fetch_assoc();
$rawUser    = $user['username'] ?? '';
$username   = htmlspecialchars($rawUser);
$userCoins  = (int) ($user['coins'] ?? 0);

// Statistiques de parrainage
$stRef = $conn->prepare('SELECT COUNT(*) AS total_ref, SUM(referral_rewarded = 1) AS valides FROM users WHERE referred_by = ?');
$stRef->bind_param('i', $userId);
$stRef->execute();
$refRow      = $stRef->get_result()->fetch_assoc();
$refTotal    = (int) ($refRow['total_ref'] ?? 0);
$refValides  = (int) ($refRow['valides'] ?? 0);
$refCoinsWin = $refValides * COINS_BONUS_PARRAINAGE;

$conn->close();

// Lien de parrainage personnel
$scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host      = $_SERVER['HTTP_HOST'] ?? 'davedev.alwaysdata.net';
$dir       = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if (str_ends_with($dir, '/dashboard')) {
    $dir = substr($dir, 0, -10);
}
$inviteUrl = $scheme . '://' . $host . $dir . '/inscription/register.php?ref=' . rawurlencode($rawUser);
$waText    = "🇨🇮🔥 Viens tester ton vocabulaire ivoirien sur *iMots CI* !\n\nInscris-toi avec mon lien et gagne *+" . COINS_BONUS_INSCRIPTION . " 🪙* tout de suite + *+" . COINS_BONUS_PARRAINAGE . " 🪙 bonus* dès ton 1er mot trouvé :\n👉 " . $inviteUrl;
$waHref    = 'https://wa.me/?text=' . rawurlencode($waText);

function _calculer_serie(mysqli $conn, int $userId): int {
    $stmt = $conn->prepare('
        SELECT date_jour, MAX(trouve) AS trouve FROM scores
        WHERE user_id = ?
        GROUP BY date_jour
        ORDER BY date_jour DESC
    ');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $rows  = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $serie = 0;
    $prev  = null;
    foreach ($rows as $row) {
        if ($row['trouve'] != 1) break;
        $d = new DateTime($row['date_jour']);
        if ($prev !== null) {
            $diff = (clone $prev)->diff($d)->days;
            if ($diff !== 1) break;
        }
        $serie++;
        $prev = $d;
    }
    return $serie;
}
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
    <title>Mon Profil – iMots CI 🇨🇮</title>
    <link rel="stylesheet" href="dashboard.css?v=20261207">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
    <nav class="dash-nav">
        <a href="../index.php"><i class="fa-solid fa-arrow-left"></i> Retour au jeu</a>
        <a href="leaderboard.php"><i class="fa-solid fa-trophy"></i> Classement</a>
        <a href="../inscription/logout.php" class="btn-logout"><i class="fa-solid fa-right-from-bracket"></i> Déconnexion</a>
    </nav>

    <h1>📊 Mon Profil</h1>
    <p class="pseudo">
        👤 <?= $username ?>
        <span class="rank-pill" style="margin-left:6px;color:<?= $rang['color'] ?>;background:<?= $rang['bg'] ?>;border-color:<?= $rang['color'] ?>55;">
            <?= $rang['emoji'] ?> <?= htmlspecialchars($rang['nom']) ?>
        </span>
    </p>

    <!-- PROGRESSION DU RANG -->
    <div class="card rank-progress-card">
        <div class="rank-prog-top">
            <span><?= $rang['emoji'] ?> <strong><?= htmlspecialchars($rang['nom']) ?></strong></span>
            <?php if ($rang['prochain_nom']): ?>
                <small>Encore <b><?= $rang['manquant'] ?></b> victoire<?= $rang['manquant'] > 1 ? 's' : '' ?> pour <?= htmlspecialchars($rang['prochain_nom']) ?></small>
            <?php else: ?>
                <small style="color:#4ade80;">Rang maximum atteint ! 👑</small>
            <?php endif; ?>
        </div>
        <div class="rank-prog-track">
            <div class="rank-prog-fill" style="width:<?= (int) $rang['pct'] ?>%;background:<?= $rang['color'] ?>;"></div>
        </div>
    </div>

    <div class="card">
        <div class="stat">
            <span class="stat-icon">🪙</span>
            <span class="stat-label">Solde de pièces</span>
            <span class="highlight" style="color:#FDE047;"><?= $userCoins ?> 🪙</span>
        </div>
        <div class="stat">
            <span class="stat-icon">🎮</span>
            <span class="stat-label">Parties jouées</span>
            <span class="highlight"><?= $total ?></span>
        </div>
        <div class="stat">
            <span class="stat-icon">🏆</span>
            <span class="stat-label">Victoires</span>
            <span class="highlight"><?= $victoires ?></span>
        </div>
        <div class="stat">
            <span class="stat-icon">⚡</span>
            <span class="stat-label">Meilleur score</span>
            <span class="highlight"><?= $meilleur !== null ? "{$meilleur} essai" . ($meilleur > 1 ? 's' : '') : '—' ?></span>
        </div>
        <div class="stat">
            <span class="stat-icon">🔥</span>
            <span class="stat-label">Série en cours</span>
            <span class="highlight"><?= $serie ?> jour<?= $serie > 1 ? 's' : '' ?></span>
        </div>
    </div>

    <!-- CARTE PARRAINAGE WHATSAPP -->
    <div class="card referral-card">
        <h3>🤝 Invite tes amis & gagne +<?= COINS_BONUS_PARRAINAGE ?> 🪙</h3>
        <p class="ref-desc">
            Partage ton lien personnel sur WhatsApp : dès qu'un ami s'inscrit et trouve son <strong>1er mot</strong>, vous recevez chacun <strong>+<?= COINS_BONUS_PARRAINAGE ?> pièces</strong> !
        </p>

        <div class="ref-stats-row">
            <div><strong><?= $refTotal ?></strong><small>Invités</small></div>
            <div><strong><?= $refValides ?></strong><small>Validés</small></div>
            <div><strong style="color:#FDE047;">+<?= $refCoinsWin ?> 🪙</strong><small>Gagnées</small></div>
        </div>

        <div class="ref-link-box">
            <input type="text" id="refLinkInput" value="<?= htmlspecialchars($inviteUrl) ?>" readonly>
            <button type="button" id="btnCopyRef" onclick="copierLienRef()">Copier</button>
        </div>

        <a href="<?= htmlspecialchars($waHref) ?>" target="_blank" rel="noopener noreferrer" class="btn-wa-invite">
            <i class="fa-brands fa-whatsapp"></i> Inviter sur WhatsApp (+<?= COINS_BONUS_PARRAINAGE ?> 🪙)
        </a>
    </div>

    <?php if ($total === 0): ?>
    <p style="text-align:center;opacity:.5;margin-top:20px">Aucune partie jouée. <a href="../index.php" style="color:#F77F00">Jouer maintenant →</a></p>
    <?php endif; ?>

    <script>
        function copierLienRef() {
            const inp = document.getElementById('refLinkInput');
            const btn = document.getElementById('btnCopyRef');
            if (!inp) return;
            navigator.clipboard?.writeText(inp.value).then(() => {
                if (btn) { btn.textContent = 'Copié ✅'; setTimeout(() => btn.textContent = 'Copier', 2000); }
            }).catch(() => {
                inp.select();
                document.execCommand('copy');
                if (btn) { btn.textContent = 'Copié ✅'; setTimeout(() => btn.textContent = 'Copier', 2000); }
            });
        }
    </script>
</body>
</html>
