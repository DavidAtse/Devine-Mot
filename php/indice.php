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
if (!in_array($type, ['lettre', 'definition', 'gratuit'], true)) {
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
// INDICE TYPE 0 : INDICE MYSTÈRE GRATUIT ALÉATOIRE (0 pièce, 1x/créneau)
// 4 types tirés au sort : charade/devinette, extrait définition masquée,
// lettre présente (position secrète), ou piste d'ambiance.
// ============================================================
if ($type === 'gratuit') {
    $stChkFree = $conn->prepare("SELECT valeur FROM indices_utilises WHERE user_id = ? AND date_jour = ? AND creneau = ? AND type_indice = 'gratuit' LIMIT 1");
    $stChkFree->bind_param('isi', $userId, $aujourdhui, $creneau);
    $stChkFree->execute();
    $prevFree = $stChkFree->get_result()->fetch_assoc();
    if ($prevFree) {
        $solde = obtenir_solde_pieces($conn, $userId);
        $conn->close();
        echo json_encode([
            'ok'          => true,
            'type'        => 'gratuit',
            'indice'      => $prevFree['valeur'],
            'cout'        => 0,
            'coins'       => $solde,
            'deja_achete' => true,
        ]);
        exit;
    }

    $defBase = lettre_base($motDuJour);

    // 1. Pool de mini-charades / devinettes culturelles CI
    $charades = [
        'GARBA'        => "🎭 Devinette : On me déguste chaud au bord de la route avec de l'attiéké, du thon frit et du piment !",
        'ATTIEKE'      => "🎭 Devinette : Semoule star de la Côte d'Ivoire, inséparable du poisson braisé ou du thon !",
        'FOUTOU'       => "🎭 Devinette : On me pile avec amour dans un mortier pour accompagner la sauce graine ou arachide !",
        'ALLOCO'       => "🎭 Devinette : Doré, sucré et croustillant, impossible de résister à mon odeur le soir au quartier !",
        'PLACALI'      => "🎭 Devinette : Pâte toute douce qui adore nager dans une bonne sauce gombo ou kplala !",
        'KEDJENOU'     => "🎭 Devinette : Je mijote doucement à l'étouffée sans une goutte d'eau ajoutée !",
        'CHOUKOUYA'    => "🎭 Devinette : Mon parfum d'épices sur la braise attire tout le monde au maquis le soir !",
        'BISSAP'       => "🎭 Devinette : Bien glacé et tout rouge, je rafraîchis toute la Côte d'Ivoire !",
        'GNAMANKOUDJI' => "🎭 Devinette : Je pique un peu la gorge, mais bien frais je réveille tout de suite !",
        'GBAKA'        => "🎭 Devinette : Mon apprenti crie la destination accroché à ma porte dans tout Abidjan !",
        'MAQUIS'       => "🎭 Devinette : Lieu sacré où l'on partage braisé, musique et bonne ambiance à ciel ouvert !",
        'NOUCHI'       => "🎭 Devinette : Langage urbain super créatif né dans les rues d'Abidjan !",
        'ZOUGLOU'      => "🎭 Devinette : Musique 100 % ivoirienne née dans les cités universitaires, drôle et engagée !",
        'ABIDJAN'      => "🎭 Devinette : On m'appelle la Perle des Lagunes et je ne dors presque jamais !",
        'YAMOUSSOUKRO' => "🎭 Devinette : Capitale politique célèbre pour sa gigantesque basilique et ses crocodiles !",
        'BOUAKE'       => "🎭 Devinette : Grande métropole carrefour au cœur du Centre ivoirien !",
        'YOPOUGON'     => "🎭 Devinette : Plus grande commune d'Abidjan, reine incontestée de l'ambiance !",
        'COCODY'       => "🎭 Devinette : Commune résidentielle et universitaire connue pour la Riviera et les Deux-Plateaux !",
        'ABOBO'        => "🎭 Devinette : Grande commune populaire et pleine de vie au nord d'Abidjan !",
        'BASSAM'       => "🎭 Devinette : Première capitale du pays, célèbre pour ses plages et son patrimoine UNESCO !",
        'ASSINIE'      => "🎭 Devinette : Coin de paradis entre océan et lagune prisé tous les week-ends !",
        'MAN'          => "🎭 Devinette : Surnommée la ville aux 18 montagnes, célèbre pour ses cascades !",
        'KORHOGO'      => "🎭 Devinette : Capitale culturelle du Grand Nord, terre des tisserands et du balafon !",
        'DROGBA'       => "🎭 Devinette : Attaquant légendaire et ancien capitaine emblématique des Éléphants !",
        'ELEPHANT'     => "🎭 Devinette : Animal majestueux qui représente fièrement toute la Côte d'Ivoire !",
        'CACAO'        => "🎭 Devinette : Or brun dont la Côte d'Ivoire est le champion du monde !",
        'KOLA'         => "🎭 Devinette : Petite noix offerte en signe d'hospitalité et de respect chez les anciens !",
        'ZAOULI'       => "🎭 Devinette : Danse spectaculaire et masque du peuple Gouro classé à l'UNESCO !",
        'AWALE'        => "🎭 Devinette : Jeu de stratégie ancestral qui se joue avec des graines sur un plateau en bois !",
        'PAGNE'        => "🎭 Devinette : Tissu haut en couleurs qui illumine toutes les fêtes et cérémonies !",
    ];

    $candidats = [];

    // Type 1 : Charade / Devinette dédiée si disponible
    if (isset($charades[$defBase])) {
        $candidats[] = $charades[$defBase];
    }

    // Chercher la définition en base pour Types 2 & 4
    $defStmt = $conn->prepare('SELECT definition FROM mots WHERE UPPER(mot) = ? OR UPPER(mot) = ? LIMIT 1');
    $defStmt->bind_param('ss', $motDuJour, $defBase);
    $defStmt->execute();
    $defRow   = $defStmt->get_result()->fetch_assoc();
    $defBrute = trim($defRow['definition'] ?? '');

    if ($defBrute !== '') {
        // Type 2 : Extrait mystère court de la définition (mot masqué)
        $masque  = str_repeat('•', $longueurMDJ);
        $extrait = preg_replace('/' . preg_quote($motDuJour, '/') . '/iu', $masque, $defBrute);
        if ($defBase !== $motDuJour) {
            $extrait = preg_replace('/' . preg_quote($defBase, '/') . '/iu', $masque, $extrait);
        }
        $extrait = preg_replace('/\s+/', ' ', trim($extrait));
        if (mb_strlen($extrait, 'UTF-8') > 95) {
            $extrait = mb_substr($extrait, 0, 92, 'UTF-8') . '…';
        }
        $candidats[] = "🔍 Extrait mystère : « {$extrait} »";

        // Type 4 : Piste d'ambiance détectée automatiquement depuis la définition
        $lowDef = mb_strtolower($defBrute, 'UTF-8');
        if (preg_match('/(plat|sauce|boisson|fruit|beignet|viande|poisson|manioc|banane|jus|bière|pâte|bouillie|épice|condiment|manger|cuisine|riz|igname)/u', $lowDef)) {
            $candidats[] = "🍲 Piste d'ambiance : Ça se mange, ça se boit ou ça sent bon la cuisine !";
        } elseif (preg_match('/(ville|commune|quartier|région|capitale|fleuve|parc|montagne|lagune|plage|village|nord|sud|ouest|est|abidjan)/u', $lowDef)) {
            $candidats[] = "🗺️ Piste d'ambiance : C'est un lieu, une ville ou une commune à situer sur la carte !";
        } elseif (preg_match('/(nouchi|argot|expression|surnom|familier|terme|langue)/u', $lowDef)) {
            $candidats[] = "🗣️ Piste d'ambiance : Pur esprit Nouchi ou expression typique d'ici !";
        } elseif (preg_match('/(danse|musique|masque|tissu|tradition|peuple|fête|tambour|jeu|royaume|reine|roi)/u', $lowDef)) {
            $candidats[] = "🎶 Piste d'ambiance : Culture, musique, peuple ou tradition ivoirienne !";
        } elseif (preg_match('/(animal|oiseau|mammifère|arbre|forêt|savane|reptile|félin|poisson)/u', $lowDef)) {
            $candidats[] = "🌿 Piste d'ambiance : Direction la nature, la faune ou la flore !";
        } elseif (preg_match('/(sport|football|match|ballon|stade|champion|attaquant|équipe|coupe)/u', $lowDef)) {
            $candidats[] = "⚽ Piste d'ambiance : Univers du sport et de la compétition !";
        }
    }

    // Type 3 : Lettre présente dans le mot (position secrète — marche sur 100 % des mots !)
    $lettresUniques = array_values(array_unique($lettresMDJ));
    if (count($lettresUniques) > 1) {
        // Exclure la 1re lettre pour ne pas rendre trop facile, garder une lettre intérieure
        $poolLettres = array_slice($lettresUniques, 1);
        $lettreSecrete = $poolLettres[array_rand($poolLettres)];
        $candidats[] = "🔤 Indice mystère : Ce mot contient la lettre « {$lettreSecrete} » quelque part… mais à quelle place ?";
    }

    // Bonus structure (voyelles) pour enrichir encore le tirage aléatoire
    $nbVoyelles = preg_match_all('/[AEIOUYÀÂÄÉÈÊËÎÏÔÖÙÛÜ]/u', $motDuJour);
    $premiereEstVoyelle = preg_match('/^[AEIOUYÀÂÄÉÈÊËÎÏÔÖÙÛÜ]/u', $motDuJour) === 1;
    $candidats[] = "🧩 Piste structure : Ce mot de {$longueurMDJ} lettres compte {$nbVoyelles} voyelle" . ($nbVoyelles > 1 ? 's' : '') . " et commence par une " . ($premiereEstVoyelle ? 'voyelle' : 'consonne') . ".";

    // Tirage aléatoire parmi les candidats disponibles
    $indiceGratuit = $candidats[array_rand($candidats)];

    $insFree = $conn->prepare("INSERT INTO indices_utilises (user_id, date_jour, creneau, type_indice, position_lettre, valeur, cout) VALUES (?, ?, ?, 'gratuit', NULL, ?, 0)");
    $insFree->bind_param('isis', $userId, $aujourdhui, $creneau, $indiceGratuit);
    $insFree->execute();

    $solde = obtenir_solde_pieces($conn, $userId);
    $conn->close();

    echo json_encode([
        'ok'     => true,
        'type'   => 'gratuit',
        'indice' => $indiceGratuit,
        'cout'   => 0,
        'coins'  => $solde,
    ]);
    exit;
}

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
