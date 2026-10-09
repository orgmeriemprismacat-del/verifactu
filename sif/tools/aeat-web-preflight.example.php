<?php

declare(strict_types=1);

/**
 * Temporary browser-only AEAT preflight helper for hosting without SSH/CLI.
 *
 * Usage:
 * 1. Copy this file manually to /htdocs/public/aeat-check.php on DEV/TEST/PRE only.
 * 2. Replace CHANGE_ME_WITH_A_RANDOM_TOKEN before uploading.
 * 3. Open it over HTTPS, submit the token, save the JSON result.
 * 4. Delete /htdocs/public/aeat-check.php immediately after the check.
 *
 * It does not connect to AEAT, does not query MySQL and does not print secrets or private paths.
 */

$expectedToken = 'CHANGE_ME_WITH_A_RANDOM_TOKEN';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$https = (string) ($_SERVER['HTTPS'] ?? '');
if ($https === '' || strtolower($https) === 'off') {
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

$providedToken = (string) ($_POST['token'] ?? '');
if ($expectedToken === 'CHANGE_ME_WITH_A_RANDOM_TOKEN'
    || $providedToken === ''
    || !hash_equals($expectedToken, $providedToken)) {
    http_response_code(403);
    exit('Forbidden.');
}

$htdocs = realpath(__DIR__ . '/..');
$sifRoot = $htdocs !== false ? realpath($htdocs . '/sif') : false;

if ($htdocs === false || $sifRoot === false) {
    http_response_code(500);
    exit('SIF runtime path not found.');
}

require $sifRoot . '/src/autoload.php';

$config = require $sifRoot . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? '')));

if (!in_array($environment, ['development', 'test', 'preproduction'], true)) {
    http_response_code(403);
    exit('This diagnostic is disabled outside non-production environments.');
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
    'ok' => ($preflight['ready'] ?? false) === true,
    'runtime_secrets_loaded' => getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
    'sif_environment' => $environment,
    'aeat_mode' => (string) ($aeat['mode'] ?? 'disabled'),
    'certificate' => $certificate,
    'checks' => $preflight['checks'] ?? [],
    'network_request_sent' => false,
    'database_query_sent' => false,
];

header('Content-Type: application/json; charset=utf-8');
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
