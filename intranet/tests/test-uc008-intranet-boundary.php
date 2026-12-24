<?php
/**
 * UC-008: isolated constructor + static page contract tests (no network or database).
 * Execute from repository root: php intranet/tests/test-uc008-intranet-boundary.php
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/SifInternalIncidentClient.php';
require_once dirname(__DIR__) . '/SifPanelLaunchToken.php';
require_once dirname(__DIR__) . '/SifIncidentPanelRuntimeGate.php';

$root = dirname(__DIR__);
// Keep CLI diagnostics buffered while entrypoints set response headers.
ob_start();
$passes = 0;
$failures = [];
$original = [];
$keys = [
    'SIF_INTRANET_INCIDENT_PANEL_ENABLED', 'SIF_ENV', 'PRISMA_ENV', 'SIF_INTERNAL_API_ALLOW_HTTP',
    'SIF_INTERNAL_INCIDENTS_URL', 'SIF_PANEL_INCIDENTS_URL',
    'SIF_INTERNAL_API_KEY_ID', 'SIF_INTERNAL_API_SECRET',
    'SIF_PANEL_LAUNCH_KEY_ID', 'SIF_PANEL_LAUNCH_SECRET',
];
foreach ($keys as $key) {
    $original[$key] = getenv($key);
}

function checkUc008(string $name, callable $assertion): void
{
    global $passes, $failures;
    try {
        if ($assertion() !== true) {
            throw new RuntimeException('Assertion returned false');
        }
        ++$passes;
        echo "PASS: {$name}\n";
    } catch (Throwable $exception) {
        $failures[] = $name . ': ' . $exception->getMessage();
        fwrite(STDERR, "FAIL: {$name}: {$exception->getMessage()}\n");
    }
}

function rejectsUc008(callable $factory, string $message): bool
{
    try {
        $factory();
    } catch (Throwable $exception) {
        return str_contains($exception->getMessage(), $message);
    }
    return false;
}

try {
    // Execute the real three entrypoints while disabled: no session/network include.
    putenv('SIF_INTRANET_INCIDENT_PANEL_ENABLED=0');
    foreach (['sif-verifactu.php', 'ajax/sif/sifIncidents.php', 'ajax/sif/sifPanelLaunch.php'] as $entrypoint) {
        checkUc008('Disabled entrypoint returns 503: ' . $entrypoint, static function () use ($entrypoint, $root): bool {
            http_response_code(200);
            ob_start();
            include $root . '/' . $entrypoint;
            $response = json_decode((string) ob_get_clean(), true);
            return http_response_code() === 503
                && ($response['error_code'] ?? '') === 'UC008_PANEL_NOT_ENABLED';
        });
    }
    putenv('SIF_INTRANET_INCIDENT_PANEL_ENABLED=1');
    foreach (['production', 'preproduction', 'test', 'unconfigured', ''] as $environment) {
        putenv('SIF_ENV=' . $environment);
        checkUc008('Runtime gate rejects environment: ' . $environment, static fn () =>
            !SifIncidentPanelRuntimeGate::isEnabled($root));
    }
    putenv('SIF_ENV=dev');
    $fixtureRoot = sys_get_temp_dir() . '/uc008-gate-' . bin2hex(random_bytes(8));
    mkdir($fixtureRoot . '/inc', 0700, true);
    file_put_contents($fixtureRoot . '/inc/comprovarSessio.php', '<?php throw new RuntimeException("Bootstrap must not execute in policy tests");');
    try {
        checkUc008('Runtime gate permits explicit DEV configuration with bootstrap', static fn () =>
            SifIncidentPanelRuntimeGate::isEnabled($fixtureRoot));
        foreach (['', 'true', 'yes', ' 1', '1 ', '0'] as $flag) {
            putenv('SIF_INTRANET_INCIDENT_PANEL_ENABLED=' . $flag);
            checkUc008('Runtime gate rejects ambiguous or disabled flag: ' . $flag, static fn () =>
                !SifIncidentPanelRuntimeGate::isEnabled($fixtureRoot));
        }
    } finally {
        unlink($fixtureRoot . '/inc/comprovarSessio.php');
        rmdir($fixtureRoot . '/inc');
        rmdir($fixtureRoot);
    }
    putenv('SIF_INTRANET_INCIDENT_PANEL_ENABLED=1');
    checkUc008('Runtime gate rejects missing bootstrap', static fn () =>
        !SifIncidentPanelRuntimeGate::isEnabled($root . '/missing-uc008-fixture'));
    putenv('SIF_INTRANET_INCIDENT_PANEL_ENABLED=0');
    checkUc008('Runtime gate rejects disabled flag in DEV', static fn () =>
        !SifIncidentPanelRuntimeGate::isEnabled($root));
    putenv('SIF_ENV=preproduction');
    putenv('PRISMA_ENV');
    putenv('SIF_INTERNAL_API_ALLOW_HTTP=0');
    $secret = str_repeat('s', 32);
    $api = static fn (string $url, string $secretArg = 'ssssssssssssssssssssssssssssssss') =>
        new SifInternalIncidentClient($url, '/api/incidents/manage.php', 'uc008-test', $secretArg);
    $launch = static fn (string $url, string $secretArg = 'ssssssssssssssssssssssssssssssss') =>
        new SifPanelLaunchToken($url, '/sif/incidencies/', 'uc008-test', $secretArg);

    checkUc008('API PRE host accepted', static fn () =>
        $api('https://pay-pre.prisma.cat/api/incidents/manage.php') instanceof SifInternalIncidentClient);
    checkUc008('API blocks PROD host in PRE', static fn () =>
        rejectsUc008(static fn () => $api('https://pay.prisma.cat/api/incidents/manage.php'), 'configured environment'));
    checkUc008('API blocks TEST host in PRE', static fn () =>
        rejectsUc008(static fn () => $api('https://pay-test.prisma.cat/api/incidents/manage.php'), 'configured environment'));
    checkUc008('API blocks external host', static fn () =>
        rejectsUc008(static fn () => $api('https://evil.example/api/incidents/manage.php'), 'not allowed'));
    checkUc008('API blocks wrong signed path', static fn () =>
        rejectsUc008(static fn () => $api('https://pay-pre.prisma.cat/api/incidents/open.php'), 'signed path'));
    checkUc008('API blocks query', static fn () =>
        rejectsUc008(static fn () => $api('https://pay-pre.prisma.cat/api/incidents/manage.php?q=x'), 'unsupported components'));
    checkUc008('API blocks insecure remote HTTP', static fn () =>
        rejectsUc008(static fn () => $api('http://pay-pre.prisma.cat/api/incidents/manage.php'), 'HTTPS'));
    checkUc008('API blocks weak secret', static fn () =>
        rejectsUc008(static fn () => $api('https://pay-pre.prisma.cat/api/incidents/manage.php', 'short'), 'too weak'));
    checkUc008('API blocks custom HTTPS port', static fn () =>
        rejectsUc008(static fn () => $api('https://pay-pre.prisma.cat:8443/api/incidents/manage.php'), 'unsupported components'));

    checkUc008('Launch PRE host accepted', static fn () =>
        $launch('https://pay-pre.prisma.cat/sif/incidencies/') instanceof SifPanelLaunchToken);
    checkUc008('Launch blocks PROD host in PRE', static fn () =>
        rejectsUc008(static fn () => $launch('https://pay.prisma.cat/sif/incidencies/'), 'configured environment'));
    checkUc008('Launch blocks query and external redirects', static fn () =>
        rejectsUc008(static fn () => $launch('https://pay-pre.prisma.cat/sif/incidencies/?next=https://evil.example'), 'query'));
    checkUc008('Launch blocks wrong signed path', static fn () =>
        rejectsUc008(static fn () => $launch('https://pay-pre.prisma.cat/sif/versions/'), 'signed'));
    checkUc008('Launch blocks weak secret', static fn () =>
        rejectsUc008(static fn () => $launch('https://pay-pre.prisma.cat/sif/incidencies/', 'weak'), 'too weak'));

    $created = $launch('https://pay-pre.prisma.cat/sif/incidencies/')->create('u-1', ['SIF_VIEW', 'SIF_ADMIN', 'SIF_VIEW']);
    checkUc008('Launch returns exact PRE URL and role normalization', static fn () =>
        ($created['url'] ?? '') === 'https://pay-pre.prisma.cat/sif/incidencies/'
        && ($created['fields']['roles'] ?? '') === 'SIF_ADMIN,SIF_VIEW'
        && strlen((string) ($created['fields']['signature'] ?? '')) === 64);

    putenv('SIF_ENV=production');
    checkUc008('API blocks PRE host in PROD', static fn () =>
        rejectsUc008(static fn () => $api('https://pay-pre.prisma.cat/api/incidents/manage.php'), 'configured environment'));
    checkUc008('Launch blocks PRE host in PROD', static fn () =>
        rejectsUc008(static fn () => $launch('https://pay-pre.prisma.cat/sif/incidencies/'), 'configured environment'));

    putenv('SIF_ENV=unconfigured');
    checkUc008('API unknown environment fails closed', static fn () =>
        rejectsUc008(static fn () => $api('https://pay-pre.prisma.cat/api/incidents/manage.php'), 'environment is not configured'));
    checkUc008('Launch unknown environment fails closed', static fn () =>
        rejectsUc008(static fn () => $launch('https://pay-pre.prisma.cat/sif/incidencies/'), 'environment is not configured'));

    $page = file_get_contents($root . '/sif-verifactu.php');
    $js = file_get_contents($root . '/public/js/sif-verifactu.js');
    checkUc008('Page and JS exist', static fn () => is_string($page) && is_string($js));
    checkUc008('Page uses same-origin CSS/JS and AEAT link', static fn () =>
        str_contains($page, 'href="/css/sif-verifactu.css')
        && str_contains($page, 'src="/js/sif-verifactu.js')
        && str_contains($page, 'href="/sif-registres-aeat.php')
        && !str_contains($page, 'https://intranet.prisma.cat/'));
    checkUc008('AJAX uses same-origin POST endpoints', static fn () =>
        str_contains($js, "'/ajax/sif/sifIncidents.php'")
        && str_contains($js, "'/ajax/sif/sifPanelLaunch.php'")
        && str_contains($js, "credentials: 'same-origin'")
        && !str_contains($js, 'https://intranet.prisma.cat/'));

    $clientSource = file_get_contents($root . '/SifInternalIncidentClient.php');
    checkUc008('Signed HTTP transport disables cURL and stream redirects', static fn () =>
        is_string($clientSource)
        && str_contains($clientSource, 'CURLOPT_FOLLOWLOCATION => false')
        && str_contains($clientSource, "'follow_location' => 0")
        && str_contains($clientSource, "'max_redirects' => 0"));

    $incidentsAjax = file_get_contents($root . '/app/ajax/sif/sifIncidents.php');
    $launchAjax = file_get_contents($root . '/app/ajax/sif/sifPanelLaunch.php');
    $css = file_get_contents($root . '/public/css/sif-verifactu.css');
    checkUc008('New AJAX and CSS dependencies exist', static fn () =>
        is_string($incidentsAjax) && is_string($launchAjax) && is_string($css) && trim($css) !== '');
    checkUc008('AJAX incident route is read-only, POST-only, CSRF-protected', static fn () =>
        str_contains($incidentsAjax, "'REQUEST_METHOD'")
        && str_contains($incidentsAjax, "!== 'POST'")
        && str_contains($incidentsAjax, "['summary', 'list', 'view']")
        && str_contains($incidentsAjax, 'hash_equals($stored, $csrf)')
        && str_contains($incidentsAjax, "SifInternalIncidentClient.php"));
    checkUc008('Launch AJAX is POST-only, CSRF-protected and uses token class', static fn () =>
        str_contains($launchAjax, "!== 'POST'")
        && str_contains($launchAjax, 'hash_equals($stored, $csrf)')
        && str_contains($launchAjax, 'SifPanelLaunchToken.php')
        && str_contains($launchAjax, '->create($actorId, $roles)'));

    putenv('SIF_ENV=preproduction');
    putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');
    checkUc008('Local HTTP enabled explicitly but signed path retained', static fn () =>
        $api('http://localhost/api/incidents/manage.php') instanceof SifInternalIncidentClient
        && rejectsUc008(static fn () => $api('http://localhost/api/wrong.php'), 'signed path'));
} finally {
    foreach ($original as $key => $value) {
        $value === false ? putenv($key) : putenv($key . '=' . $value);
    }
}

ob_end_flush();
echo "UC-008 isolated boundary: {$passes} PASS / " . count($failures) . " FAIL\n";
exit($failures === [] ? 0 : 1);
