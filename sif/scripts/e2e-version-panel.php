<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$baseDir = dirname(__DIR__);
$config = require $baseDir . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
$panel = (array) ($config['panel'] ?? []);
$governance = (array) ($config['version_governance'] ?? []);

$result = [
    'ok' => false,
    'scope' => 'uc-010-version-panel-e2e-read-only',
    'production_authorized' => false,
    'environment' => $environment,
    'checks' => [],
];

if (!in_array($environment, ['test', 'preproduction'], true)) {
    $result['checks']['environment_is_test_or_preproduction'] = false;
    $result['failed'] = ['environment_is_test_or_preproduction'];
    output($result, 1);
}
$result['checks']['environment_is_test_or_preproduction'] = true;

$panelUrl = trim((string) (getenv('SIF_E2E_VERSION_PANEL_URL') ?: ''));
$expectedHost = strtolower(trim((string) (getenv('SIF_E2E_VERSION_EXPECTED_HOST') ?: '')));
$productionHost = strtolower(trim((string) (getenv('SIF_PRODUCTION_HOST') ?: 'pay.prisma.cat')));
$panelHost = urlHost($panelUrl);
$actorId = trim((string) (getenv('SIF_E2E_VERSION_ACTOR_ID') ?: 'uc010-e2e-reader'));
$readRole = strtoupper(trim((string) (getenv('SIF_E2E_VERSION_READ_ROLE') ?: '')));

$readRoles = normalizeRoles((array) ($governance['read_roles'] ?? []));
$manageRoles = normalizeRoles((array) ($governance['manage_roles'] ?? []));
if ($readRole === '') {
    foreach ($readRoles as $candidate) {
        $readRole = $candidate;
        if (!in_array($candidate, $manageRoles, true)) {
            break;
        }
    }
}
$expectedCanManage = $readRole !== '' && in_array($readRole, $manageRoles, true);

$result['checks']['panel_url_configured'] = $panelUrl !== '';
$result['checks']['panel_url_https'] = isHttpsUrl($panelUrl);
$result['checks']['panel_expected_host_configured'] =
    $environment !== 'preproduction' || $expectedHost !== '';
$result['checks']['panel_host_matches_expected'] =
    $environment !== 'preproduction'
    || (
        $panelHost !== ''
        && $expectedHost !== ''
        && hash_equals($expectedHost, $panelHost)
    );
$result['checks']['panel_host_not_production'] =
    $environment !== 'preproduction'
    || (
        $panelHost !== ''
        && $productionHost !== ''
        && !hash_equals($productionHost, $panelHost)
    );
$result['checks']['read_role_available'] = $readRole !== '';
$result['checks']['launch_key_configured'] = trim((string) ($panel['launch_key_id'] ?? '')) !== '';
$result['checks']['launch_secret_configured'] = strlen((string) ($panel['launch_secret'] ?? '')) >= 32;
$result['checks']['version_launch_path_exact'] =
    (string) ($panel['version_launch_path'] ?? '') === '/sif/versions/';

$failed = failedChecks($result['checks']);
if ($failed !== []) {
    $result['failed'] = $failed;
    output($result, 1);
}

$timestamp = (string) time();
$requestId = (new UuidGenerator())->generate();
$roles = [$readRole];
$canonicalRoles = implode(',', $roles);
$path = (string) $panel['version_launch_path'];
$canonical = implode("\n", [
    'SIF_PANEL_LAUNCH',
    'POST',
    $path,
    $timestamp,
    strtolower($requestId),
    $actorId,
    $canonicalRoles,
]);

$form = http_build_query([
    'key_id' => (string) $panel['launch_key_id'],
    'timestamp' => $timestamp,
    'request_id' => $requestId,
    'actor_id' => $actorId,
    'roles' => $canonicalRoles,
    'signature' => hash_hmac('sha256', $canonical, (string) $panel['launch_secret']),
], '', '&', PHP_QUERY_RFC3986);

try {
    $launch = request($panelUrl, 'POST', [
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: text/html',
    ], $form);

    $result['checks']['launch_returns_303'] = $launch['status'] === 303;
    $cookie = firstCookie($launch['headers']);
    $result['checks']['session_cookie_received'] = $cookie !== '';

    if (!$result['checks']['launch_returns_303'] || !$result['checks']['session_cookie_received']) {
        $result['failed'] = failedChecks($result['checks']);
        output($result, 1);
    }

    $page = request($panelUrl, 'GET', [
        'Accept: text/html',
        'Cookie: ' . $cookie,
    ]);
    $result['checks']['authenticated_panel_returns_200'] = $page['status'] === 200;

    $csrf = extractAttribute($page['body'], 'data-csrf');
    $canManage = extractAttribute($page['body'], 'data-can-manage');
    $result['checks']['csrf_exposed_to_same_origin_ui'] = $csrf !== '';
    $result['checks']['manage_flag_matches_role'] =
        $canManage === ($expectedCanManage ? '1' : '0');

    $actionsUrl = rtrim($panelUrl, '/') . '/actions.php';

    $runtime = requestJson($actionsUrl, $cookie, $csrf, ['action' => 'runtime']);
    $result['checks']['runtime_returns_200'] = $runtime['status'] === 200;
    $result['checks']['runtime_ok'] = ($runtime['json']['ok'] ?? false) === true;
    $result['checks']['runtime_has_manifest_summary'] =
        is_array($runtime['json']['runtime']['manifest'] ?? null);

    $list = requestJson($actionsUrl, $cookie, $csrf, [
        'action' => 'list',
        'limit' => 1,
    ]);
    $result['checks']['list_returns_200'] = $list['status'] === 200;
    $result['checks']['list_ok'] = ($list['json']['ok'] ?? false) === true;

    $logout = requestJson($actionsUrl, $cookie, $csrf, ['action' => 'logout']);
    $result['checks']['logout_returns_200'] = $logout['status'] === 200;
    $result['checks']['logout_ok'] = ($logout['json']['ok'] ?? false) === true;

    $afterLogout = requestJson($actionsUrl, $cookie, $csrf, ['action' => 'runtime']);
    $result['checks']['session_invalid_after_logout'] =
        in_array($afterLogout['status'], [401, 403], true);
} catch (Throwable $exception) {
    $result['errors'] = ['http' => $exception->getMessage()];
}

$failed = failedChecks($result['checks']);
$result['ok'] = $failed === [] && !isset($result['errors']);
if ($failed !== []) {
    $result['failed'] = $failed;
}

output($result, $result['ok'] ? 0 : 1);

function requestJson(string $url, string $cookie, string $csrf, array $payload): array
{
    $response = request($url, 'POST', [
        'Content-Type: application/json',
        'Accept: application/json',
        'Cookie: ' . $cookie,
        'X-CSRF-Token: ' . $csrf,
    ], json_encode($payload, JSON_THROW_ON_ERROR));

    $json = json_decode($response['body'], true);
    $response['json'] = is_array($json) ? $json : [];
    return $response;
}

function request(string $url, string $method, array $headers, ?string $body = null): array
{
    $options = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'timeout' => 15,
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 0,
        ],
    ];
    if ($body !== null) {
        $options['http']['content'] = $body;
    }

    $context = stream_context_create($options);
    $responseBody = file_get_contents($url, false, $context);
    $responseHeaders = $http_response_header ?? [];

    if ($responseBody === false && $responseHeaders === []) {
        throw new RuntimeException('Could not reach version panel endpoint');
    }

    return [
        'status' => httpStatus($responseHeaders),
        'headers' => $responseHeaders,
        'body' => $responseBody === false ? '' : $responseBody,
    ];
}

function httpStatus(array $headers): int
{
    foreach ($headers as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/i', (string) $header, $matches) === 1) {
            return (int) $matches[1];
        }
    }
    return 0;
}

function firstCookie(array $headers): string
{
    foreach ($headers as $header) {
        if (stripos((string) $header, 'Set-Cookie:') === 0) {
            $value = trim(substr((string) $header, strlen('Set-Cookie:')));
            return trim(explode(';', $value, 2)[0] ?? '');
        }
    }
    return '';
}

function extractAttribute(string $html, string $attribute): string
{
    $pattern = '/\b' . preg_quote($attribute, '/') . '="([^"]*)"/i';
    if (preg_match($pattern, $html, $matches) !== 1) {
        return '';
    }

    return html_entity_decode((string) $matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function normalizeRoles(array $roles): array
{
    $normalized = [];
    foreach ($roles as $role) {
        $role = strtoupper(trim((string) $role));
        if ($role !== '') {
            $normalized[$role] = true;
        }
    }
    $result = array_keys($normalized);
    sort($result, SORT_STRING);
    return $result;
}

function isHttpsUrl(string $url): bool
{
    if ($url === '') {
        return false;
    }
    $parts = parse_url($url);
    return is_array($parts) && strtolower((string) ($parts['scheme'] ?? '')) === 'https';
}

function urlHost(string $url): string
{
    if ($url === '') {
        return '';
    }
    $parts = parse_url($url);
    return is_array($parts)
        ? strtolower(trim((string) ($parts['host'] ?? '')))
        : '';
}

function failedChecks(array $checks): array
{
    return array_keys(array_filter(
        $checks,
        static fn ($ok): bool => $ok !== true
    ));
}

function output(array $result, int $exitCode): never
{
    echo json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;
    exit($exitCode);
}
