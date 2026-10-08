<?php

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$root = __DIR__;
require_once $root . '/SifInternalIncidentClient.php';
require_once $root . '/SifPanelLaunchToken.php';

$environment = strtolower(trim((string) (
    getenv('SIF_ENV') ?: getenv('PRISMA_ENV') ?: 'local'
)));

$internalUrl = trim((string) (getenv('SIF_INTERNAL_INCIDENTS_URL') ?: ''));
$internalPath = trim((string) (getenv('SIF_INTERNAL_INCIDENT_SIGNED_PATH') ?: '/api/incidents/manage.php'));
$internalKeyId = trim((string) (getenv('SIF_INTERNAL_API_KEY_ID') ?: ''));
$internalSecret = trim((string) (getenv('SIF_INTERNAL_API_SECRET') ?: ''));

$panelUrl = trim((string) (getenv('SIF_PANEL_INCIDENTS_URL') ?: ''));
$panelPath = trim((string) (getenv('SIF_PANEL_INCIDENTS_PATH') ?: '/sif/incidencies/'));
$panelKeyId = trim((string) (
    getenv('SIF_PANEL_LAUNCH_KEY_ID') ?: getenv('SIF_INTERNAL_API_KEY_ID') ?: ''
));
$panelSecret = trim((string) (
    getenv('SIF_PANEL_LAUNCH_SECRET') ?: getenv('SIF_INTERNAL_API_SECRET') ?: ''
));

$checks = [
    'environment_not_production' => in_array($environment, ['test', 'preproduction'], true),
    'internal_url_configured' => $internalUrl !== '',
    'internal_signed_path_exact' => $internalPath === '/api/incidents/manage.php',
    'internal_key_id_configured' => $internalKeyId !== '',
    'internal_secret_strong' => strlen($internalSecret) >= 32,
    'panel_url_configured' => $panelUrl !== '',
    'panel_path_exact' => $panelPath === '/sif/incidencies/',
    'panel_key_id_configured' => $panelKeyId !== '',
    'panel_secret_strong' => strlen($panelSecret) >= 32,
    'internal_client_contract' => false,
    'panel_launch_contract' => false,
    'same_origin_surface_contract' => false,
];

$errors = [];

if (
    $checks['internal_url_configured']
    && $checks['internal_signed_path_exact']
    && $checks['internal_key_id_configured']
    && $checks['internal_secret_strong']
) {
    try {
        new SifInternalIncidentClient(
            $internalUrl,
            $internalPath,
            $internalKeyId,
            $internalSecret
        );
        $checks['internal_client_contract'] = true;
    } catch (Throwable $exception) {
        $errors['internal_client_contract'] = $exception->getMessage();
    }
}

if (
    $checks['panel_url_configured']
    && $checks['panel_path_exact']
    && $checks['panel_key_id_configured']
    && $checks['panel_secret_strong']
) {
    try {
        new SifPanelLaunchToken(
            $panelUrl,
            $panelPath,
            $panelKeyId,
            $panelSecret
        );
        $checks['panel_launch_contract'] = true;
    } catch (Throwable $exception) {
        $errors['panel_launch_contract'] = $exception->getMessage();
    }
}

$jsPath = $root . '/js/sif-verifactu.js';
$pagePath = $root . '/sif-verifactu.php';
$js = is_file($jsPath) ? file_get_contents($jsPath) : false;
$page = is_file($pagePath) ? file_get_contents($pagePath) : false;

if (is_string($js) && is_string($page)) {
    $checks['same_origin_surface_contract'] =
        str_contains($js, "const queryEndpoint = '/ajax/sif/sifIncidents.php';")
        && str_contains($js, "const launchEndpoint = '/ajax/sif/sifPanelLaunch.php';")
        && !str_contains($js, 'https://intranet.prisma.cat/ajax/sif/')
        && !str_contains($page, 'https://intranet.prisma.cat/js/')
        && !str_contains($page, 'https://intranet.prisma.cat/css/');
}

$failed = array_keys(array_filter(
    $checks,
    static fn (bool $ok): bool => !$ok
));

$result = [
    'ok' => $failed === [],
    'scope' => 'uc-008-intranet-bridge-preflight',
    'environment' => $environment,
    'read_only' => true,
    'production_authorized' => false,
    'checks' => $checks,
];

if ($failed !== []) {
    $result['failed'] = $failed;
}
if ($errors !== []) {
    $result['errors'] = $errors;
}

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($result['ok'] ? 0 : 1);
