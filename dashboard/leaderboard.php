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
$tab    = ($_GET['tab'] ?? 'semaine') === 'general' ? 'general' : 'semaine';

// Lundi de la semaine courante (fuseau Africa/Abidjan)
$lundiSemaine    = date('Y-m-d', strtotime('monday this week'));
$dimancheSemaine = date('Y-m-d', strtotime('sunday this week'));
$labelSemaine    = date('d/m', strtotime($lundiSemaine)) . ' – ' . date('d/m', strtotime($dimancheSemaine));

// 1. Podium Top 3 du créneau en cours
$podiumCreneau = obtenir_podium_creneau($conn, date('Y-m-d'), creneau_actuel());

// 2. Classement de la Semaine (remis à zéro chaque lundi)
$stSem = $conn->prepare('
    SELECT
        u.id,
        u.username,
        COUNT(s.id)                 AS victoires,
        MAX(s.created_at)           AS dernier_trouve,
        MIN(s.tentatives)           AS meilleur,
        (SELECT COUNT(*) FROM scores s2 WHERE s2.user_id = u.id AND s2.trouve = 1) AS victoires_totales
    FROM scores s
    JOIN users u ON u.id = s.user_id
    WHERE s.trouve = 1 AND s.date_jour >= ?
    GROUP BY u.id, u.username
    ORDER BY victoires DESC, dernier_trouve ASC
    LIMIT 20
');
$stSem->bind_param('s', $lundiSemaine);
$stSem->execute();
$joueursSemaine = $stSem->get_result()->fetch_all(MYSQLI_ASSOC);

// 3. Classement Général
$stGen = $conn->prepare('
    SELECT
        u.id,
        u.username,
        COUNT(s.id)                 AS victoires,
        COUNT(s.id)                 AS victoires_totales,
        MAX(s.created_at)           AS dernier_trouve,
        MIN(s.tentatives)           AS meilleur
    FROM scores s
    JOIN users u ON u.id = s.user_id
    WHERE s.trouve = 1
    GROUP BY u.id, u.username
    ORDER BY victoires DESC, dernier_trouve ASC
    LIMIT 20
');
$stGen->execute();
$joueursGeneral = $stGen->get_result()->fetch_all(MYSQLI_ASSOC);

$conn->close();

$joueurs = ($tab === 'semaine') ? $joueursSemaine : $joueursGeneral;
$medals  = ['🥇', '🥈', '🥉'];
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
    <title>Classement – iMots CI 🇨🇮</title>
    <link rel="stylesheet" href="dashboard.css?v=20261207">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
    <nav class="dash-nav">
        <a href="../index.php"><i class="fa-solid fa-arrow-left"></i> Retour au jeu</a>
        <a href="profile.php"><i class="fa-solid fa-user"></i> Mon Profil</a>
        <a href="../inscription/logout.php" class="btn-logout"><i class="fa-solid fa-right-from-bracket"></i> Déconnexion</a>
    </nav>

    <h1>🏆 Classement iMots CI</h1>
    <p style="text-align:center;font-size:13px;color:#aaa;margin-top:-4px;margin-bottom:18px;">
        Classé par victoires, puis par ordre d'arrivée ⚡
    </p>

    <!-- PODIUM TOP 3 RAPIDE DU CRÉNEAU EN COURS -->
    <div class="podium-card">
        <div class="podium-header">
            <span>⚡ Top 3 Rapide · Créneau <?= creneau_libelle(creneau_actuel()) ?></span>
            <span class="podium-bonus-pill">+<?= COINS_BONUS_TOP3 ?> 🪙 bonus</span>
        </div>
        <?php if (empty($podiumCreneau)): ?>
            <p class="podium-empty">Personne n'a encore trouvé ce mot ! Sois dans le Top 3 pour rafler +<?= COINS_BONUS_TOP3 ?> 🪙 🚀</p>
        <?php else: ?>
            <div class="podium-list">
                <?php foreach ($podiumCreneau as $p): ?>
                    <div class="podium-item place-<?= $p['place'] ?>">
                        <span class="podium-medal"><?= $medals[$p['place'] - 1] ?? '#' . $p['place'] ?></span>
                        <span class="podium-user">
                            <strong><?= htmlspecialchars($p['username']) ?></strong>
                            <small><?= $p['rang_emoji'] ?> <?= htmlspecialchars($p['rang_nom']) ?></small>
                        </span>
                        <span class="podium-meta"><?= htmlspecialchars($p['heure']) ?> · <?= $p['tentatives'] ?> essai<?= $p['tentatives'] > 1 ? 's' : '' ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- ONGLETS : TOP SEMAINE / GÉNÉRAL -->
    <div class="tabs-bar">
        <a href="?tab=semaine" class="tab-btn <?= $tab === 'semaine' ? 'active' : '' ?>">
            🔥 Top Semaine <small>(<?= $labelSemaine ?>)</small>
        </a>
        <a href="?tab=general" class="tab-btn <?= $tab === 'general' ? 'active' : '' ?>">
            🏆 Général
        </a>
    </div>

    <div class="container">
        <?php if (empty($joueurs)): ?>
            <p style="text-align:center;padding:30px;opacity:.6">
                <?= $tab === 'semaine'
                    ? 'Aucune victoire cette semaine pour l\'instant. Prends la 1re place dès maintenant ! 🔥'
                    : 'Aucune victoire enregistrée pour l\'instant.' ?>
            </p>
        <?php else: ?>
        <table class="leaderboard-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Joueur & Rang</th>
                    <th>🏆</th>
                    <th>⏱️ Dernier</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($joueurs as $i => $row):
                $dateV    = !empty($row['dernier_trouve']) ? new DateTime($row['dernier_trouve']) : null;
                $heureTxt = $dateV ? ($dateV->format('Y-m-d') === date('Y-m-d') ? $dateV->format('H\hi') : $dateV->format('d/m H\hi')) : '-';
                $rang     = calculer_rang_joueur((int) ($row['victoires_totales'] ?? $row['victoires']));
                $isMe     = ((int) $row['id'] === $userId);
            ?>
                <tr class="<?= $i < 3 ? 'top-' . ($i + 1) : '' ?> <?= $isMe ? 'row-me' : '' ?>">
                    <td><?= $medals[$i] ?? '#' . ($i + 1) ?></td>
                    <td class="col-player">
                        <span class="player-name"><?= htmlspecialchars($row['username']) ?><?= $isMe ? ' <small>(Toi)</small>' : '' ?></span>
                        <span class="rank-pill" style="color:<?= $rang['color'] ?>;background:<?= $rang['bg'] ?>;border-color:<?= $rang['color'] ?>40;">
                            <?= $rang['emoji'] ?> <?= htmlspecialchars($rang['nom']) ?>
                        </span>
                    </td>
                    <td><strong><?= (int) $row['victoires'] ?></strong></td>
                    <td title="<?= (int) $row['meilleur'] ?> essai(s)"><?= $heureTxt ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <!-- LÉGENDE DES RANGS IVOIRIENS -->
    <div class="ranks-legend">
        <h3>🏅 Les Rangs iMots CI</h3>
        <div class="ranks-grid">
            <span>🌱 Apprenti <small>(0+)</small></span>
            <span>🚌 Gbaka <small>(3+)</small></span>
            <span>🔥 Boss du Quartier <small>(10+)</small></span>
            <span>🦁 Vieux Père <small>(25+)</small></span>
            <span>👑 Légende CI <small>(50+)</small></span>
        </div>
    </div>
</body>
</html>
