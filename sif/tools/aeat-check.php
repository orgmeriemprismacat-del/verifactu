<?php

declare(strict_types=1);

/**
 * Diagnòstic temporal AEAT per PAY-DEV sense accés SSH.
 *
 * Font versionada (NO és un endpoint desplegat automàticament):
 *   sif/tools/aeat-check.php
 * Desplegar manualment a:
 *   <htdocs>/public/aeat-check.php
 * El token temporal de verificació es llegeix de:
 *   <htdocs>/private/config/aeat-check.token
 *
 * No envia res a AEAT, no consulta MySQL ni imprimeix secrets.
 * Després de provar: eliminar el PHP públic i el token privat.
 */
ini_set('display_errors', '0');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

function aeatCheckRespond(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
if (!$https) {
    aeatCheckRespond(403, ['ok' => false, 'error' => 'HTTPS_REQUIRED']);
    return;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
if ($method === 'GET') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>AEAT preflight DEV</title>';
    echo '<body><h1>Preflight AEAT — PAY-DEV</h1><p>No s\'envia cap registre a l\'AEAT.</p>';
    echo '<form method="post" autocomplete="off"><label>Token temporal ';
    echo '<input type="password" name="token" minlength="32" required autocomplete="off"></label> ';
    echo '<button type="submit">Comprovar</button></form></body></html>';
    return;
}
if ($method !== 'POST') {
    aeatCheckRespond(405, ['ok' => false, 'error' => 'METHOD_NOT_ALLOWED']);
    return;
}

// DocumentRoot real: <htdocs>/public; src/, config/ i private/ són germans de public/.
$sifRoot = realpath(dirname(__DIR__));
if ($sifRoot === false || !is_file($sifRoot . '/src/autoload.php')
    || !is_file($sifRoot . '/config/sif.php')) {
    aeatCheckRespond(500, ['ok' => false, 'error' => 'SIF_RUNTIME_NOT_FOUND']);
    return;
}

$tokenPath = $sifRoot . '/private/config/aeat-check.token';
$expectedToken = is_file($tokenPath) && is_readable($tokenPath)
    ? trim((string) file_get_contents($tokenPath)) : '';
$providedToken = $_POST['token'] ?? null;
if (strlen($expectedToken) < 32 || !is_string($providedToken)
    || strlen($providedToken) > 256 || !hash_equals($expectedToken, $providedToken)) {
    aeatCheckRespond(403, ['ok' => false, 'error' => 'NOT_AUTHORIZED']);
    return;
}

try {
    require_once $sifRoot . '/src/autoload.php';
    $config = require $sifRoot . '/config/sif.php';
    $environment = strtolower(trim((string) ($config['env'] ?? '')));
    $aeat = (array) ($config['aeat'] ?? []);
    $mode = strtolower(trim((string) ($aeat['mode'] ?? 'disabled')));
    if ($environment !== 'development' || $mode !== 'test') {
        aeatCheckRespond(403, ['ok' => false, 'error' => 'DEV_AEAT_TEST_ONLY']);
        return;
    }

    $preflight = (new \Prisma\Sif\Service\AeatPreflight())->check($aeat);
    $certificate = ['inspected' => false, 'valid_to_utc' => null, 'expires_in_days' => null];
    try {
        $meta = (new \Prisma\Sif\Aeat\ClientCertificate(
            (string) ($aeat['certificate_path'] ?? ''),
            (string) ($aeat['certificate_password'] ?? '')
        ))->inspect();
        $certificate = [
            'inspected' => true,
            'valid_to_utc' => $meta['valid_to_utc'] ?? null,
            'expires_in_days' => $meta['expires_in_days'] ?? null,
        ];
    } catch (\Throwable) {
        // No exposem rutes, contrasenyes ni missatges criptogràfics al navegador.
    }

    $result = [
        'ok' => ($preflight['technical_ready'] ?? false) === true
            && getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
        'technical_ready' => ($preflight['technical_ready'] ?? false) === true
        && getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
    'aeat_send_enabled' => $preflight['aeat_send_enabled'],
    'ready_to_send' => false, // No database, queue or fiscal chain checks here.
    'readiness_scope' => 'CONFIGURATION_ONLY',
    'runtime_secrets_loaded' => getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
        'sif_environment' => $environment,
        'aeat_mode' => $mode,
        'certificate' => $certificate,
        'checks' => (array) ($preflight['checks'] ?? []),
        'network_request_sent' => false,
        'database_query_sent' => false,
    ];
    aeatCheckRespond($result['ok'] ? 200 : 422, $result);
} catch (\Throwable) {
    aeatCheckRespond(500, ['ok' => false, 'error' => 'RUNTIME_CHECK_FAILED']);
}
