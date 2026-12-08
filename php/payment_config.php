<?php
/**
 * payment_config.php — Configuration Jèko Africa (Côte d'Ivoire : Wave, Orange Money, MTN, Moov).
 *
 * Les clés API ne doivent JAMAIS être commitées dans Git.
 * En production (Alwaysdata), crée le fichier hors-webroot `/home/davedev/env_payment.php` :
 *
 * <?php
 * return [
 *     'JEKO_STORE_ID'       => 'TON_STORE_ID_JEKO',
 *     'JEKO_API_KEY'        => 'TA_CLE_API_JEKO',
 *     'JEKO_API_KEY_ID'     => 'TON_API_KEY_ID_JEKO',
 *     'JEKO_WEBHOOK_SECRET' => 'TON_SECRET_WEBHOOK_JEKO',
 *     'JEKO_TEST_MODE'      => false, // true pour tester sans débiter
 * ];
 *
 * Ou définis les variables d'environnement correspondantes.
 */

function charger_config_paiement(): array {
    $cfg = [
        'store_id'       => getenv('JEKO_STORE_ID') ?: '',
        'api_key'        => getenv('JEKO_API_KEY') ?: '',
        'api_key_id'     => getenv('JEKO_API_KEY_ID') ?: '',
        'webhook_secret' => getenv('JEKO_WEBHOOK_SECRET') ?: '',
        'payment_link'   => getenv('JEKO_PAYMENT_LINK') ?: getenv('PAYMENT_LINK') ?: 'https://pay.jeko.africa/pl/de22040e-0dc4-4558-870a-d08a4ffa8f79',
        'test_mode'      => null,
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
                if ($cfg['store_id'] === '' && !empty($loaded['JEKO_STORE_ID'])) {
                    $cfg['store_id'] = (string) $loaded['JEKO_STORE_ID'];
                }
                if ($cfg['api_key'] === '' && !empty($loaded['JEKO_API_KEY'])) {
                    $cfg['api_key'] = (string) $loaded['JEKO_API_KEY'];
                }
                if ($cfg['api_key_id'] === '' && !empty($loaded['JEKO_API_KEY_ID'])) {
                    $cfg['api_key_id'] = (string) $loaded['JEKO_API_KEY_ID'];
                }
                if ($cfg['webhook_secret'] === '' && !empty($loaded['JEKO_WEBHOOK_SECRET'])) {
                    $cfg['webhook_secret'] = (string) $loaded['JEKO_WEBHOOK_SECRET'];
                }
                if (!empty($loaded['JEKO_PAYMENT_LINK'])) {
                    $cfg['payment_link'] = (string) $loaded['JEKO_PAYMENT_LINK'];
                }
                if (array_key_exists('JEKO_TEST_MODE', $loaded)) {
                    $cfg['test_mode'] = (bool) $loaded['JEKO_TEST_MODE'];
                }
            }
            break;
        }
    }

    $cfg['configured'] = ($cfg['payment_link'] !== '');

    if ($cfg['test_mode'] === null) {
        $envTest = getenv('JEKO_TEST_MODE');
        if ($envTest !== false) {
            $cfg['test_mode'] = filter_var($envTest, FILTER_VALIDATE_BOOLEAN);
        } else {
            $cfg['test_mode'] = !$cfg['configured'];
        }
    }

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
 * Appel HTTP vers l'API Partner Jèko (https://api.jeko.africa).
 */
function jeko_api_request(string $method, string $path, array $cfg, ?array $payload = null): array {
    $url     = 'https://api.jeko.africa' . $path;
    $headers = [
        'X-API-KEY: ' . $cfg['api_key'],
        'X-API-KEY-ID: ' . $cfg['api_key_id'],
        'Content-Type: application/json',
        'Accept: application/json',
    ];
    $json = ($payload !== null) ? json_encode($payload) : null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => $headers,
        ];
        if ($json !== null) {
            $opts[CURLOPT_POSTFIELDS] = $json;
        }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($resp === false) {
            return ['ok' => false, 'http_code' => $code, 'error' => $err ?: 'Erreur cURL'];
        }
        $decoded = json_decode($resp, true);
        return [
            'ok'        => ($code >= 200 && $code < 300 && is_array($decoded)),
            'http_code' => $code,
            'data'      => $decoded,
            'raw'       => $resp,
        ];
    }

    $ctx = stream_context_create([
        'http' => [
            'method'        => strtoupper($method),
            'header'        => implode("\r\n", $headers) . "\r\n",
            'content'       => $json ?? '',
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
