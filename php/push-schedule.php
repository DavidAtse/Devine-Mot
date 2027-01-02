<?php
/**
 * push-schedule.php — Notifications Push automatiques par créneau et rappel -20 min.
 *
 * Exécuté toutes les 5 minutes via Cron (Alwaysdata) + en backup via push-send.php :
 * 1. Nouveau créneau (00h00, 06h00, 12h00, 18h00 Abidjan) : 1 push à tous les abonnés.
 * 2. Fin de créneau -20 min (05h40, 11h40, 17h40, 23h40) : 1 push à ceux qui n'ont pas trouvé.
 *
 * Idempotent grâce à `system_flags` : impossible d'envoyer deux fois le même rappel.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/webpush/WebPush.php';

date_default_timezone_set('Africa/Abidjan');

if (!defined('VAPID_SUBJECT'))     define('VAPID_SUBJECT',     'mailto:daatsey24@gmail.com');
if (!defined('VAPID_PUBLIC_KEY'))  define('VAPID_PUBLIC_KEY',  'BHpcuD9GQ0Q6PoQHujWBr3l-vKzQPr4YhBYY5HqJHK5Z6iFy23f-q8kmN22PKI3F8n3UYcHHpf2leBjP5GDe3-w');
if (!defined('VAPID_PRIVATE_KEY')) define('VAPID_PRIVATE_KEY', getenv('VAPID_PRIVATE_KEY') ?: __DIR__ . '/../keys/vapid_private.pem');

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}

// Ne rien envoyer si le jeu est en pause ou pas encore lancé
if (maintenance_est_active('site') || !jeu_est_lance()) {
    echo json_encode(['ok' => true, 'skipped' => true, 'reason' => 'jeu_en_pause']);
    exit;
}

$now          = new DateTime();
$today        = $now->format('Y-m-d');
$creneau      = creneau_actuel();
$secRestantes = creneau_secondes_restantes();
$is20MinWin   = ($secRestantes <= 1260 && $secRestantes > 0); // 21 dernières minutes du créneau
$forceType    = (PHP_SAPI !== 'cli') ? ($_GET['trigger'] ?? '') : ($argv[1] ?? '');

$conn = db_connect();

/**
 * Envoie un push à tous les abonnés qui n'ont pas encore trouvé le mot du créneau en cours,
 * verrouillé dans `system_flags` par `$flagKey` pour garantir 1 seul envoi par créneau.
 */
function _envoyer_push_creneau(mysqli $conn, string $flagKey, string $type, string $today, int $creneau): array {
    // Verrou atomique via INSERT IGNORE sur system_flags (empêche tout double envoi concurrent)
    $ins = $conn->prepare('INSERT IGNORE INTO system_flags (flag_key) VALUES (?)');
    $ins->bind_param('s', $flagKey);
    $ins->execute();
    if ($ins->affected_rows === 0) {
        return ['ok' => true, 'skipped' => true, 'type' => $type, 'reason' => 'deja_envoye'];
    }

    $stmt = $conn->prepare("
        SELECT ps.id, ps.endpoint, ps.p256dh, ps.auth
        FROM push_subscriptions ps
        LEFT JOIN scores s
               ON s.user_id = ps.user_id
              AND s.date_jour = ?
              AND s.creneau = ?
              AND s.trouve = 1
        WHERE s.id IS NULL
    ");
    $stmt->bind_param('si', $today, $creneau);
    $stmt->execute();
    $destinataires = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $sent = 0;
    $dead = [];

    if (!empty($destinataires)) {
        $wp = new WebPush(VAPID_SUBJECT, VAPID_PUBLIC_KEY, VAPID_PRIVATE_KEY);
        foreach ($destinataires as $sub) {
            $res = $wp->send([
                'endpoint' => $sub['endpoint'],
                'keys'     => ['p256dh' => $sub['p256dh'], 'auth' => $sub['auth']],
            ]);
            if (!empty($res['ok'])) {
                $sent++;
            } elseif (in_array((int)($res['http_code'] ?? 0), [404, 410], true)) {
                $dead[] = (int) $sub['id'];
            }
        }
    }

    if (!empty($dead)) {
        $ids = implode(',', array_unique($dead));
        $conn->query("DELETE FROM push_subscriptions WHERE id IN ($ids)");
    }

    // Journalisation optionnelle si la table push_log existe
    try {
        $hasLog = $conn->query("SHOW TABLES LIKE 'push_log'");
        if ($hasLog && $hasLog->num_rows > 0) {
            $cols = [];
            $rc = $conn->query("SHOW COLUMNS FROM push_log");
            while ($cRow = $rc->fetch_assoc()) $cols[] = $cRow['Field'];
            if (in_array('date_jour', $cols, true) && in_array('nb_envoyes', $cols, true)) {
                $stLog = $conn->prepare('INSERT INTO push_log (date_jour, nb_envoyes) VALUES (?, ?)');
                $stLog->bind_param('si', $today, $sent);
                $stLog->execute();
            }
        }
    } catch (Throwable $e) {
        // Silence
    }

    return [
        'ok'            => true,
        'type'          => $type,
        'creneau'       => $creneau,
        'destinataires' => count($destinataires),
        'envoyes'       => $sent,
        'dead_removed'  => count(array_unique($dead)),
    ];
}

// 1. Priorité : Rappel 20 minutes avant la fin du créneau (05h40, 11h40, 17h40, 23h40)
if ($is20MinWin || $forceType === '20min') {
    $flagKey = "rappel_20min_{$today}_c{$creneau}";
    $res = _envoyer_push_creneau($conn, $flagKey, 'rappel_20min', $today, $creneau);
    $conn->close();
    echo json_encode($res);
    exit;
}

// 2. Notification de nouveau créneau (00h00, 06h00, 12h00, 18h00)
$flagNew = "nouveau_creneau_{$today}_c{$creneau}";
$res = _envoyer_push_creneau($conn, $flagNew, 'nouveau_creneau', $today, $creneau);
$conn->close();
echo json_encode($res);
