<?php
declare(strict_types=1);

/**
 * WEB_DEV_RUNTIME_STATUS_V2 — Temporary WEB-DEV diagnostic.
 * Deploy manually as public/ajax/dev-runtime-status.php; keep this filename.
 * Deliberately works without SIF_ENV. Reports booleans, never configuration values.
 * Does not load the bootstrap, read INI contents or include application code.
 * Remove the published file after diagnosing PHP configuration.
 */
(static function (): void {
    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (!in_array($host, ['web-dev.prisma.cat', 'web-dev.prisma.cat:443'], true)) {
        http_response_code(404);
        exit('Not found');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');

    $root = '/furanet/sites/web-dev.prisma.cat/web/htdocs';
    $public = $root . '/public';
    $bootstrap = $root . '/private/config/web-runtime-bootstrap.php';
    $ini = $root . '/private/config/runtime-secrets.ini';
    $prepend = (string) ini_get('auto_prepend_file');
    $userIniName = (string) ini_get('user_ini.filename');
    $included = in_array($bootstrap, get_included_files(), true);
    $present = [];
    foreach (['SIF_ENV', 'WEB_DB_HOST', 'WEB_DB_PORT', 'WEB_DB_NAME',
        'WEB_DB_USER', 'WEB_DB_PASSWORD', 'WEB_DEV_PREFLIGHT_TOKEN'] as $key) {
        $value = function_exists('getenv') ? getenv($key) : false;
        $present[$key] = is_string($value) && $value !== '';
    }
    unset($key, $value);
    $development = function_exists('getenv') && getenv('SIF_ENV') === 'development';
    $webDatabase = function_exists('getenv') && getenv('WEB_DB_NAME') === 'web_dev';
    $documentRootMatches = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') === $public;
    $locationMatches = __FILE__ === $public . '/ajax/dev-runtime-status.php';
    $basePresent = !in_array(false, $present, true);

    $state = match (true) {
        !$locationMatches => 'DIAGNOSTIC_LOCATION_MISMATCH',
        !$documentRootMatches => 'DOCUMENT_ROOT_MISMATCH',
        !$included && $prepend === '' => 'PREPEND_NOT_EFFECTIVE',
        !$included && $prepend !== $bootstrap => 'DIFFERENT_PREPEND_CONFIGURED',
        !$included => 'EXPECTED_PREPEND_NOT_OBSERVED',
        !$basePresent || !$development || !$webDatabase => 'BOOTSTRAP_DID_NOT_INITIALIZE_ENV',
        default => 'READY_FOR_PREFLIGHT',
    };
    $sourceHash = @hash_file('sha256', $bootstrap);
    echo json_encode([
        'scope' => 'WEB_DEV_PHP_RUNTIME_DIAGNOSTIC_ONLY',
        'diagnostic_revision' => 'WEB_DEV_RUNTIME_STATUS_V2',
        'state' => $state,
        'php_sapi' => PHP_SAPI,
        'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
        'user_ini_supported_by_standard_cgi_fpm' => in_array(PHP_SAPI, ['cgi-fcgi', 'fpm-fcgi'], true),
        'user_ini_enabled' => $userIniName !== '',
        'user_ini_filename_is_default' => $userIniName === '.user.ini',
        'user_ini_cache_ttl_seconds' => max(0, (int) ini_get('user_ini.cache_ttl')),
        'public_user_ini_exists' => @is_file($public . '/.user.ini'),
        'ajax_user_ini_exists' => @is_file($public . '/ajax/.user.ini'),
        'auto_prepend_configured' => $prepend !== '',
        'auto_prepend_matches_expected' => $prepend === $bootstrap,
        'bootstrap_was_included' => $included,
        'bootstrap_exists' => @is_file($bootstrap),
        'bootstrap_readable' => @is_readable($bootstrap),
        'bootstrap_matches_reviewed_source' => is_string($sourceHash)
            && hash_equals('b193f557a099154feee7363d4b2b1087914953ecedfb41bea54ccb8780e540d2', $sourceHash),
        'private_ini_exists' => @is_file($ini),
        'private_ini_readable' => @is_readable($ini),
        'document_root_matches_expected' => $documentRootMatches,
        'diagnostic_location_matches_expected' => $locationMatches,
        'getenv_available' => function_exists('getenv'),
        'putenv_available' => function_exists('putenv'),
        'required_variables_present' => $present,
        'environment_is_development' => $development,
        'database_is_web_dev' => $webDatabase,
        'diagnostic_effects' => ['loads_bootstrap' => false, 'reads_ini_contents' => false,
            'database' => false, 'mail' => false, 'writes' => false],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
})();
