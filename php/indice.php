<?php
/**
 * indice.php — Achat d'indices 100% côté serveur (débit atomique de pièces).
 *
 * POST:
 *   type = 'lettre'     (15 pièces) : révèle une lettre non encore connue du mot du créneau
 *   type = 'definition' (25 pièces) : révèle un indice basé sur la définition du mot (sans le mot)
 *   connues = "0,2,4"   (optionnel) : positions déjà trouvées par le joueur à exclure
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/lettres.php';

session_start();
appliquer_headers_securite(true);
header('Content-Type: application/json; charset=utf-8');

verifier_maintenance('site');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'erreur' => 'Non connecté.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'erreur' => 'Méthode non autorisée.']);
    exit;
}

csrf_check_ajax();

$type = trim($_POST['type'] ?? 'lettre');
if (!in_array($type, ['lettre', 'definition'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erreur' => 'Type d\'indice invalide.']);
    exit;
}

$conn       = db_connect();
$userId     = (int) $_SESSION['user_id'];
$aujourdhui = date('Y-m-d');
$creneau    = creneau_actuel();

// Vérifier si le joueur a déjà gagné sur ce créneau
$chkWin = $conn->prepare('SELECT id FROM scores WHERE user_id = ? AND date_jour = ? AND creneau = ? AND trouve = 1');
$chkWin->bind_param('isi', $userId, $aujourdhui, $creneau);
$chkWin->execute();
if ($chkWin->get_result()->num_rows > 0) {
    $solde = obtenir_solde_pieces($conn, $userId);
    $conn->close();
    echo json_encode(['ok' => false, 'erreur' => 'Tu as déjà trouvé le mot de ce créneau !', 'coins' => $solde]);
    exit;
}

// Récupérer le mot du créneau côté serveur UNIQUEMENT
$motDuJour = normaliser_saisie(assigner_mot_creneau($conn, $aujourdhui, $creneau));
if (!$motDuJour) {
    $conn->close();
    echo json_encode(['ok' => false, 'erreur' => 'Mot du jour indisponible.']);
    exit;
}

$lettresMDJ  = preg_split('//u', $motDuJour, -1, PREG_SPLIT_NO_EMPTY);
$longueurMDJ = count($lettresMDJ);

// ============================================================
// INDICE TYPE 1 : RÉVÉLER UNE LETTRE (15 pièces)
// ============================================================
if ($type === 'lettre') {
    $cout = COINS_COST_LETTRE;

    // Positions déjà connues : indices déjà achetés en BDD + positions trouvées par le client
    $positionsConnues = [];
    $stPrev = $conn->prepare("SELECT position_lettre FROM indices_utilises WHERE user_id = ? AND date_jour = ? AND creneau = ? AND type_indice = 'lettre'");
    $stPrev->bind_param('isi', $userId, $aujourdhui, $creneau);
    $stPrev->execute();
    $resPrev = $stPrev->get_result();
    while ($r = $resPrev->fetch_assoc()) {
        if ($r['position_lettre'] !== null) {
            $positionsConnues[(int) $r['position_lettre']] = true;
        }
    }

    $connuesStr = trim($_POST['connues'] ?? '');
    if ($connuesStr !== '') {
        foreach (explode(',', $connuesStr) as $p) {
            $idx = (int) trim($p);
            if ($idx >= 0 && $idx < $longueurMDJ) {
                $positionsConnues[$idx] = true;
            }
        }
    }

    // Lister les positions encore masquées
    $disponibles = [];
    for ($i = 0; $i < $longueurMDJ; $i++) {
        if (!isset($positionsConnues[$i])) {
            $disponibles[] = $i;
        }
    }

    // On garde au moins 1 lettre à deviner si possible (sauf si déjà toutes connues)
    if (count($disponibles) <= 1) {
        $solde = obtenir_solde_pieces($conn, $userId);
        $conn->close();
        echo json_encode([
            'ok'     => false,
            'erreur' => 'Tu as déjà presque toutes les lettres ! Tente ta chance pour trouver le mot !',
            'coins'  => $solde,
        ]);
        exit;
    }

    // Choisir une position aléatoire parmi les disponibles
    $posChoisie    = $disponibles[array_rand($disponibles)];
    $lettreRevelee = $lettresMDJ[$posChoisie];

    // Débit atomique côté serveur
    $conn->begin_transaction();
    try {
        $nouveauSolde = modifier_pieces($conn, $userId, -$cout, 'indice_lettre', "{$aujourdhui}_c{$creneau}_p{$posChoisie}");
        if ($nouveauSolde < 0) {
            $conn->rollback();
            $soldeActuel = obtenir_solde_pieces($conn, $userId);
            $conn->close();
            echo json_encode([
                'ok'                 => false,
                'insufficient_coins' => true,
                'cout'               => $cout,
                'coins'              => $soldeActuel,
                'erreur'             => "Solde insuffisant ({$soldeActuel} 🪙). Il te faut {$cout} pièces pour cet indice.",
            ]);
            exit;
        }

        $ins = $conn->prepare('INSERT INTO indices_utilises (user_id, date_jour, creneau, type_indice, position_lettre, valeur, cout) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $typeStr = 'lettre';
        $ins->bind_param('isisisi', $userId, $aujourdhui, $creneau, $typeStr, $posChoisie, $lettreRevelee, $cout);
        $ins->execute();

        $conn->commit();
        $conn->close();

        echo json_encode([
            'ok'       => true,
            'type'     => 'lettre',
            'position' => $posChoisie,
            'lettre'   => $lettreRevelee,
            'cout'     => $cout,
            'coins'    => $nouveauSolde,
        ]);
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('[iMots] Erreur indice lettre : ' . $e->getMessage());
        $conn->close();
        http_response_code(500);
        echo json_encode(['ok' => false, 'erreur' => 'Erreur serveur lors de l\'achat de l\'indice.']);
        exit;
    }
}

// ============================================================
// INDICE TYPE 2 : INDICE DE DÉFINITION (25 pièces)
// ============================================================
$cout = COINS_COST_DEFINITION;

// Déjà acheté sur ce créneau ? On le renvoie gratuitement sans redébiter
$stDefPrev = $conn->prepare("SELECT valeur FROM indices_utilises WHERE user_id = ? AND date_jour = ? AND creneau = ? AND type_indice = 'definition' LIMIT 1");
$stDefPrev->bind_param('isi', $userId, $aujourdhui, $creneau);
$stDefPrev->execute();
$prevRow = $stDefPrev->get_result()->fetch_assoc();
if ($prevRow) {
    $solde = obtenir_solde_pieces($conn, $userId);
    $conn->close();
    echo json_encode([
        'ok'           => true,
        'type'         => 'definition',
        'indice'       => $prevRow['valeur'],
        'deja_achete'  => true,
        'cout'         => 0,
        'coins'        => $solde,
    ]);
    exit;
}

// Chercher la définition en base
$defStmt = $conn->prepare('SELECT definition FROM mots WHERE UPPER(mot) = ? OR UPPER(mot) = ? LIMIT 1');
$defBase = lettre_base($motDuJour);
$defStmt->bind_param('ss', $motDuJour, $defBase);
$defStmt->execute();
$defRow = $defStmt->get_result()->fetch_assoc();
$defBrute = trim($defRow['definition'] ?? '');

if ($defBrute === '') {
    // Fallback intelligent si pas de définition : donne première lettre + nombre de syllabes/longueur
    $indiceTexte = "Ce mot ivoirien comporte {$longueurMDJ} lettres et commence par « {$lettresMDJ[0]} ».";
} else {
    // Masquer le mot secret (avec ou sans accents) s'il apparaît dans la définition
    $masque = str_repeat('•', $longueurMDJ);
    $indiceTexte = preg_replace('/' . preg_quote($motDuJour, '/') . '/iu', $masque, $defBrute);
    if ($defBase !== $motDuJour) {
        $indiceTexte = preg_replace('/' . preg_quote($defBase, '/') . '/iu', $masque, $indiceTexte);
    }
    if (mb_strlen($indiceTexte, 'UTF-8') > 220) {
        $indiceTexte = mb_substr($indiceTexte, 0, 217, 'UTF-8') . '…';
    }
}

$conn->begin_transaction();
try {
    $nouveauSolde = modifier_pieces($conn, $userId, -$cout, 'indice_definition', "{$aujourdhui}_c{$creneau}");
    if ($nouveauSolde < 0) {
        $conn->rollback();
        $soldeActuel = obtenir_solde_pieces($conn, $userId);
        $conn->close();
        echo json_encode([
            'ok'                 => false,
            'insufficient_coins' => true,
            'cout'               => $cout,
            'coins'              => $soldeActuel,
            'erreur'             => "Solde insuffisant ({$soldeActuel} 🪙). Il te faut {$cout} pièces pour cet indice.",
        ]);
        exit;
    }

    $ins = $conn->prepare('INSERT INTO indices_utilises (user_id, date_jour, creneau, type_indice, position_lettre, valeur, cout) VALUES (?, ?, ?, ?, NULL, ?, ?)');
    $typeStr = 'definition';
    $ins->bind_param('isissi', $userId, $aujourdhui, $creneau, $typeStr, $indiceTexte, $cout);
    $ins->execute();

    $conn->commit();
    $conn->close();

    echo json_encode([
        'ok'     => true,
        'type'   => 'definition',
        'indice' => $indiceTexte,
        'cout'   => $cout,
        'coins'  => $nouveauSolde,
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    error_log('[iMots] Erreur indice définition : ' . $e->getMessage());
    $conn->close();
    http_response_code(500);
    echo json_encode(['ok' => false, 'erreur' => 'Erreur serveur lors de l\'achat de l\'indice.']);
}
