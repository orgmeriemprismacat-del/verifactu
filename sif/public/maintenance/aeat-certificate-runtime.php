<?php

declare(strict_types=1);

/**
 * Temporary, read-only AEAT certificate/runtime preflight for FTP-only hosting.
 * No AEAT network call, fiscal mutation, certificate content or secret disclosure.
 * Deploy only to DEV, with an unpredictable one-use token; remove after validation.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');

function reply(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

$secure = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
if (!$secure || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    reply(404, ['ok' => false, 'error' => 'NOT_FOUND']);
    return;
}

$root = dirname(__DIR__, 2);
$tokenFile = $root . '/config/runtime-verification.token';
$expected = is_file($tokenFile) && is_readable($tokenFile)
    ? trim((string) file_get_contents($tokenFile)) : '';
$provided = $_POST['token'] ?? '';
if (strlen($expected) < 32 || !is_string($provided)
    || strlen($provided) > 256 || !hash_equals($expected, $provided)) {
    reply(403, ['ok' => false, 'error' => 'NOT_AUTHORIZED']);
    return;
}

try {
    require_once $root . '/src/autoload.php';
    require $root . '/config/load-runtime-secrets.php';
    $config = require $root . '/config/sif.php';
    $aeat = $config['aeat'] ?? [];
    $aeat['evidence_directory'] = getenv('SIF_AEAT_EVIDENCE_DIR') ?: '';
    $checks = (new \Prisma\Sif\Service\AeatPreflight())->check($aeat);
    $names = [
        'aeat_mode_valid', 'aeat_mode_test', 'curl_extension',
        'dom_extension', 'openssl_extension', 'endpoint_https',
        'certificate_readable', 'certificate_password_present',
        'certificate_usable', 'issuer_nif_present', 'system_id_present',
        'system_version_present', 'installation_id_present',
        'endpoint_allowed_for_mode', 'evidence_directory_private',
        'bundled_schemas_integrity'
    ];
    $summary = [];
    foreach ($names as $name) {
        $summary[$name] = ($checks['checks'][$name] ?? false) === true;
    }
    $isDev = ($config['env'] ?? '') === 'development';
    $passed = $isDev && ($checks['ready'] ?? false) === true
        && $summary['aeat_mode_test'] === true;
    if ($passed) {
        @unlink($tokenFile);
    }
    reply($passed ? 200 : 422, [
        'ok' => $passed, 'environment_is_development' => $isDev,
        'checks' => $summary, 'token_removed' => !is_file($tokenFile),
        'network_send_performed' => false
    ]);
} catch (Throwable) {
    reply(500, ['ok' => false, 'error' => 'RUNTIME_CHECK_FAILED']);
}
