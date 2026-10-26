<?php
declare(strict_types=1);

require dirname(__DIR__) . '/SifUc008BridgeEvidence.php';
require dirname(__DIR__) . '/SifInternalIncidentClient.php';
require dirname(__DIR__) . '/SifPanelLaunchToken.php';

// Synthetic credentials, no transport; constructors only check their contracts.
putenv('SIF_ENV=preproduction');
$settings = [
    'environment' => 'preproduction',
    'internal_url' => 'https://pay-pre.prisma.cat/api/incidents/manage.php',
    'internal_path' => '/api/incidents/manage.php',
    'internal_key_id' => 'synthetic-api-id',
    'internal_secret' => str_repeat('i', 32),
    'panel_url' => 'https://pay-pre.prisma.cat/sif/incidencies/',
    'panel_path' => '/sif/incidencies/',
    'panel_key_id' => 'synthetic-panel-id',
    'panel_secret' => str_repeat('p', 32),
];
$js = dirname(__DIR__) . '/js/sif-verifactu.js';
$page = dirname(__DIR__) . '/sif-verifactu.php';
$internal = static function (string $url, string $path, string $key, string $secret): void {
    new SifInternalIncidentClient($url, $path, $key, $secret);
};
$panel = static function (string $url, string $path, string $key, string $secret): void {
    new SifPanelLaunchToken($url, $path, $key, $secret);
};

$cases = [
    ['positive synthetic config + canonical surface', null, null],
    ['block production environment', ['environment' => 'production'], 'environment_not_production'],
    ['block development environment', ['environment' => 'development'], 'environment_not_production'],
    ['block test environment', ['environment' => 'test'], 'environment_not_production'],
    ['reject missing internal URL', ['internal_url' => ''], 'internal_url_configured'],
    ['reject production internal host', ['internal_url' => 'https://pay.prisma.cat/api/incidents/manage.php'], 'internal_client_contract'],
    ['reject test internal host', ['internal_url' => 'https://pay-test.prisma.cat/api/incidents/manage.php'], 'internal_client_contract'],
    ['reject HTTP', ['internal_url' => 'http://pay-pre.prisma.cat/api/incidents/manage.php'], 'internal_client_contract'],
    ['reject internal URL query', ['internal_url' => 'https://pay-pre.prisma.cat/api/incidents/manage.php?x=1'], 'internal_client_contract'],
    ['reject embedded credentials', ['internal_url' => 'https://user:pass@pay-pre.prisma.cat/api/incidents/manage.php'], 'internal_client_contract'],
    ['reject unexpected internal port', ['internal_url' => 'https://pay-pre.prisma.cat:8443/api/incidents/manage.php'], 'internal_client_contract'],
    ['reject invalid signed path', ['internal_path' => '/api/wrong.php'], 'internal_signed_path_exact'],
    ['reject missing API key id', ['internal_key_id' => ''], 'internal_key_id_configured'],
    ['reject weak internal secret', ['internal_secret' => 'too-short'], 'internal_credential_strength'],
    ['reject wrong panel host', ['panel_url' => 'https://pay.prisma.cat/sif/incidencies/'], 'panel_launch_contract'],
    ['reject wrong panel path', ['panel_path' => '/sif/versions/'], 'panel_path_exact'],
    ['reject panel URL fragment', ['panel_url' => 'https://pay-pre.prisma.cat/sif/incidencies/#x'], 'panel_launch_contract'],
    ['reject missing panel key id', ['panel_key_id' => ''], 'panel_key_id_configured'],
    ['reject weak panel secret', ['panel_secret' => 'short'], 'panel_credential_strength'],
];
$passed = 0;
$failed = 0;
foreach ($cases as [$name, $change, $expectedFailed]) {
    $s = array_replace($settings, $change ?? []);
    $result = SifUc008BridgeEvidence::inspect($s, $js, $page, $internal, $panel);
    $ok = $expectedFailed === null
        ? ($result['ok'] === true && $result['failed'] === [])
        : ($result['ok'] === false && $result['checks'][$expectedFailed] === false);
    if (str_contains(json_encode($result) ?: '', str_repeat('p', 32))) {
        $ok = false;
    }
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $ok ? ++$passed : ++$failed;
}

$extra = [
    ['missing page', $js, '/nonexistent/uc008-page.php', $internal, $panel, 'same_origin_surface_contract'],
    ['missing JS', '/nonexistent/uc008-script.js', $page, $internal, $panel, 'same_origin_surface_contract'],
    ['internal constructor throws', $js, $page,
        static function (): void { throw new RuntimeException('synthetic secret'); },
        $panel, 'internal_client_contract'],
    ['panel constructor throws', $js, $page, $internal,
        static function (): void { throw new RuntimeException('synthetic secret'); },
        'panel_launch_contract'],
];
foreach ($extra as [$name, $j, $p, $i, $l, $check]) {
    $result = SifUc008BridgeEvidence::inspect($settings, $j, $p, $i, $l);
    $ok = $result['ok'] === false && $result['checks'][$check] === false
        && !str_contains(json_encode($result) ?: '', 'synthetic secret');
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $ok ? ++$passed : ++$failed;
}

echo "{$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed === 23 ? 0 : 1);
