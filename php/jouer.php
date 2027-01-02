<?php
/**
 * jouer.php — endpoint principal du jeu.
 *
 * POST mot + tentatives → validation, calcul, sauvegarde score.
 * GET (sans mot) → retourne uniquement la longueur du mot du jour.
 * Le mot du jour n'est JAMAIS transmis au client.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/lettres.php';

session_start();
header('Content-Type: application/json');

// Vérification du mode maintenance (bloque les requêtes AJAX hors admin)
verifier_maintenance('site');

// --- Authentification ---
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['erreur' => 'Non connecté.']);
    exit;
}

$conn       = db_connect();
$aujourdhui = date('Y-m-d');
$creneau    = creneau_actuel();

// ============================================================
// GET : retourner uniquement la longueur du mot du jour
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $motDuJour = normaliser_saisie(_obtenir_mot_du_jour($conn, $aujourdhui, $creneau));
    $longueur  = $motDuJour ? mb_strlen($motDuJour, 'UTF-8') : 0;

    // Vérifier si l'utilisateur a déjà gagné aujourd'hui (sync multi-appareils)
    $userId   = (int) $_SESSION['user_id'];
    $chkScore = $conn->prepare('SELECT tentatives FROM scores WHERE user_id = ? AND date_jour = ? AND creneau = ? AND trouve = 1');
    $chkScore->bind_param('isi', $userId, $aujourdhui, $creneau);
    $chkScore->execute();
    $scoreRow  = $chkScore->get_result()->fetch_assoc();
    $dejaGagne = !!$scoreRow;

    $definition = '';
    if ($dejaGagne && $motDuJour) {
        $defStmt = $conn->prepare('SELECT definition FROM mots WHERE UPPER(mot) = ? OR UPPER(mot) = ?');
        $defBase = lettre_base($motDuJour);
        $defStmt->bind_param('ss', $motDuJour, $defBase);
        $defStmt->execute();
        $defRow     = $defStmt->get_result()->fetch_assoc();
        $definition = $defRow ? ($defRow['definition'] ?? '') : '';
    }

    // Mot partenaire ?
    $stmtP = $conn->prepare("SELECT est_partenaire FROM mots_du_jour WHERE date_jour = ? AND creneau = ?");
    $stmtP->bind_param('si', $aujourdhui, $creneau);
    $stmtP->execute();
    $pRow = $stmtP->get_result()->fetch_assoc();
    $estPartenaire = $pRow ? (bool)$pRow['est_partenaire'] : false;

    // Solde pièces, série et indices déjà achetés sur ce créneau
    $stU = $conn->prepare('SELECT coins, streak_jours FROM users WHERE id = ?');
    $stU->bind_param('i', $userId);
    $stU->execute();
    $uRow = $stU->get_result()->fetch_assoc();
    $coins       = $uRow ? (int)$uRow['coins'] : 0;
    $streakJours = $uRow ? (int)$uRow['streak_jours'] : 0;

    $indicesLettres = [];
    $indiceDef      = null;
    $indiceGratuit  = null;
    $stI = $conn->prepare('SELECT type_indice, position_lettre, valeur FROM indices_utilises WHERE user_id = ? AND date_jour = ? AND creneau = ? ORDER BY id ASC');
    $stI->bind_param('isi', $userId, $aujourdhui, $creneau);
    $stI->execute();
    $resI = $stI->get_result();
    while ($rowI = $resI->fetch_assoc()) {
        if ($rowI['type_indice'] === 'lettre' && $rowI['position_lettre'] !== null) {
            $indicesLettres[(string)$rowI['position_lettre']] = $rowI['valeur'];
        } elseif ($rowI['type_indice'] === 'definition') {
            $indiceDef = $rowI['valeur'];
        } elseif ($rowI['type_indice'] === 'gratuit') {
            $indiceGratuit = $rowI['valeur'];
        }
    }

    $indiceGratuit = ($motDuJour !== '')
        ? generer_indice_gratuit_creneau($conn, $aujourdhui, $creneau, $motDuJour)
        : null;

    $podiumCreneau = obtenir_podium_creneau($conn, $aujourdhui, $creneau);

    $conn->close();
    echo json_encode([
        'longueur'          => $longueur,
        'deja_gagne'        => $dejaGagne,
        'tentatives'        => $scoreRow ? (int)$scoreRow['tentatives'] : 0,
        'mot'               => $dejaGagne ? $motDuJour : null,
        'definition'        => $definition,
        'creneau'           => $creneau,
        'fin_dans'          => creneau_secondes_restantes(),
        'est_partenaire'    => $estPartenaire,
        'coins'             => $coins,
        'streak_jours'      => $streakJours,
        'indices_lettres'   => (object)$indicesLettres,
        'indice_definition' => $indiceDef,
        'indice_gratuit'    => $indiceGratuit,
        'podium_creneau'    => $podiumCreneau,
    ]);
    exit;
}

// ============================================================
// POST : jouer
// ============================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['erreur' => 'Méthode non autorisée.']);
    exit;
}

// --- CSRF ---
csrf_check_ajax();

// --- Anti-triche / Anti brute-force (Rate-limiting serveur) ---
$nowFloat   = microtime(true);
$lastTry    = (float) ($_SESSION['jouer_last_try'] ?? 0.0);
if ($lastTry > 0 && ($nowFloat - $lastTry) < 0.35) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'message' => '⏳ Doucement ! Attends un instant avant de proposer un autre mot.']);
    $conn->close();
    exit;
}
$_SESSION['jouer_last_try'] = $nowFloat;

$rlWindow = $_SESSION['jouer_rl_ts'] ?? [];
$rlWindow = array_values(array_filter($rlWindow, static fn($t) => ($nowFloat - (float)$t) < 60.0));
if (count($rlWindow) >= 35) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'message' => '🛡️ Trop d\'essais trop vite ! Patiente quelques secondes.']);
    $conn->close();
    exit;
}
$rlWindow[] = $nowFloat;
$_SESSION['jouer_rl_ts'] = $rlWindow;

// --- Entrée ---
$motPropose = normaliser_saisie($_POST['mot'] ?? '');

if ($motPropose === '' || !mot_valide($motPropose)) {
    echo json_encode(['ok' => false, 'message' => 'Mot invalide (2 à 30 caractères).']);
    $conn->close();
    exit;
}

// --- Mot du jour ---
if (!jeu_est_lance()) {
    echo json_encode(['ok' => false, 'message' => '⏳ Le jeu est bloqué à zéro jusqu\'au 1er janvier 2027 !']);
    $conn->close();
    exit;
}
$motDuJour = normaliser_saisie(_obtenir_mot_du_jour($conn, $aujourdhui, $creneau));

if (!$motDuJour) {
    echo json_encode(['ok' => false, 'message' => 'Mot du jour indisponible.']);
    $conn->close();
    exit;
}

// Tous les mots sont acceptés — pas de validation dictionnaire
// ============================================================
// CALCULS (serveur uniquement)
// ============================================================
$lettresMDJ  = preg_split('//u', $motDuJour,  -1, PREG_SPLIT_NO_EMPTY);
$lettresMot  = preg_split('//u', $motPropose, -1, PREG_SPLIT_NO_EMPTY);
$longueurMDJ = count($lettresMDJ);
$longueurMot = count($lettresMot);

// Lettres de base pour comparaison insensible aux accents (É == E, Ç == C, etc.)
$baseMDJ = array_map('lettre_base', $lettresMDJ);
$baseMot = array_map('lettre_base', $lettresMot);

// 1. Initialiser le tableau des états (0 = gris, 1 = jaune, 2 = vert)
$positions       = array_fill(0, $longueurMot, 0);
$lettresTrouvees = [];

// Passe 1 : Trouver les lettres bien placées (Vert = 2)
for ($i = 0; $i < $longueurMot; $i++) {
    if (isset($baseMDJ[$i]) && $baseMot[$i] === $baseMDJ[$i]) {
        $positions[$i]       = 2;
        $lettresTrouvees[$i] = $lettresMDJ[$i]; // Vraie lettre (accentuée si MDJ l'est)
    }
}

// 2. Score de proximité global (sur lettres de base)
$copie    = $baseMDJ;
$communes = 0;
$utilises = [];

for ($i = 0; $i < $longueurMot; $i++) {
    $c = $baseMot[$i];
    foreach ($copie as $j => $l) {
        if ($l === $c && !in_array($j, $utilises, true)) {
            $communes++;
            $utilises[] = $j;
            break;
        }
    }
}

// Victoire si le mot correspond exactement (avec ou sans accents)
$gagne = (lettre_base($motPropose) === lettre_base($motDuJour));
if ($gagne) {
    $score = 100.0;
} else {
    // Si ce n'est pas le mot exact, le score prend en compte les lettres en trop
    // et ne peut JAMAIS atteindre 100.00%
    $denominateur = max($longueurMDJ, $longueurMot);
    $rawScore     = ($denominateur > 0) ? round(($communes / $denominateur) * 100, 2) : 0.0;
    $score        = min(99.0, $rawScore);
}

// 3. Emoji (nouvelle échelle 4 tranches + 100%)
// 0–24 : 🥶 | 25–49 : 🌤️ | 50–74 : 🥵 | 75–99 : 🔥 | 100 : 🎉
if      ($gagne)        $emoji = '🎉';
elseif ($score >= 75)   $emoji = '🔥';
elseif ($score >= 50)   $emoji = '🥵';
elseif ($score >= 25)   $emoji = '🌤️';
else                    $emoji = '🥶';

// ============================================================
// SCORE & RÉCOMPENSES PIÈCES EN BASE (uniquement si gagné, une fois par créneau)
// ============================================================
$userId = (int) $_SESSION['user_id'];

// Compteur d'essais suivi côté serveur (empêche de truquer un score "1 essai" via DevTools)
$slotKey = "essais_{$aujourdhui}_c{$creneau}";
$_SESSION[$slotKey] = (int) ($_SESSION[$slotKey] ?? 0) + 1;
$tentativesServeur  = $_SESSION[$slotKey];
$tentativesClient   = max(1, (int) ($_POST['tentatives'] ?? 1));
$tentatives         = max($tentativesServeur, $tentativesClient);
$coinsGagnes     = 0;
$bonusSerie      = 0;
$bonusTop3       = 0;
$bonusParrainage = 0;
$rangCreneau     = 0;
$streakJours     = 0;

if ($gagne) {
    $chk = $conn->prepare('SELECT id FROM scores WHERE user_id = ? AND date_jour = ? AND creneau = ?');
    $chk->bind_param('isi', $userId, $aujourdhui, $creneau);
    $chk->execute();
    if ($chk->get_result()->num_rows === 0) {
        $maintenant = date('Y-m-d H:i:s');
        $ins = $conn->prepare('INSERT INTO scores (user_id, date_jour, creneau, tentatives, trouve, created_at) VALUES (?, ?, ?, ?, 1, ?)');
        $ins->bind_param('isiis', $userId, $aujourdhui, $creneau, $tentatives, $maintenant);
        $ins->execute();
        $scoreInsertId = (int) $conn->insert_id;

        // 1. Gain de base pour avoir trouvé le mot
        $coinsGagnes = COINS_REWARD_VICTOIRE;
        modifier_pieces($conn, $userId, $coinsGagnes, 'victoire_mot', "{$aujourdhui}_c{$creneau}");

        // 2. Bonus "Top 3 Rapide" : +10 pièces pour les 3 premiers joueurs du créneau
        $stRang = $conn->prepare('SELECT COUNT(*) AS rang FROM scores WHERE date_jour = ? AND creneau = ? AND trouve = 1 AND id <= ?');
        $stRang->bind_param('sii', $aujourdhui, $creneau, $scoreInsertId);
        $stRang->execute();
        $rangRow = $stRang->get_result()->fetch_assoc();
        $rangCreneau = $rangRow ? (int) $rangRow['rang'] : 0;
        if ($rangCreneau >= 1 && $rangCreneau <= 3) {
            $bonusTop3 = COINS_BONUS_TOP3;
            modifier_pieces($conn, $userId, $bonusTop3, 'bonus_top3', "{$aujourdhui}_c{$creneau}_rang{$rangCreneau}");
        }

        // 3. Calcul de la série de jours consécutifs + vérification parrainage
        $stU = $conn->prepare('SELECT streak_jours, last_win_date, referred_by, referral_rewarded FROM users WHERE id = ?');
        $stU->bind_param('i', $userId);
        $stU->execute();
        $uRow = $stU->get_result()->fetch_assoc();
        $oldStreak   = $uRow ? (int)$uRow['streak_jours'] : 0;
        $lastWinDate = $uRow ? $uRow['last_win_date'] : null;
        $referredBy  = ($uRow && !empty($uRow['referred_by'])) ? (int)$uRow['referred_by'] : 0;
        $refRewarded = ($uRow && !empty($uRow['referral_rewarded']));
        $hier        = date('Y-m-d', strtotime('-1 day'));

        if ($lastWinDate !== $aujourdhui) {
            if ($lastWinDate === $hier) {
                $streakJours = $oldStreak + 1;
                $bonusSerie  = min(COINS_STREAK_MAX, $streakJours * COINS_STREAK_STEP);
                modifier_pieces($conn, $userId, $bonusSerie, 'bonus_serie', "streak_{$streakJours}_{$aujourdhui}");
            } else {
                $streakJours = 1;
            }
            $updS = $conn->prepare('UPDATE users SET streak_jours = ?, last_win_date = ? WHERE id = ?');
            $updS->bind_param('isi', $streakJours, $aujourdhui, $userId);
            $updS->execute();
        } else {
            $streakJours = max(1, $oldStreak);
        }

        // 4. Bonus Parrainage (+25 pièces pour le parrain ET le filleul lors de sa 1re victoire)
        if ($referredBy > 0 && $referredBy !== $userId && !$refRewarded) {
            $updRef = $conn->prepare('UPDATE users SET referral_rewarded = 1 WHERE id = ? AND referral_rewarded = 0');
            $updRef->bind_param('i', $userId);
            $updRef->execute();
            if ($updRef->affected_rows === 1) {
                $bonusParrainage = COINS_BONUS_PARRAINAGE;
                modifier_pieces($conn, $userId, $bonusParrainage, 'bonus_parrainage_filleul', "parrain_{$referredBy}");
                modifier_pieces($conn, $referredBy, $bonusParrainage, 'bonus_parrainage_parrain', "filleul_{$userId}");
            }
        }
    }
}

$soldeActuel = obtenir_solde_pieces($conn, $userId);
if ($streakJours === 0) {
    $stS = $conn->prepare('SELECT streak_jours FROM users WHERE id = ?');
    $stS->bind_param('i', $userId);
    $stS->execute();
    $sRow = $stS->get_result()->fetch_assoc();
    $streakJours = $sRow ? (int)$sRow['streak_jours'] : 0;
}

// Définition du mot (uniquement si gagné)
$definition = '';
if ($gagne) {
    $defStmt = $conn->prepare('SELECT definition FROM mots WHERE UPPER(mot) = ? OR UPPER(mot) = ?');
    $defBase = lettre_base($motDuJour);
    $defStmt->bind_param('ss', $motDuJour, $defBase);
    $defStmt->execute();
    $defRow = $defStmt->get_result()->fetch_assoc();
    $definition = $defRow ? ($defRow['definition'] ?? '') : '';
}

// Mot partenaire ?
$stmtP2 = $conn->prepare("SELECT est_partenaire FROM mots_du_jour WHERE date_jour = ? AND creneau = ?");
$stmtP2->bind_param('si', $aujourdhui, $creneau);
$stmtP2->execute();
$pRow2 = $stmtP2->get_result()->fetch_assoc();
$estPartenairePost = $pRow2 ? (bool)$pRow2['est_partenaire'] : false;

$podiumCreneau = $gagne ? obtenir_podium_creneau($conn, $aujourdhui, $creneau) : null;

$conn->close();

echo json_encode([
    'ok'               => true,
    'valide'           => true,
    'positions'        => $positions,
    'score'            => $score,
    'emoji'            => $emoji,
    'gagne'            => $gagne,
    'longueurMDJ'      => $longueurMDJ,
    'definition'       => $definition,
    'est_partenaire'   => $estPartenairePost,
    'lettresTrouvees'  => $lettresTrouvees,
    'mot_correct'      => $gagne ? $motDuJour : null,
    'coins'            => $soldeActuel,
    'coins_gagnes'     => $coinsGagnes,
    'bonus_serie'      => $bonusSerie,
    'bonus_top3'       => $bonusTop3,
    'bonus_parrainage' => $bonusParrainage,
    'rang_creneau'     => $rangCreneau,
    'streak_jours'     => $streakJours,
    'podium_creneau'   => $podiumCreneau,
]);

// ============================================================
// Fonction interne : obtenir ou auto-assigner le mot du jour
// ============================================================
function _obtenir_mot_du_jour(mysqli $conn, string $date, int $creneau): string {
    return assigner_mot_creneau($conn, $date, $creneau);
}
?>
