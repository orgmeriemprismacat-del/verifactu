<?php

declare(strict_types=1);

/**
 * Temporary browser-only AEAT preflight helper for hosting without SSH/CLI.
 *
 * Usage:
 * 1. Copy this file manually to /htdocs/public/aeat-check.php on PAY-DEV only.
 * 2. Create /htdocs/private/config/aeat-check.token with an unpredictable token (>=32 chars).
 * 3. Open it over HTTPS, submit the token, save the JSON result.
 * 4. Remove BOTH aeat-check.php and the private token immediately after the check.
 *
 * It does not connect to AEAT, does not query MySQL and does not print secrets or private paths.
 */

$sifRoot = realpath(dirname(__DIR__));
$tokenFile = $sifRoot !== false ? $sifRoot . '/private/config/aeat-check.token' : '';
$expectedToken = $tokenFile !== '' && is_file($tokenFile) && is_readable($tokenFile)
    ? trim((string) file_get_contents($tokenFile)) : '';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
if (!$https) {
    http_response_code(403);
    exit('HTTPS required.');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>AEAT preflight</title>';
    echo '<form method="post" autocomplete="off">';
    echo '<label>One-time token <input type="password" name="token" required></label> ';
    echo '<button type="submit">Run check</button>';
    echo '</form>';
    exit;
}

$providedToken = $_POST['token'] ?? null;
if (strlen($expectedToken) < 32 || !is_string($providedToken)
    || strlen($providedToken) > 256 || !hash_equals($expectedToken, $providedToken)) {
    http_response_code(403);
    exit('Forbidden.');
}
if ($sifRoot === false
    || !is_file($sifRoot . '/src/autoload.php')
    || !is_file($sifRoot . '/config/sif.php')) {
    http_response_code(500);
    exit('SIF runtime path not found.');
}

require $sifRoot . '/src/autoload.php';

$config = require $sifRoot . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? '')));

if ($environment !== 'development') {
    http_response_code(403);
    exit('This diagnostic is disabled outside development.');
}

$aeat = (array) ($config['aeat'] ?? []);
$preflight = (new \Prisma\Sif\Service\AeatPreflight())->check($aeat);

$certificate = [
    'inspected' => false,
    'valid_to_utc' => null,
    'expires_in_days' => null,
];

try {
    $metadata = (new \Prisma\Sif\Aeat\ClientCertificate(
        (string) ($aeat['certificate_path'] ?? ''),
        (string) ($aeat['certificate_password'] ?? '')
    ))->inspect();

    $certificate = [
        'inspected' => true,
        'valid_to_utc' => $metadata['valid_to_utc'] ?? null,
        'expires_in_days' => $metadata['expires_in_days'] ?? null,
    ];
} catch (\Throwable) {
    // Deliberately omit exception text and private paths.
}

$result = [
    'ok' => ($preflight['technical_ready'] ?? false) === true && getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
    'technical_ready' => ($preflight['technical_ready'] ?? false) === true
        && getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
    'aeat_send_enabled' => $preflight['aeat_send_enabled'],
    'ready_to_send' => false, // No database, queue or fiscal chain checks here.
    'readiness_scope' => 'CONFIGURATION_ONLY',
    'runtime_secrets_loaded' => getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
    'sif_environment' => $environment,
    'aeat_mode' => (string) ($aeat['mode'] ?? 'disabled'),
    'certificate' => $certificate,
    'checks' => $preflight['checks'] ?? [],
    'network_request_sent' => false,
    'database_query_sent' => false,
];

header('Content-Type: application/json; charset=utf-8');
http_response_code($result['ok'] ? 200 : 422);
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
