<?php
/**
 * payment_config.php — Configuration CinetPay (Côte d'Ivoire : Wave, Orange Money, Moov, MTN).
 *
 * Les clés API ne doivent JAMAIS être commitées dans Git.
 * En production (Alwaysdata), crée le fichier hors-webroot `/home/davedev/env_payment.php` :
 *
 * <?php
 * return [
 *     'CINETPAY_API_KEY'    => 'TA_CLE_API_CINETPAY',
 *     'CINETPAY_SITE_ID'    => 'TON_SITE_ID_CINETPAY',
 *     'CINETPAY_SECRET_KEY' => 'TON_SECRET_HMAC_CINETPAY',
 *     'CINETPAY_TEST_MODE'  => false, // true pour tester sans débiter
 * ];
 *
 * Ou définis les variables d'environnement CINETPAY_API_KEY, CINETPAY_SITE_ID, CINETPAY_SECRET_KEY.
 */

function charger_config_paiement(): array {
    $cfg = [
        'api_key'    => getenv('CINETPAY_API_KEY') ?: '',
        'site_id'    => getenv('CINETPAY_SITE_ID') ?: '',
        'secret_key' => getenv('CINETPAY_SECRET_KEY') ?: '',
        'test_mode'  => null,
    ];

    $homeDir = getenv('HOME') ?: (is_dir('/home/davedev') ? '/home/davedev' : '');
    $candidates = [];
    if ($homeDir) {
        $candidates[] = rtrim($homeDir, '/\\') . '/env_payment.php';
    }
    $candidates[] = __DIR__ . '/../env_payment.local.php';

    foreach ($candidates as $file) {
        if ($file && file_exists($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                if ($cfg['api_key'] === '' && !empty($loaded['CINETPAY_API_KEY'])) {
                    $cfg['api_key'] = (string) $loaded['CINETPAY_API_KEY'];
                }
                if ($cfg['site_id'] === '' && !empty($loaded['CINETPAY_SITE_ID'])) {
                    $cfg['site_id'] = (string) $loaded['CINETPAY_SITE_ID'];
                }
                if ($cfg['secret_key'] === '' && !empty($loaded['CINETPAY_SECRET_KEY'])) {
                    $cfg['secret_key'] = (string) $loaded['CINETPAY_SECRET_KEY'];
                }
                if (array_key_exists('CINETPAY_TEST_MODE', $loaded)) {
                    $cfg['test_mode'] = (bool) $loaded['CINETPAY_TEST_MODE'];
                }
            }
            break;
        }
    }

    // Si les clés API ne sont pas encore configurées, activer automatiquement le mode test/sandbox
    if ($cfg['test_mode'] === null) {
        $envTest = getenv('CINETPAY_TEST_MODE');
        if ($envTest !== false) {
            $cfg['test_mode'] = filter_var($envTest, FILTER_VALIDATE_BOOLEAN);
        } else {
            $cfg['test_mode'] = ($cfg['api_key'] === '' || $cfg['site_id'] === '');
        }
    }

    $cfg['configured'] = ($cfg['api_key'] !== '' && $cfg['site_id'] !== '');
    return $cfg;
}

/**
 * Construit l'URL de base publique du site (gère /imots/ sur Alwaysdata et local).
 */
function url_base_site(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'davedev.alwaysdata.net';
    $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    if (str_ends_with($dir, '/php')) {
        $dir = substr($dir, 0, -4);
    }
    return $scheme . '://' . $host . $dir;
}

/**
 * Appel HTTP POST JSON vers l'API CinetPay v2.
 */
function cinetpay_post_json(string $url, array $payload): array {
    $json = json_encode($payload);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);
        $resp = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($resp === false) {
            return ['ok' => false, 'http_code' => $code, 'error' => $err ?: 'Erreur cURL'];
        }
        $decoded = json_decode($resp, true);
        return ['ok' => is_array($decoded), 'http_code' => $code, 'data' => $decoded, 'raw' => $resp];
    }

    $ctx = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'content'       => $json,
            'timeout'       => 20,
            'ignore_errors' => true,
        ],
    ]);
    $resp = @file_get_contents($url, false, $ctx);
    if ($resp === false) {
        return ['ok' => false, 'http_code' => 0, 'error' => 'Requête HTTP impossible'];
    }
    $decoded = json_decode($resp, true);
    return ['ok' => is_array($decoded), 'http_code' => 200, 'data' => $decoded, 'raw' => $resp];
}
