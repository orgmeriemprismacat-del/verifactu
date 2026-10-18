<?php
declare(strict_types=1);

/**
 * UC-008: CLI-only, read-only PRE bridge inventory. No DB, HTTP, HMAC signing,
 * real credentials in output, menu DML, flag change or production activation.
 * Produces the bridge component only, NOT a validated menu or PRE E2E report.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
if ($environment !== 'preproduction') {
    echo json_encode([
        'ok' => false,
        'scope' => 'uc-008-intranet-bridge-contract',
        'environment' => $environment,
        'read_only' => true,
        'production_authorized' => false,
        'error_code' => 'UC008_PRE_BRIDGE_ENVIRONMENT_BLOCKED',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(2);
}

$root = dirname(__DIR__);
require_once $root . '/SifInternalIncidentClient.php';
require_once $root . '/SifPanelLaunchToken.php';
require_once $root . '/SifUc008BridgeEvidence.php';

$settings = [
    'environment' => $environment,
    'internal_url' => getenv('SIF_INTERNAL_INCIDENTS_URL') ?: '',
    'internal_path' => getenv('SIF_INTERNAL_INCIDENT_SIGNED_PATH') ?: '/api/incidents/manage.php',
    'internal_key_id' => getenv('SIF_INTERNAL_API_KEY_ID') ?: '',
    'internal_secret' => getenv('SIF_INTERNAL_API_SECRET') ?: '',
    'panel_url' => getenv('SIF_PANEL_INCIDENTS_URL') ?: '',
    'panel_path' => getenv('SIF_PANEL_INCIDENTS_PATH') ?: '/sif/incidencies/',
    'panel_key_id' => getenv('SIF_PANEL_LAUNCH_KEY_ID') ?: getenv('SIF_INTERNAL_API_KEY_ID') ?: '',
    'panel_secret' => getenv('SIF_PANEL_LAUNCH_SECRET') ?: getenv('SIF_INTERNAL_API_SECRET') ?: '',
];
$internalConstructor = static function (string $url, string $path, string $key, string $secret): void {
    new SifInternalIncidentClient($url, $path, $key, $secret);
};
$panelConstructor = static function (string $url, string $path, string $key, string $secret): void {
    new SifPanelLaunchToken($url, $path, $key, $secret);
};
$result = SifUc008BridgeEvidence::inspect(
    $settings,
    $root . '/js/sif-verifactu.js',
    $root . '/sif-verifactu.php',
    $internalConstructor,
    $panelConstructor
);
$result['checked_at'] = (new DateTimeImmutable('now'))->format(DATE_ATOM);
echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
), PHP_EOL;
exit($result['ok'] ? 0 : 1);
