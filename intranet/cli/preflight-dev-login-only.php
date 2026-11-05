<?php
declare(strict_types=1);

/**
 * INTRANET-DEV login-only preflight (read-only, CLI-only).
 * The V2 private file is still mandatory for DEV identity/bootstrap.
 * Its legacy SHA-256 pins are audited for information only; a mismatch
 * does NOT gate the HTTP login. Never rewrite the private configuration.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$root = dirname(__DIR__);
$rootReal = realpath($root);
$publicReal = realpath($root . '/public');
$login = $root . '/app/IntranetDevAccess.php';
$config = $root . '/private/config/intra-dev-access.json';
$problems = [];
$warnings = [];
$missing = [];
$mismatched = [];
$checks = [];

$required = [
    'public/index.php',
    'public/.htaccess',
    'public/css/intra-dev-access.css',
    'public/js/intra-dev-shell.js',
    'app/IntranetDevAccess.php',
    'app/IntranetDevHome.php',
    'app/IntranetRuntimeEnvironment.php',
    'app/inc/comprovarSessio.php',
];
foreach ($required as $relative) {
    $file = $root . '/' . $relative;
    if (!is_file($file) || is_link($file) || !is_readable($file)) {
        $missing[] = $relative;
    }
}
$checks['login_sources_present'] = $missing === [];

$source = is_file($login) && !is_link($login) && is_readable($login)
    ? file_get_contents($login) : false;
$scopeSource = null;
if (is_string($source) && preg_match('~private static function scope\\(\\): array(.*?)private static function session\\(\\): void~s', $source, $sections) === 1) {
    $scopeSource = $sections[1];
}
$checks['runtime_sha_gate_removed'] = is_string($scopeSource)
    && !str_contains($scopeSource, 'hash_file(')
    && !str_contains($scopeSource, 'DEV_ACCESS_PACKAGE_HASH_MISMATCH')
    && str_contains($scopeSource, 'private/config/intra-dev-access.json')
    && str_contains($scopeSource, '$document !== $public');
$checks['identity_and_auth_controls_present'] = is_string($source)
    && str_contains($source, 'DEV_ACCESS_DATABASE_IDENTITY_MISMATCH')
    && str_contains($source, 'DEV_ACCESS_CSRF_REQUIRED')
    && str_contains($source, "session_name('PRISMA_INTRA_DEV_SESSION')")
    && str_contains($source, 'DEV_ACCESS_SETUP_AUTH_REQUIRED')
    && str_contains($source, 'private static function webKey()');
$checks['dedicated_host_source'] = is_string($source)
    && str_contains($source, 'intranet-dev.prisma.cat')
    && str_contains($source, "private const BASE_PATH = '/';")
    && str_contains($source, '$document !== $public')
    && !str_contains($source, "'intranet-pre.prisma.cat'");
foreach (['runtime_sha_gate_removed', 'identity_and_auth_controls_present', 'dedicated_host_source'] as $check) {
    if (!$checks[$check]) $problems[] = 'LOGIN_SOURCE_CONTRACT_FAILED:' . $check;
}

$htaccess = $root . '/public/.htaccess';
$rules = is_file($htaccess) && !is_link($htaccess) ? file_get_contents($htaccess) : false;
$checks['public_rewrite_root'] = is_string($rules)
    && preg_match('~^RewriteBase /$~m', $rules) === 1;
if (!$checks['public_rewrite_root']) $problems[] = 'APACHE_REWRITE_ROOT_NOT_PREPARED';

$configState = 'PRIVATE_CONFIG_NOT_AVAILABLE';
$configValid = false;
$integrityState = 'LEGACY_SHA_NOT_AUDITED';
if (is_file($config) && !is_link($config) && is_readable($config)) {
    $configState = 'PRIVATE_CONFIG_PRESENT';
    $configReal = realpath($config);
    if ($rootReal === false || $configReal === false || $publicReal === false
        || !str_starts_with($configReal, $rootReal . DIRECTORY_SEPARATOR)
        || str_starts_with($configReal, $publicReal . DIRECTORY_SEPARATOR)
        || filesize($config) > 32768) {
        $configState = 'PRIVATE_CONFIG_INVALID';
        $problems[] = 'PRIVATE_CONFIG_LOCATION_OR_SIZE_INVALID';
    } else {
        try { $data = json_decode((string) file_get_contents($config), true, 32, JSON_THROW_ON_ERROR); }
        catch (Throwable) { $data = null; }
        if (!is_array($data) || ($data['format'] ?? null) !== 'PRISMA_INTRA_DEV_ACCESS_V2'
            || ($data['account_id'] ?? null) !== 17 || ($data['username'] ?? null) !== 'meriem_developer'
            || !is_string($data['server_uuid'] ?? null)
            || preg_match('/^[a-f0-9-]{36}$/D', $data['server_uuid']) !== 1
            || !is_string($data['operator_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $data['operator_sha256']) !== 1
            || !is_int($data['setup_expires_at'] ?? null)
            || !is_array($data['files'] ?? null)) {
            $configState = 'PRIVATE_CONFIG_INVALID';
            $problems[] = 'PRIVATE_CONFIG_IDENTITY_CONTRACT_INVALID';
        } else {
            $configValid = true;
            $configState = 'PRIVATE_IDENTITY_CONFIG_OK';
            $files = $data['files'];
            if (count($files) !== 48) $warnings[] = 'LEGACY_SHA_ENTRY_COUNT_NOT_48';
            foreach ($files as $name => $expected) {
                if (!is_string($name) || !preg_match('~^(?:public|app|private)/[a-zA-Z0-9_./-]+$~D', $name)
                    || str_contains($name, '..') || !is_string($expected)
                    || preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1) {
                    $warnings[] = 'LEGACY_SHA_ENTRY_INVALID';
                    continue;
                }
                // The one-time bootstrap script is intentionally removable.
                $path = $root . '/' . $name;
                if ($name === 'public/preparar-acces-dev.php'
                    && !file_exists($path) && !is_link($path)) continue;
                $actualPath = realpath($path);
                if ($actualPath === false || $rootReal === false
                    || !str_starts_with($actualPath, $rootReal . DIRECTORY_SEPARATOR)
                    || !is_file($actualPath) || !is_readable($actualPath)
                    || is_link($path)
                    || !hash_equals($expected, (string) @hash_file('sha256', $actualPath))) {
                    $mismatched[] = $name;
                }
            }
            $integrityState = $mismatched === [] ? 'LEGACY_SHA_AUDIT_MATCH'
                : 'LEGACY_SHA_AUDIT_DRIFT';
            if ($mismatched !== []) $warnings[] = 'LEGACY_SHA_DRIFT_NON_BLOCKING';
        }
    }
}
$checks['private_identity_config_valid'] = $configValid;
if (!$configValid) $problems[] = $configState;

sort($missing, SORT_STRING);
sort($mismatched, SORT_STRING);
$problems = array_values(array_unique($problems));
$warnings = array_values(array_unique($warnings));
sort($problems, SORT_STRING);
sort($warnings, SORT_STRING);
$sourceReady = $checks['login_sources_present']
    && $checks['runtime_sha_gate_removed']
    && $checks['identity_and_auth_controls_present']
    && $checks['dedicated_host_source']
    && $checks['public_rewrite_root'];
$canAttempt = $sourceReady && $configValid;
echo json_encode([
    'audit' => 'INTRA_DEV_LOGIN_ONLY_V3',
    'status' => $canAttempt ? 'LOCAL_LOGIN_CONFIG_READY_HTTP_PENDING' : 'LOGIN_CONFIG_REVIEW_REQUIRED',
    'source_ready' => $sourceReady,
    'can_attempt_login_http' => $canAttempt,
    'checks' => $checks,
    'private_config_state' => $configState,
    'legacy_integrity_audit_state' => $integrityState,
    'legacy_sha_audit_blocks_login' => false,
    'missing_login_sources' => $missing,
    'legacy_sha_mismatches' => $mismatched,
    'problems' => $problems,
    'warnings' => $warnings,
    'limitations' => [
        'Run on a complete local mirror of the deployed DEV installation',
        'The private identity/bootstrap config remains mandatory, and must stay outside public/',
        'The old 48 SHA pins are optional diagnostics and may be stale',
        'No live Apache, database, credentials, HTTP or session checks are performed',
    ],
    'http_verified' => false,
    'safe_to_deploy' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n");
exit($canAttempt ? 0 : 2);
