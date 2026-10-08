<?php

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$root = __DIR__;
$environment = strtolower(trim((string) (
    getenv('SIF_ENV')
        ?: getenv('PRISMA_ENV')
        ?: 'unknown'
)));

$queryUrl = trim((string) getenv('SIF_INTERNAL_API_URL'));
$rectificationUrl = trim((string) getenv('SIF_RECTIFICATION_API_URL'));
$classificationUrl = trim((string) getenv('SIF_UC074_CLASSIFICATION_API_URL'));
$classificationUiRoles = array_values(array_filter(array_map(
    static fn ($role): string => strtoupper(trim((string) $role)),
    explode(
        ',',
        (string) (
            getenv('SIF_UC074_CLASSIFICATION_UI_ROLES')
                ?: getenv('SIF_UC074_CLASSIFICATION_WRITE_ROLES')
                ?: getenv('SIF_RECTIFICATION_WRITE_ROLES')
                ?: ''
        )
    )
)));

$checks = [
    'environment_is_test_or_preproduction' => in_array(
        $environment,
        ['test', 'preproduction'],
        true
    ),
    'uc005_ui_enabled' => filter_var(
        getenv('SIF_UC005_RECTIFICATION_UI_ENABLED') ?: '0',
        FILTER_VALIDATE_BOOLEAN
    ),
    'uc074_ui_enabled' => filter_var(
        getenv('SIF_UC074_CLASSIFICATION_UI_ENABLED') ?: '0',
        FILTER_VALIDATE_BOOLEAN
    ),
    'uc074_ui_roles_configured' => $classificationUiRoles !== [],
    'query_api_https' => isHttpsUrl($queryUrl),
    'rectification_api_https' => isHttpsUrl($rectificationUrl),
    'classification_api_https_or_derivable' => isHttpsUrl($classificationUrl)
        || (
            isHttpsUrl($rectificationUrl)
            && str_ends_with(parse_url($rectificationUrl, PHP_URL_PATH) ?: '', '/rectify.php')
        ),
    'internal_api_key_id_configured' =>
        trim((string) getenv('SIF_INTERNAL_API_KEY_ID')) !== '',
    'internal_api_secret_strong' =>
        strlen((string) getenv('SIF_INTERNAL_API_SECRET')) >= 32,
    'query_signed_path_configured' =>
        trim((string) (getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '/api/factures/query.php')) !== '',
    'rectification_signed_path_configured' =>
        trim((string) (
            getenv('SIF_INTERNAL_RECTIFICATION_SIGNED_PATH')
                ?: '/api/factures/rectify.php'
        )) !== '',
    'classification_signed_path_configured' =>
        trim((string) (
            getenv('SIF_INTERNAL_UC074_SIGNED_PATH')
                ?: '/api/factures/classify-correction.php'
        )) !== '',
    'http_transport_available' => function_exists('curl_init')
        || filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN),
    'page_present' => is_file($root . '/alumnes-factura.php'),
    'javascript_present' => is_file($root . '/js/alumnes-factura.js'),
    'internal_client_present' => is_file($root . '/SifInternalApiClient.php'),
    'rectification_access_present' => is_file($root . '/SifRectificationAccess.php'),
    'authenticated_actor_present' => is_file($root . '/SifAuthenticatedActor.php'),
    'rectification_input_present' => is_file($root . '/SifRectificationInput.php'),
    'rectification_proxy_present' => is_file(
        $root . '/ajax/alumnes/sifRectificarFactura.php'
    ),
    'classification_proxy_present' => is_file(
        $root . '/ajax/alumnes/sifClassificarCorreccioFiscal.php'
    ),
];

$failed = array_keys(array_filter(
    $checks,
    static fn (bool $ok): bool => !$ok
));

$result = [
    'ok' => $failed === [],
    'scope' => 'uc-005-uc-074-intranet-preflight',
    'read_only' => true,
    'environment' => $environment,
    'checks' => $checks,
];

if ($failed !== []) {
    $result['failed'] = $failed;
}

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($result['ok'] ? 0 : 1);

function isHttpsUrl(string $url): bool
{
    if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }

    return strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https';
}
