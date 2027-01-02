<?php
/**
 * config.php — Configuration globale et connexion DB.
 * Inclure avec require_once dans chaque fichier PHP.
 */

// Durcissement global PHP & Cookies de session (avant tout session_start)
if (function_exists('header_remove')) {
    @header_remove('X-Powered-By');
}
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ||
        ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
    );
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if ($isHttps) {
        ini_set('session.cookie_secure', '1');
    }
}

// 0. Environnement Alwaysdata (hôte alwaysdata.net ou dossier /home/davedev ou /home/imots)
$isAlwaysdata = (
    str_contains($_SERVER['HTTP_HOST'] ?? '', 'alwaysdata.net') ||
    is_dir('/home/davedev') ||
    is_dir('/home/imots') ||
    getenv('ALWAYSDATA') !== false
);

// Redirection automatique des requêtes depuis l'ancien serveur Railway vers le site Alwaysdata
if (isset($_SERVER['HTTP_HOST']) && str_contains($_SERVER['HTTP_HOST'], 'railway.app')) {
    $targetHost = str_contains($_SERVER['HTTP_HOST'] ?? '', 'alwaysdata.net') ? $_SERVER['HTTP_HOST'] : 'davedev.alwaysdata.net';
    header('Location: https://' . $targetHost . ($_SERVER['REQUEST_URI'] ?? '/'), true, 302);
    exit;
}

if ($isAlwaysdata) {
    // Détection dynamique du compte Alwaysdata (davedev ou imots)
    $homeDir = getenv('HOME') ?: (is_dir('/home/davedev') ? '/home/davedev' : (is_dir('/home/imots') ? '/home/imots' : ''));
    $adAccount = basename($homeDir ?: '') ?: 'davedev';
    if ($adAccount === '' || $adAccount === 'home') $adAccount = 'davedev';

    // Mot de passe sécurisé : lu depuis variable d'environnement ou fichier externe hors webroot
    $adPass = getenv('ALWAYSDATA_DB_PASS');
    $envDbFile = $homeDir ? ($homeDir . '/env_db.php') : ('/home/' . $adAccount . '/env_db.php');
    if (!$adPass && file_exists($envDbFile)) {
        $adConfig = require $envDbFile;
        $adPass = $adConfig['DB_PASS'] ?? '';
    }

    define('DB_HOST', "mysql-{$adAccount}.alwaysdata.net");
    define('DB_PORT', 3306);
    define('DB_USER', $adAccount);
    define('DB_PASS', $adPass ?: (getenv('DB_PASS') ?: ''));
    define('DB_NAME', "{$adAccount}_jeu");
} else {
    // 1. Tente de lire une URL complète (ex: mysql://user:pass@host:port/db)
    $dbUrl = getenv('MYSQL_PUBLIC_URL') ?: getenv('MYSQL_URL') ?: getenv('DATABASE_URL');
    if ($dbUrl) {
        $parsed = parse_url($dbUrl);
        define('DB_HOST', $parsed['host'] ?? 'localhost');
        define('DB_PORT', (int)($parsed['port'] ?? 3306));
        define('DB_USER', $parsed['user'] ?? 'root');
        define('DB_PASS', $parsed['pass'] ?? '');
        define('DB_NAME', ltrim($parsed['path'], '/') ?: 'jeu_mot');
    } else {
        // 2. Sinon, utilise les variables séparées ou les valeurs locales (XAMPP)
        define('DB_HOST', getenv('MYSQLHOST')     ?: 'localhost');
        define('DB_PORT', (int)(getenv('MYSQLPORT') ?: 3306));
        define('DB_USER', getenv('MYSQLUSER')     ?: 'root');
        define('DB_PASS', getenv('MYSQLPASSWORD') ?: '');
        define('DB_NAME', getenv('MYSQLDATABASE') ?: 'jeu_mot');
    }
}

// =============================================
// MODE MAINTENANCE / SUSPENSION DU SITE
// =============================================
// 'site'         : Tout le site et les inscriptions sont suspendus (recommandé pour grosse mise à jour)
// 'inscriptions' : Seules les inscriptions sont suspendues (jeu & connexion restent ouverts)
// false          : Site ouvert normalement (mode standard)
define('MAINTENANCE_MODE', 'site');

/**
 * Indique si le mode maintenance est actuellement actif pour un périmètre donné.
 * Ouverture 100 % AUTOMATIQUE dès le 1er janvier 2027 à 00h00 (heure d'Abidjan) :
 * dès que jeu_est_lance() passe à true, la maintenance se désactive toute seule !
 */
function maintenance_est_active(string $scope = 'all'): bool {
    if (!defined('MAINTENANCE_MODE') || !MAINTENANCE_MODE) {
        return false;
    }

    // Ouverture automatique à 00h00 le 1er janvier 2027 (heure d'Abidjan)
    if (function_exists('jeu_est_lance') && jeu_est_lance()) {
        return false;
    }

    if ($scope === 'inscriptions' && MAINTENANCE_MODE !== 'site' && MAINTENANCE_MODE !== 'inscriptions') {
        return false;
    }

    if (MAINTENANCE_MODE === 'inscriptions' && $scope !== 'inscriptions') {
        return false;
    }

    return true;
}

/**
 * Intercepte la requête courante si le mode maintenance est actif.
 * Seul un administrateur authentifié (is_admin = 1 en base) peut accéder au site.
 */
function verifier_maintenance(string $scope = 'all'): void {
    if (!maintenance_est_active($scope)) {
        return;
    }

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // Nettoyer tout ancien flag de bypass de session hérité
    unset($_SESSION['admin_bypass']);

    // Vérifier is_admin en base pour l'utilisateur connecté
    if (!empty($_SESSION['user_id']) && !isset($_SESSION['is_admin'])) {
        try {
            $connAdm = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
            if (!$connAdm->connect_error) {
                $stmtAdm = $connAdm->prepare('SELECT is_admin FROM users WHERE id = ?');
                $stmtAdm->bind_param('i', $_SESSION['user_id']);
                $stmtAdm->execute();
                $resAdm = $stmtAdm->get_result()->fetch_assoc();
                $_SESSION['is_admin'] = (bool)($resAdm['is_admin'] ?? false);
                $connAdm->close();
            }
        } catch (Throwable $t) {
            // Silence
        }
    }

    // Seul un administrateur authentifié laisse passer
    if (!empty($_SESSION['is_admin'])) {
        return;
    }

    // Réponse JSON si requête AJAX
    $isAjax = (
        (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
        (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) ||
        (isset($_SERVER['HTTP_X_CSRF_TOKEN']))
    );
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(503);
        echo json_encode([
            'erreur' => 'Le site est actuellement en pause pour une grosse mise à jour. Réouverture très bientôt !'
        ]);
        exit();
    }

    // Affichage de la page de maintenance
    http_response_code(503);
    header('Retry-After: 3600');
    $maintenanceFile = __DIR__ . '/../maintenance.php';
    if (file_exists($maintenanceFile)) {
        require $maintenanceFile;
        exit();
    }
}

define('GAME_LAUNCH_DATE', '2027-01-01'); // Lancement officiel : 1er janvier 2027 !
define('TIMEZONE', 'Africa/Abidjan');

// =============================================
// ÉCONOMIE DES PIÈCES & COÛTS DES INDICES
// =============================================
define('COINS_BONUS_INSCRIPTION', 30); // Bonus offert à la création du compte
define('COINS_REWARD_VICTOIRE',   15); // Gain à chaque mot trouvé
define('COINS_STREAK_STEP',        5); // +5 pièces par jour consécutif
define('COINS_STREAK_MAX',        25); // Plafond du bonus de série journalier
define('COINS_COST_LETTRE',       15); // Coût pour révéler une lettre
define('COINS_COST_DEFINITION',   25); // Coût pour révéler un indice de définition
define('COINS_BONUS_TOP3',        10); // Bonus supplémentaire pour les 3 premiers d'un créneau
define('COINS_BONUS_PARRAINAGE',  25); // Bonus pour parrain + filleul à la 1re victoire du filleul
define('COINS_BONUS_NOTIFS',      10); // Bonus unique offert à l'activation des rappels push

date_default_timezone_set(TIMEZONE);

/**
 * Retourne une connexion MySQLi en utf8mb4.
 * En cas d'erreur, répond proprement (JSON ou HTML) et arrête.
 */
function db_connect(): mysqli {
    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        $conn->set_charset('utf8mb4');
        $conn->query("SET time_zone = '+00:00'"); // Fuseau horaire Africa/Abidjan (UTC+0)
        _assurer_schema_creneaux($conn);
        return $conn;
    } catch (Exception $e) {
        // Journaliser l'erreur côté serveur SANS exposer les infos sensibles
        error_log('[DevineMot] DB connexion échouée : ' . $e->getMessage());

        $isAjax = (
            (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
            (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) ||
            (isset($_SERVER['HTTP_X_CSRF_TOKEN']))
        );
        if ($isAjax) {
            header('Content-Type: application/json');
            http_response_code(500);
            echo json_encode(['erreur' => 'Erreur serveur. Réessaie dans quelques instants.']);
        } else {
            http_response_code(500);
            echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Erreur — DevineMot CI</title></head>
                <body style="font-family:sans-serif;text-align:center;margin-top:80px;background:#1a1a1a;color:#fff;">
                <h2>⚠️ Service temporairement indisponible</h2>
                <p>Nous rencontrons un problème technique. Merci de réessayer dans quelques instants.</p>
                <a href="/" style="color:#F77F00;">← Retour à l\'accueil</a>
                </body></html>';
        }
        exit;
    }
}

/**
 * Indique si la date de lancement officiel (2027-01-01) est atteinte.
 */
function jeu_est_lance(): bool {
    return date('Y-m-d') >= GAME_LAUNCH_DATE;
}

/**
 * Retourne le numéro du jour depuis la date de lancement :
 * 0 avant le 1er janvier 2027, puis 1 le 1er janvier 2027, 2 le 2 janvier, etc.
 */
function jour_numero(): int {
    $launch = new DateTime(GAME_LAUNCH_DATE);
    $today  = new DateTime(date('Y-m-d'));
    if ($today < $launch) {
        return 0;
    }
    return 1 + (int) $launch->diff($today)->days;
}
/**
 * ====== 4 MOTS PAR JOUR (créneaux de 6h, heure d'Abidjan) ======
 * 0 : 00h-06h | 1 : 06h-12h | 2 : 12h-18h | 3 : 18h-00h
 */
define('CRENEAUX_PAR_JOUR', 4);
define('HEURES_PAR_CRENEAU', 6);

/** Créneau courant (0 à 3). */
function creneau_actuel(): int {
    return intdiv((int) date('G'), HEURES_PAR_CRENEAU);
}

/** Secondes restantes avant le prochain mot. */
function creneau_secondes_restantes(): int {
    $depuisMinuit = ((int) date('G')) * 3600 + ((int) date('i')) * 60 + (int) date('s');
    $fin = (intdiv((int) date('G'), HEURES_PAR_CRENEAU) + 1) * HEURES_PAR_CRENEAU * 3600;
    return max(1, $fin - $depuisMinuit);
}

/** Libellé lisible d'un créneau, ex : "06h - 12h". */
function creneau_libelle(int $c): string {
    $debut = $c * HEURES_PAR_CRENEAU;
    $fin   = ($debut + HEURES_PAR_CRENEAU) % 24;
    return sprintf('%02dh - %02dh', $debut, $fin);
}

/** Position du mot dans la liste ordonnée (4 mots consommés par jour). */
function index_mot_courant(): int {
    return max(0, jour_numero() - 1) * CRENEAUX_PAR_JOUR + creneau_actuel();
}

/**
 * Migration automatique et idempotente : ajoute la colonne `creneau`
 * dans `scores` et `mots_du_jour` (les anciennes lignes = créneau 0).
 */
function _assurer_schema_creneaux(mysqli $conn): void {
    try {
        $r = $conn->query("SHOW COLUMNS FROM scores LIKE 'creneau'");
        if ($r && $r->num_rows === 0) {
            $conn->query("ALTER TABLE scores ADD COLUMN creneau TINYINT NOT NULL DEFAULT 0 AFTER date_jour");
        }
        $r = $conn->query("SHOW COLUMNS FROM mots_du_jour LIKE 'creneau'");
        if ($r && $r->num_rows === 0) {
            $conn->query("ALTER TABLE mots_du_jour
                ADD COLUMN creneau TINYINT NOT NULL DEFAULT 0 AFTER date_jour,
                DROP INDEX date_jour,
                ADD UNIQUE KEY uq_date_creneau (date_jour, creneau)");
        }
        $r2 = $conn->query("SHOW COLUMNS FROM mots_du_jour LIKE 'est_partenaire'");
        if ($r2 && $r2->num_rows === 0) {
            $conn->query("ALTER TABLE mots_du_jour ADD COLUMN est_partenaire TINYINT(1) NOT NULL DEFAULT 0 AFTER mot");
        }
        $conn->query("CREATE TABLE IF NOT EXISTS `dons` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `user_id` INT DEFAULT NULL,
            `donateur` VARCHAR(100) NOT NULL,
            `montant` INT NOT NULL DEFAULT 0,
            `moyen` VARCHAR(50) NOT NULL DEFAULT 'Wave',
            `statut` VARCHAR(20) NOT NULL DEFAULT 'confirme',
            `source` VARCHAR(50) NOT NULL DEFAULT 'site',
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_statut` (`statut`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Auto-seed des 3 anciens dons désactivé pour permettre un tableau de bord à 0 FCFA au lancement 2027

        // Rétroactivité / Nettoyage : les clics enregistrés depuis le site non validés passent en 'en_attente'
        $conn->query("UPDATE `dons` SET `statut` = 'en_attente' WHERE `source` = 'site' AND `statut` = 'confirme'");

        // Lancement officiel du jeu : Jour 1 (2026-10-09 à 12h) - Remise à zéro de tous les scores et tentatives de test
        $conn->query("CREATE TABLE IF NOT EXISTS `system_flags` (
            `flag_key` VARCHAR(50) NOT NULL PRIMARY KEY,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $chkReset = $conn->query("SELECT flag_key FROM `system_flags` WHERE flag_key = 'reset_lancement_officiel_20261009'");
        if ($chkReset && $chkReset->num_rows === 0) {
            $conn->query("DELETE FROM `scores`");
            $conn->query("ALTER TABLE `scores` AUTO_INCREMENT = 1");
            $conn->query("DELETE FROM `tentatives`");
            $conn->query("ALTER TABLE `tentatives` AUTO_INCREMENT = 1");
            $conn->query("INSERT INTO `system_flags` (`flag_key`) VALUES ('reset_lancement_officiel_20261009')");
        }

        // Migration fuseau horaire Abidjan (UTC+0) : correction du décalage de +2h hérité du serveur Alwaysdata (France UTC+2)
        $chkTime = $conn->query("SELECT flag_key FROM `system_flags` WHERE flag_key = 'fix_timezone_abidjan_20261009'");
        if ($chkTime && $chkTime->num_rows === 0) {
            $conn->query("UPDATE `scores` SET `created_at` = DATE_SUB(`created_at`, INTERVAL 2 HOUR) WHERE `date_jour` = '2026-10-09'");
            $conn->query("UPDATE `dons` SET `created_at` = DATE_SUB(`created_at`, INTERVAL 2 HOUR) WHERE DATE(`created_at`) = '2026-10-09'");
            $conn->query("UPDATE `users` SET `created_at` = DATE_SUB(`created_at`, INTERVAL 2 HOUR) WHERE DATE(`created_at`) = '2026-10-09'");
            $conn->query("INSERT INTO `system_flags` (`flag_key`) VALUES ('fix_timezone_abidjan_20261009')");
        }

        // TIMESTAMP est automatiquement converti par SET time_zone = '+00:00'. Rétablissement de l'heure exacte.
        $chkTimeFix = $conn->query("SELECT flag_key FROM `system_flags` WHERE flag_key = 'restore_timestamp_utc_20261009'");
        if ($chkTimeFix && $chkTimeFix->num_rows === 0) {
            $conn->query("UPDATE `scores` SET `created_at` = DATE_ADD(`created_at`, INTERVAL 2 HOUR) WHERE `date_jour` = '2026-10-09'");
            $conn->query("UPDATE `users` SET `created_at` = DATE_ADD(`created_at`, INTERVAL 2 HOUR) WHERE DATE(`created_at`) = '2026-10-09'");
            $conn->query("INSERT INTO `system_flags` (`flag_key`) VALUES ('restore_timestamp_utc_20261009')");
        }

        // Migration accents 2026-10-15 : normalisation des accents et nettoyage mojibake
        $chkAccents = $conn->query("SELECT flag_key FROM `system_flags` WHERE flag_key = 'accents_mots_20261015'");
        if ($chkAccents && $chkAccents->num_rows === 0) {
            $dictPath = __DIR__ . '/data/accents_mots.php';
            if (file_exists($dictPath)) {
                $dict = require $dictPath;
                $stmtMots = $conn->prepare("UPDATE mots SET mot = ? WHERE UPPER(mot) = ?");
                $stmtMDJ  = $conn->prepare("UPDATE mots_du_jour SET mot = ? WHERE UPPER(mot) = ?");
                foreach ($dict as $sans => $avec) {
                    $stmtMots->bind_param('ss', $avec, $sans);
                    $stmtMots->execute();
                    $stmtMDJ->bind_param('ss', $avec, $sans);
                    $stmtMDJ->execute();
                }
            }
            // Nettoyage spécifique des mots corrompus par un mauvais encodage passé
            $conn->query("UPDATE mots SET mot = 'FÉTICHE' WHERE mot LIKE '%TICHE%'");
            $conn->query("UPDATE mots SET mot = 'AWALÉ' WHERE mot LIKE 'AWAL%'");
            $conn->query("UPDATE mots SET mot = 'TAÏ' WHERE mot LIKE 'TA%' AND LENGTH(mot) <= 6");
            $conn->query("UPDATE mots SET mot = 'HIRÉ' WHERE mot LIKE 'HIR%'");
            $conn->query("UPDATE mots SET mot = 'ADIAKÉ' WHERE mot LIKE 'ADIAK%'");
            $conn->query("UPDATE mots SET mot = 'ATTÉCOUBÉ' WHERE mot LIKE 'ATT%COUB%'");
            $conn->query("UPDATE mots SET mot = 'KONATÉ' WHERE mot LIKE 'KONAT%'");
            $conn->query("UPDATE mots SET mot = 'DJÉKANOU' WHERE mot LIKE 'DJ%KANOU'");
            $conn->query("UPDATE mots SET mot = 'YAKASSÉ' WHERE mot LIKE 'YAKASS%'");

            $conn->query("UPDATE mots_du_jour SET mot = 'FÉTICHE' WHERE mot LIKE '%TICHE%'");
            $conn->query("UPDATE mots_du_jour SET mot = 'AWALÉ' WHERE mot LIKE 'AWAL%'");
            $conn->query("UPDATE mots_du_jour SET mot = 'TAÏ' WHERE mot LIKE 'TA%' AND LENGTH(mot) <= 6");
            $conn->query("UPDATE mots_du_jour SET mot = 'HIRÉ' WHERE mot LIKE 'HIR%'");
            $conn->query("UPDATE mots_du_jour SET mot = 'ADIAKÉ' WHERE mot LIKE 'ADIAK%'");
            $conn->query("UPDATE mots_du_jour SET mot = 'ATTÉCOUBÉ' WHERE mot LIKE 'ATT%COUB%'");
            $conn->query("UPDATE mots_du_jour SET mot = 'KONATÉ' WHERE mot LIKE 'KONAT%'");
            $conn->query("UPDATE mots_du_jour SET mot = 'DJÉKANOU' WHERE mot LIKE 'DJ%KANOU'");
            $conn->query("UPDATE mots_du_jour SET mot = 'YAKASSÉ' WHERE mot LIKE 'YAKASS%'");

            $conn->query("INSERT INTO `system_flags` (`flag_key`) VALUES ('accents_mots_20261015')");
        }

        // Migration pièces, boutique & indices (2026-12-01)
        $rCoins = $conn->query("SHOW COLUMNS FROM users LIKE 'coins'");
        if ($rCoins && $rCoins->num_rows === 0) {
            $conn->query("ALTER TABLE users ADD COLUMN coins INT NOT NULL DEFAULT 30 AFTER is_admin");
        }
        $rStreak = $conn->query("SHOW COLUMNS FROM users LIKE 'streak_jours'");
        if ($rStreak && $rStreak->num_rows === 0) {
            $conn->query("ALTER TABLE users ADD COLUMN streak_jours INT NOT NULL DEFAULT 0 AFTER coins");
        }
        $rLastWin = $conn->query("SHOW COLUMNS FROM users LIKE 'last_win_date'");
        if ($rLastWin && $rLastWin->num_rows === 0) {
            $conn->query("ALTER TABLE users ADD COLUMN last_win_date DATE DEFAULT NULL AFTER streak_jours");
        }

        $conn->query("CREATE TABLE IF NOT EXISTS `coin_packs` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `code` VARCHAR(30) NOT NULL,
            `nom` VARCHAR(60) NOT NULL,
            `coins` INT NOT NULL,
            `prix_fcfa` INT NOT NULL,
            `badge` VARCHAR(40) DEFAULT NULL,
            `actif` TINYINT(1) NOT NULL DEFAULT 1,
            `ordre` TINYINT NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_pack_code` (`code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $chkPacks = $conn->query("SELECT COUNT(*) FROM `coin_packs`");
        if ($chkPacks && (int)$chkPacks->fetch_row()[0] === 0) {
            $conn->query("INSERT INTO `coin_packs` (`code`, `nom`, `coins`, `prix_fcfa`, `badge`, `actif`, `ordre`) VALUES
                ('pack_100', 'Pack Garba',   50,  100, NULL,               1, 1),
                ('pack_200', 'Pack Alloco',  120, 200, '🔥 Populaire',     1, 2),
                ('pack_300', 'Pack Boss CI', 210, 300, '👑 Meilleur prix', 1, 3)");
        }

        $conn->query("CREATE TABLE IF NOT EXISTS `transactions` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `reference` VARCHAR(64) NOT NULL,
            `user_id` INT NOT NULL,
            `pack_id` INT NOT NULL,
            `coins` INT NOT NULL,
            `montant_fcfa` INT NOT NULL,
            `moyen_paiement` VARCHAR(30) NOT NULL,
            `provider` VARCHAR(30) NOT NULL DEFAULT 'cinetpay',
            `provider_tx_id` VARCHAR(100) DEFAULT NULL,
            `statut` ENUM('en_attente', 'paye', 'echoue', 'annule') NOT NULL DEFAULT 'en_attente',
            `raw_webhook` TEXT DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `paid_at` DATETIME DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_tx_reference` (`reference`),
            KEY `idx_tx_user` (`user_id`),
            KEY `idx_tx_statut` (`statut`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $conn->query("CREATE TABLE IF NOT EXISTS `coin_ledger` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `user_id` INT NOT NULL,
            `delta` INT NOT NULL,
            `raison` VARCHAR(60) NOT NULL,
            `meta` VARCHAR(120) DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_ledger_user` (`user_id`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $conn->query("CREATE TABLE IF NOT EXISTS `indices_utilises` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `user_id` INT NOT NULL,
            `date_jour` DATE NOT NULL,
            `creneau` TINYINT NOT NULL DEFAULT 0,
            `type_indice` VARCHAR(20) NOT NULL,
            `position_lettre` INT DEFAULT NULL,
            `valeur` VARCHAR(255) NOT NULL,
            `cout` INT NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_indices_slot` (`user_id`, `date_jour`, `creneau`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Migration parrainage (2026-12-07)
        $rRef = $conn->query("SHOW COLUMNS FROM users LIKE 'referred_by'");
        if ($rRef && $rRef->num_rows === 0) {
            $conn->query("ALTER TABLE users ADD COLUMN referred_by INT DEFAULT NULL AFTER last_win_date, ADD INDEX idx_users_referred_by (referred_by)");
        }
        $rRefRew = $conn->query("SHOW COLUMNS FROM users LIKE 'referral_rewarded'");
        if ($rRefRew && $rRefRew->num_rows === 0) {
            $conn->query("ALTER TABLE users ADD COLUMN referral_rewarded TINYINT(1) NOT NULL DEFAULT 0 AFTER referred_by");
        }

        // Migration coffre quotidien + messages admin (2026-12-09)
        $rChestDay = $conn->query("SHOW COLUMNS FROM users LIKE 'daily_chest_day'");
        if ($rChestDay && $rChestDay->num_rows === 0) {
            $conn->query("ALTER TABLE users ADD COLUMN daily_chest_day TINYINT NOT NULL DEFAULT 0 AFTER referral_rewarded");
        }
        $rChestLast = $conn->query("SHOW COLUMNS FROM users LIKE 'daily_chest_last'");
        if ($rChestLast && $rChestLast->num_rows === 0) {
            $conn->query("ALTER TABLE users ADD COLUMN daily_chest_last DATE DEFAULT NULL AFTER daily_chest_day");
        }
        $conn->query("CREATE TABLE IF NOT EXISTS `messages_admin` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `user_id` INT NOT NULL,
            `username` VARCHAR(60) NOT NULL,
            `categorie` VARCHAR(30) NOT NULL DEFAULT 'suggestion',
            `message` TEXT NOT NULL,
            `reponse_admin` TEXT DEFAULT NULL,
            `statut` ENUM('nouveau', 'lu', 'repondu') NOT NULL DEFAULT 'nouveau',
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `repondu_at` DATETIME DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_msg_user` (`user_id`, `created_at`),
            KEY `idx_msg_statut` (`statut`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Table de réinitialisation sécurisée des mots de passe (2026-12-30)
        $conn->query("CREATE TABLE IF NOT EXISTS `password_resets` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `user_id` INT NOT NULL,
            `token_hash` CHAR(64) NOT NULL,
            `expires_at` DATETIME NOT NULL,
            `used_at` DATETIME DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_reset_token_hash` (`token_hash`),
            KEY `idx_reset_user` (`user_id`, `expires_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        error_log('[iMots] Migration créneaux : ' . $e->getMessage());
    }
}

/**
 * Calcule le rang ivoirien d'un joueur en fonction de son nombre total de victoires.
 */
function calculer_rang_joueur(int $victoires): array {
    $paliers = [
        ['min' => 0,  'nom' => 'Apprenti',         'emoji' => '🌱', 'color' => '#94a3b8', 'bg' => 'rgba(148,163,184,0.16)'],
        ['min' => 3,  'nom' => 'Gbaka',            'emoji' => '🚌', 'color' => '#38bdf8', 'bg' => 'rgba(56,189,248,0.16)'],
        ['min' => 10, 'nom' => 'Boss du Quartier', 'emoji' => '🔥', 'color' => '#fb923c', 'bg' => 'rgba(251,146,60,0.18)'],
        ['min' => 25, 'nom' => 'Vieux Père',       'emoji' => '🦁', 'color' => '#facc15', 'bg' => 'rgba(250,204,21,0.18)'],
        ['min' => 50, 'nom' => 'Légende CI',       'emoji' => '👑', 'color' => '#4ade80', 'bg' => 'rgba(74,222,128,0.20)'],
    ];

    $actuel  = $paliers[0];
    $suivant = null;
    foreach ($paliers as $idx => $p) {
        if ($victoires >= $p['min']) {
            $actuel  = $p;
            $suivant = $paliers[$idx + 1] ?? null;
        }
    }

    $manquant = $suivant ? max(0, $suivant['min'] - $victoires) : 0;
    $pct = 100;
    if ($suivant) {
        $span = max(1, $suivant['min'] - $actuel['min']);
        $pct  = min(100, max(0, (int) round((($victoires - $actuel['min']) / $span) * 100)));
    }

    return [
        'nom'          => $actuel['nom'],
        'emoji'        => $actuel['emoji'],
        'color'        => $actuel['color'],
        'bg'           => $actuel['bg'],
        'prochain_nom' => $suivant ? ($suivant['emoji'] . ' ' . $suivant['nom']) : null,
        'manquant'     => $manquant,
        'pct'          => $pct,
    ];
}

/**
 * Retourne le podium (Top 3 rapide) du créneau en cours.
 */
function obtenir_podium_creneau(mysqli $conn, string $date, int $creneau): array {
    $st = $conn->prepare('
        SELECT
            u.username,
            s.tentatives,
            s.created_at,
            (SELECT COUNT(*) FROM scores s2 WHERE s2.user_id = u.id AND s2.trouve = 1) AS victoires_totales
        FROM scores s
        JOIN users u ON u.id = s.user_id
        WHERE s.date_jour = ? AND s.creneau = ? AND s.trouve = 1
        ORDER BY s.created_at ASC, s.id ASC
        LIMIT 3
    ');
    $st->bind_param('si', $date, $creneau);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $podium = [];
    foreach ($rows as $idx => $r) {
        $rang = calculer_rang_joueur((int) ($r['victoires_totales'] ?? 0));
        $podium[] = [
            'place'      => $idx + 1,
            'username'   => $r['username'],
            'tentatives' => (int) $r['tentatives'],
            'heure'      => !empty($r['created_at']) ? date('H\hi', strtotime($r['created_at'])) : '',
            'rang_emoji' => $rang['emoji'],
            'rang_nom'   => $rang['nom'],
        ];
    }
    return $podium;
}

/**
 * Retourne le solde de pièces actuel d'un utilisateur.
 */
function obtenir_solde_pieces(mysqli $conn, int $userId): int {
    $st = $conn->prepare('SELECT coins FROM users WHERE id = ?');
    $st->bind_param('i', $userId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    return $row ? (int)$row['coins'] : 0;
}

/**
 * Crédite (delta > 0) ou débite (delta < 0) des pièces côté serveur uniquement,
 * en journalisant dans `coin_ledger`. Retourne le nouveau solde (ou -1 si solde insuffisant).
 */
function modifier_pieces(mysqli $conn, int $userId, int $delta, string $raison, ?string $meta = null): int {
    if ($delta < 0) {
        $cout = abs($delta);
        $upd = $conn->prepare('UPDATE users SET coins = coins - ? WHERE id = ? AND coins >= ?');
        $upd->bind_param('iii', $cout, $userId, $cout);
        $upd->execute();
        if ($upd->affected_rows === 0) {
            return -1; // Solde insuffisant
        }
    } elseif ($delta > 0) {
        $upd = $conn->prepare('UPDATE users SET coins = coins + ? WHERE id = ?');
        $upd->bind_param('ii', $delta, $userId);
        $upd->execute();
    }
    if ($delta !== 0) {
        $ins = $conn->prepare('INSERT INTO coin_ledger (user_id, delta, raison, meta) VALUES (?, ?, ?, ?)');
        $ins->bind_param('iiss', $userId, $delta, $raison, $meta);
        $ins->execute();
    }
    return obtenir_solde_pieces($conn, $userId);
}


/**
 * Assure qu'un mot est assigné de façon stable et persistante à un créneau (date, créneau).
 * Si le mot existe déjà dans mots_du_jour, il est retourné tel quel (aucun recalcul).
 * Sinon, un mot disponible est choisi et verrouillé dans mots_du_jour.
 */
function assigner_mot_creneau(mysqli $conn, string $date, int $creneau): string {
    // Bloqué à zéro avant la date de lancement officiel (1er janvier 2027) : aucun mot ne passe
    if ($date < GAME_LAUNCH_DATE) {
        return '';
    }

    // 1. Déjà présent et non vide ?
    $stmt = $conn->prepare('SELECT mot FROM mots_du_jour WHERE date_jour = ? AND creneau = ?');
    $stmt->bind_param('si', $date, $creneau);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row && !empty($row['mot'])) {
        return mb_strtoupper(trim($row['mot']), 'UTF-8');
    }

    // 2. Mots déjà assignés récemment pour éviter les doublons rapprochés
    $dejaAssignes = [];
    $resU = $conn->query("SELECT mot FROM mots_du_jour WHERE mot IS NOT NULL AND mot != '' ORDER BY date_jour DESC, creneau DESC LIMIT 120");
    if ($resU) {
        while ($rU = $resU->fetch_row()) {
            if (!empty($rU[0])) $dejaAssignes[] = mb_strtoupper(trim($rU[0]), 'UTF-8');
        }
    }

    $total = (int) $conn->query('SELECT COUNT(*) FROM mots WHERE ordre IS NOT NULL')->fetch_row()[0];
    if ($total === 0) return '';

    // Calcul de l'index de départ déterministe
    $launch = new DateTime(GAME_LAUNCH_DATE);
    $dObj   = new DateTime($date);
    $jNum   = (int) $launch->diff($dObj)->days;
    $baseIdx = ($jNum * CRENEAUX_PAR_JOUR + $creneau) % $total;

    $motChoisi = '';
    // Trouver le premier mot non utilisé récemment
    for ($attempt = 0; $attempt < min(80, $total); $attempt++) {
        $idx = ($baseIdx + $attempt) % $total;
        $q = $conn->query("SELECT mot FROM mots WHERE ordre IS NOT NULL ORDER BY ordre ASC LIMIT 1 OFFSET {$idx}");
        if ($q && $r = $q->fetch_row()) {
            $cand = mb_strtoupper(trim($r[0] ?? ''), 'UTF-8');
            if ($cand !== '' && (!in_array($cand, $dejaAssignes, true) || $attempt >= 50)) {
                $motChoisi = $cand;
                break;
            }
        }
    }

    if ($motChoisi === '') {
        $q = $conn->query("SELECT mot FROM mots WHERE ordre IS NOT NULL ORDER BY ordre ASC LIMIT 1 OFFSET {$baseIdx}");
        $motChoisi = $q ? mb_strtoupper(trim($q->fetch_row()[0] ?? ''), 'UTF-8') : '';
    }

    if ($motChoisi !== '') {
        $ins = $conn->prepare('INSERT INTO mots_du_jour (date_jour, creneau, mot) VALUES (?, ?, ?)
                               ON DUPLICATE KEY UPDATE mot = VALUES(mot)');
        $ins->bind_param('sis', $date, $creneau, $motChoisi);
        $ins->execute();
    }

    return $motChoisi;
}

/**
 * Pré-planifie et verrouille les mots pour les N prochains jours dans mots_du_jour.
 * Garantit que la liste des prochains mots ne bouge JAMAIS quand un mot est supprimé ou ajouté.
 */
function garantir_mots_planifies(mysqli $conn, int $nbJours = 7): void {
    for ($d = 0; $d < $nbJours; $d++) {
        $date = date('Y-m-d', strtotime("+{$d} day"));
        if ($date < GAME_LAUNCH_DATE) {
            continue;
        }
        for ($c = 0; $c < CRENEAUX_PAR_JOUR; $c++) {
            assigner_mot_creneau($conn, $date, $c);
        }
    }
}


/**
 * Génère automatiquement un indice mystère gratuit, varié et déterministe pour un créneau donné
 * (même indice affiché automatiquement pour tout le créneau, sans bouton à cliquer).
 */
function generer_indice_gratuit_creneau(mysqli $conn, string $date, int $creneau, string $motDuJour): string {
    $mot = mb_strtoupper(trim($motDuJour), 'UTF-8');
    if ($mot === '') return '';

    $mapAcc = [
        'À'=>'A','Â'=>'A','Ä'=>'A','Á'=>'A',
        'É'=>'E','È'=>'E','Ê'=>'E','Ë'=>'E',
        'Î'=>'I','Ï'=>'I','Í'=>'I',
        'Ô'=>'O','Ö'=>'O','Ó'=>'O',
        'Ù'=>'U','Û'=>'U','Ü'=>'U','Ú'=>'U',
        'Ç'=>'C','Œ'=>'OE','Æ'=>'AE',
    ];
    $defBase     = strtr($mot, $mapAcc);
    $lettresMDJ  = preg_split('//u', $mot, -1, PREG_SPLIT_NO_EMPTY);
    $longueurMDJ = count($lettresMDJ);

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
    if (isset($charades[$defBase])) {
        $candidats[] = $charades[$defBase];
    }

    $defStmt = $conn->prepare('SELECT definition FROM mots WHERE UPPER(mot) = ? OR UPPER(mot) = ? LIMIT 1');
    $defStmt->bind_param('ss', $mot, $defBase);
    $defStmt->execute();
    $defRow   = $defStmt->get_result()->fetch_assoc();
    $defBrute = trim($defRow['definition'] ?? '');

    if ($defBrute !== '') {
        $masque  = str_repeat('•', $longueurMDJ);
        $extrait = preg_replace('/' . preg_quote($mot, '/') . '/iu', $masque, $defBrute);
        if ($defBase !== $mot) {
            $extrait = preg_replace('/' . preg_quote($defBase, '/') . '/iu', $masque, $extrait);
        }
        $extrait = preg_replace('/\s+/', ' ', trim($extrait));
        if (mb_strlen($extrait, 'UTF-8') > 95) {
            $extrait = mb_substr($extrait, 0, 92, 'UTF-8') . '…';
        }
        $candidats[] = "🔍 Extrait mystère : « {$extrait} »";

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

    $seed = abs(crc32($date . '_c' . $creneau . '_' . $defBase));
    $lettresUniques = array_values(array_unique($lettresMDJ));
    if (count($lettresUniques) > 1) {
        $poolLettres   = array_slice($lettresUniques, 1);
        $lettreSecrete = $poolLettres[$seed % count($poolLettres)];
        $candidats[]   = "🔤 Indice mystère : Ce mot contient la lettre « {$lettreSecrete} » quelque part… mais à quelle place ?";
    }

    $nbVoyelles = preg_match_all('/[AEIOUYÀÂÄÉÈÊËÎÏÔÖÙÛÜ]/u', $mot);
    $premiereEstVoyelle = preg_match('/^[AEIOUYÀÂÄÉÈÊËÎÏÔÖÙÛÜ]/u', $mot) === 1;
    $candidats[] = "🧩 Piste structure : Ce mot de {$longueurMDJ} lettres compte {$nbVoyelles} voyelle" . ($nbVoyelles > 1 ? 's' : '') . " et commence par une " . ($premiereEstVoyelle ? 'voyelle' : 'consonne') . ".";

    return $candidats[$seed % count($candidats)];
}

/**
 * Retourne le mot et la définition du créneau immédiatement précédent (si déjà passé depuis le lancement).
 */
function obtenir_mot_creneau_precedent(mysqli $conn): ?array {
    if (!jeu_est_lance()) {
        return null;
    }
    $c = creneau_actuel();
    if ($c > 0) {
        $prevDate = date('Y-m-d');
        $prevC    = $c - 1;
    } else {
        $prevDate = date('Y-m-d', strtotime('-1 day'));
        $prevC    = CRENEAUX_PAR_JOUR - 1;
    }
    if ($prevDate < GAME_LAUNCH_DATE) {
        return null;
    }
    $st = $conn->prepare('SELECT mot FROM mots_du_jour WHERE date_jour = ? AND creneau = ? LIMIT 1');
    $st->bind_param('si', $prevDate, $prevC);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    if (!$row || empty(trim((string)$row['mot']))) {
        return null;
    }
    $mot = mb_strtoupper(trim((string)$row['mot']), 'UTF-8');
    $def = '';
    $stDef = $conn->prepare('SELECT definition FROM mots WHERE UPPER(mot) = ? LIMIT 1');
    $stDef->bind_param('s', $mot);
    $stDef->execute();
    $dRow = $stDef->get_result()->fetch_assoc();
    if ($dRow && !empty(trim((string)$dRow['definition']))) {
        $def = trim((string)$dRow['definition']);
    }
    return [
        'mot'        => $mot,
        'definition' => $def,
        'libelle'    => creneau_libelle($prevC),
    ];
}

/**
 * Retourne les détails du créneau immédiatement suivant le créneau actif.
 */
function prochain_creneau(): array {
    $c = creneau_actuel();
    $today = date('Y-m-d');
    if ($c < CRENEAUX_PAR_JOUR - 1) {
        $nextDate  = $today;
        $nextC     = $c + 1;
        $labelJour = "Aujourd'hui";
    } else {
        $nextDate  = date('Y-m-d', strtotime('+1 day'));
        $nextC     = 0;
        $labelJour = "Demain";
    }
    return [
        'date'       => $nextDate,
        'creneau'    => $nextC,
        'label_jour' => $labelJour,
        'label_slot' => creneau_libelle($nextC),
        'libelle'    => "{$labelJour} · " . creneau_libelle($nextC),
    ];
}

?>
