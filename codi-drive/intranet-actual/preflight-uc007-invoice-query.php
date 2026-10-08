<?php

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$root = __DIR__;
$environmentRaw = getenv('SIF_ENV');
if ($environmentRaw === false || trim((string) $environmentRaw) === '') {
    $environmentRaw = getenv('PRISMA_ENV');
}
$environmentDeclared = $environmentRaw !== false
    && trim((string) $environmentRaw) !== '';
$environment = strtoupper(trim((string) (
    $environmentDeclared ? $environmentRaw : 'local'
)));
$qualifiedEnvironment = in_array(
    $environment,
    ['PROD', 'PRODUCTION', 'PREPROD', 'PREPRODUCTION'],
    true
);

$queryFlagRaw = getenv('SIF_UC007_QUERY_ENABLED');
$documentFlagRaw = getenv('SIF_UC080_DOCUMENT_ENABLED');
$queryEnabled = envBool($queryFlagRaw);
$documentEnabled = envBool($documentFlagRaw);

$invoiceApiUrl = trim((string) (getenv('SIF_INTERNAL_API_URL') ?: ''));
$documentApiUrl = trim((string) (getenv('SIF_INTERNAL_DOCUMENT_API_URL') ?: ''));
$expectedPayHost = expectedPayHost($environment);
$expectedIntranetHost = expectedIntranetHost($environment);
$keyId = trim((string) (getenv('SIF_INTERNAL_API_KEY_ID') ?: ''));
$secret = (string) (getenv('SIF_INTERNAL_API_SECRET') ?: '');
$querySignedPath = trim((string) (
    getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '/api/factures/query.php'
));
$documentSignedPath = trim((string) (
    getenv('SIF_INTERNAL_DOCUMENT_SIGNED_PATH') ?: '/api/documents/download.php'
));
$allowedOrigins = array_values(array_filter(array_map(
    static fn (string $value): string => rtrim(trim($value), '/'),
    preg_split('/[;,]/', (string) (getenv('INTRANET_ALLOWED_ORIGINS') ?: '')) ?: []
)));

$invoicePage = readTextFile($root . '/alumnes-factura.php');
$studentPage = readTextFile($root . '/alumnes-mostrar-alumne.php');
$invoiceJs = readTextFile($root . '/js/alumnes-factura.js');
$studentJs = readTextFile($root . '/js/alumnes-mostrar-alumne.js');

$checks = [
    'environment_declared' => $environmentDeclared,
    'environment_supported' => supportedEnvironment($environment),
    'uc007_query_flag_declared' => validBooleanEnv($queryFlagRaw),
    'uc080_document_flag_declared' => validBooleanEnv($documentFlagRaw),
    'invoice_query_api_url_configured' => $invoiceApiUrl !== '',
    'invoice_query_api_url_secure' => secureInternalUrl($invoiceApiUrl, $qualifiedEnvironment),
    'document_api_url_configured' => $documentApiUrl !== '',
    'document_api_url_secure' => secureInternalUrl($documentApiUrl, $qualifiedEnvironment),
    'invoice_query_host_matches_environment' => hostMatchesEnvironment(
        $invoiceApiUrl,
        $expectedPayHost
    ),
    'document_host_matches_environment' => hostMatchesEnvironment(
        $documentApiUrl,
        $expectedPayHost
    ),
    'internal_api_key_id_configured' => configuredValue($keyId),
    'internal_api_secret_configured' => configuredValue($secret),
    'internal_api_secret_strong' => strlen($secret) >= 32,
    'invoice_query_signed_path_configured' => $querySignedPath !== '',
    'invoice_query_signed_path_matches_url' => urlPathMatchesSignedPath(
        $invoiceApiUrl,
        $querySignedPath
    ),
    'document_signed_path_configured' => $documentSignedPath !== '',
    'document_signed_path_matches_url' => urlPathMatchesSignedPath(
        $documentApiUrl,
        $documentSignedPath
    ),
    'intranet_allowed_origins_configured' => !$qualifiedEnvironment || $allowedOrigins !== [],
    'intranet_allowed_origins_secure' => !$qualifiedEnvironment
        || ($allowedOrigins !== [] && allOriginsHttps($allowedOrigins)),
    'intranet_allowed_origins_match_environment' => originsMatchEnvironment(
        $allowedOrigins,
        $expectedIntranetHost
    ),
    'invoice_page_asset_1_8' => str_contains($invoicePage, '/js/alumnes-factura.js?ver=1.8'),
    'student_page_asset_2_3' => str_contains($studentPage, '/js/alumnes-mostrar-alumne.js?ver=2.3'),
    'obsolete_invoice_override_absent' => !is_file($root . '/js/alumnes-factura-sif.js'),
    'obsolete_student_override_absent' => !is_file($root . '/js/alumnes-mostrar-alumne-sif.js'),
    'invoice_js_uses_current_origin' => str_contains(
        $invoiceJs,
        'window.location.origin + "/ajax/"'
    ),
    'student_js_uses_current_origin' => str_contains(
        $studentJs,
        'window.location.origin + "/ajax/"'
    ),
    'invoice_js_no_production_ajax_hardcode' => !str_contains(
        $invoiceJs,
        'https://intranet.prisma.cat/ajax/'
    ),
    'student_js_no_production_ajax_hardcode' => !str_contains(
        $studentJs,
        'https://intranet.prisma.cat/ajax/'
    ),
    'invoice_query_calls_explicit_xhr' => allQueryCallsUseExplicitXhr($invoiceJs),
    'student_query_calls_explicit_xhr' => allQueryCallsUseExplicitXhr($studentJs),
    'query_bridge_present' => is_file($root . '/ajax/alumnes/sifFactures.php'),
    'document_bridge_present' => is_file($root . '/ajax/alumnes/sifDocument.php'),
    'same_origin_guard_present' => is_file($root . '/LegacyInvoiceMutationAuthorization.php'),
];

$economicUiEnabled = filter_var(
    getenv('SIF_UC042_ECONOMIC_UI_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
if ($economicUiEnabled) {
    $checks['economic_ui_asset_1_2'] = str_contains(
        $studentPage,
        '/js/alumnes-mostrar-alumne-economica-sif.js?ver=1.2'
    );
    $economicJs = readTextFile($root . '/js/alumnes-mostrar-alumne-economica-sif.js');
    $checks['economic_document_download_has_xhr_header'] = str_contains(
        $economicJs,
        "'X-Requested-With': 'XMLHttpRequest'"
    );
}

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
$result = [
    'ok' => $failed === [],
    'ready' => $failed === [],
    'scope' => 'uc-007-intranet-readiness',
    'read_only' => true,
    'environment' => strtolower($environment),
    'qualified_environment' => $qualifiedEnvironment,
    'expected_pay_host' => $expectedPayHost,
    'expected_intranet_host' => $expectedIntranetHost,
    'feature_flags' => [
        'uc007_query_enabled' => $queryEnabled,
        'uc080_document_enabled' => $documentEnabled,
        'uc042_economic_ui_enabled' => $economicUiEnabled,
    ],
    'checks' => $checks,
];

if ($failed !== []) {
    $result['failed'] = $failed;
}

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($failed === [] ? 0 : 1);

function validBooleanEnv(string|false $raw): bool
{
    if ($raw === false || trim($raw) === '') {
        return false;
    }

    return filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== null;
}

function envBool(string|false $raw): bool
{
    if ($raw === false) {
        return false;
    }

    return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
}

function secureInternalUrl(string $url, bool $qualifiedEnvironment): bool
{
    if ($url === '') {
        return false;
    }

    $parts = parse_url($url);
    if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
        return false;
    }

    $scheme = strtolower((string) $parts['scheme']);
    $host = strtolower((string) $parts['host']);

    if ($scheme === 'https') {
        return true;
    }

    if ($qualifiedEnvironment) {
        return false;
    }

    $allowLocalHttp = filter_var(
        getenv('SIF_INTERNAL_API_ALLOW_HTTP') ?: '0',
        FILTER_VALIDATE_BOOLEAN
    );

    return $allowLocalHttp
        && $scheme === 'http'
        && in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
}

function urlPathMatchesSignedPath(string $url, string $signedPath): bool
{
    $urlPath = (string) parse_url($url, PHP_URL_PATH);
    $signedPath = '/' . ltrim(trim($signedPath), '/');

    return $urlPath !== ''
        && $signedPath !== '/'
        && str_ends_with($urlPath, $signedPath);
}

function allOriginsHttps(array $origins): bool
{
    foreach ($origins as $origin) {
        $parts = parse_url($origin);
        if (!is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || trim((string) ($parts['host'] ?? '')) === ''
        ) {
            return false;
        }
    }

    return true;
}

function allQueryCallsUseExplicitXhr(string $source): bool
{
    $needle = 'url: path + "alumnes/sifFactures.php"';
    $offset = 0;
    $found = 0;

    while (($position = strpos($source, $needle, $offset)) !== false) {
        $found++;
        $fragment = substr($source, $position, 420);
        if (!str_contains($fragment, '"X-Requested-With": "XMLHttpRequest"')) {
            return false;
        }
        $offset = $position + strlen($needle);
    }

    return $found > 0;
}

function readTextFile(string $path): string
{
    $contents = file_get_contents($path);
    if ($contents === false) {
        return '';
    }

    return $contents;
}


function supportedEnvironment(string $environment): bool
{
    return in_array(
        strtoupper(trim($environment)),
        [
            'LOCAL',
            'DEV',
            'DEVELOPMENT',
            'TEST',
            'PRE',
            'PREPROD',
            'PREPRODUCTION',
            'PROD',
            'PRODUCTION',
        ],
        true
    );
}

function expectedPayHost(string $environment): ?string
{
    return match (strtoupper(trim($environment))) {
        'DEV', 'DEVELOPMENT' => 'pay-dev.prisma.cat',
        'TEST' => 'pay-test.prisma.cat',
        'PRE', 'PREPROD', 'PREPRODUCTION' => 'pay-pre.prisma.cat',
        'PROD', 'PRODUCTION' => 'pay.prisma.cat',
        default => null,
    };
}

function expectedIntranetHost(string $environment): ?string
{
    return match (strtoupper(trim($environment))) {
        'DEV', 'DEVELOPMENT' => 'intranet-dev.prisma.cat',
        'TEST' => 'intranet-test.prisma.cat',
        'PRE', 'PREPROD', 'PREPRODUCTION' => 'intranet-pre.prisma.cat',
        'PROD', 'PRODUCTION' => 'intranet.prisma.cat',
        default => null,
    };
}

function originsMatchEnvironment(array $origins, ?string $expectedHost): bool
{
    if ($expectedHost === null) {
        return true;
    }
    if ($origins === []) {
        return false;
    }

    foreach ($origins as $origin) {
        $host = strtolower(trim((string) parse_url($origin, PHP_URL_HOST)));
        if ($host !== strtolower($expectedHost)) {
            return false;
        }
    }

    return true;
}

function hostMatchesEnvironment(string $url, ?string $expectedHost): bool
{
    if ($expectedHost === null) {
        return true;
    }

    $host = strtolower(trim((string) parse_url($url, PHP_URL_HOST)));

    return $host === strtolower($expectedHost);
}


function configuredValue(string $value): bool
{
    $value = trim($value);

    return $value !== ''
        && preg_match('/^<.*>$/D', $value) !== 1;
}
