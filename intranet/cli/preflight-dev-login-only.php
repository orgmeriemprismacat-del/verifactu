<?php
declare(strict_types=1);

/**
 * INTRANET-DEV login-only preflight, read-only and CLI-only.
 * Compares the real local/mirrored package with the private V2 manifest.
 *
 * It never generates pins, updates files, reads login passwords, accesses
 * MySQL, starts a session or makes HTTP calls. The login itself remains
 * guarded by IntranetDevAccess::scope().
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$root = dirname(__DIR__);
$rootReal = realpath($root);
$login = $root . '/app/IntranetDevAccess.php';
$manifest = $root . '/private/config/intra-dev-access.json';
$problems = [];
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
$names = [];
if (!is_string($source)) {
    $problems[] = 'LOGIN_SOURCE_UNAVAILABLE';
} elseif (preg_match('~\$expectedFiles\s*=\s*\[(.*?)\];~s', $source, $match) !== 1) {
    $problems[] = 'RUNTIME_PIN_ALLOWLIST_NOT_FOUND';
} else {
    preg_match_all("~'([^']+)'~", $match[1], $parts);
    $names = $parts[1];
    if (count($names) !== 48 || count(array_unique($names)) !== 48) {
        $problems[] = 'RUNTIME_EXPECTED_48_PINS_MISMATCH';
    }
    foreach ($names as $name) {
        if (!is_string($name) || str_contains($name, '..')
            || str_starts_with($name, '/') || str_contains($name, '\\')
            || preg_match('~^(?:public|app|private)/[A-Za-z0-9_./-]+$~D', $name) !== 1) {
            $problems[] = 'RUNTIME_ALLOWLIST_PATH_UNSAFE';
            break;
        }
    }
}
$checks['v2_allowlist_48'] = count($names) === 48 && count($problems) === 0;
$checks['dedicated_host_source'] = is_string($source)
    && str_contains($source, 'intranet-dev.prisma.cat')
    && str_contains($source, "private const BASE_PATH = '/';")
    && str_contains($source, '$document !== $public')
    && !str_contains($source, "'intranet-pre.prisma.cat'");
if (!$checks['dedicated_host_source']) $problems[] = 'DEV_HOST_OR_DOCUMENTROOT_CODE_MISMATCH';

$htaccess = $root . '/public/.htaccess';
$rules = is_file($htaccess) && !is_link($htaccess) ? file_get_contents($htaccess) : false;
$checks['public_rewrite_root'] = is_string($rules)
    && preg_match('~^RewriteBase /$~m', $rules) === 1;
if (!$checks['public_rewrite_root']) $problems[] = 'APACHE_REWRITE_ROOT_NOT_PREPARED';

$manifestState = 'PRIVATE_MANIFEST_NOT_AVAILABLE';
if (is_file($manifest) && !is_link($manifest) && is_readable($manifest)) {
    $manifestState = 'PRIVATE_MANIFEST_PRESENT';
    $realManifest = realpath($manifest);
    $realPublic = realpath($root . '/public');
    if ($rootReal === false || $realManifest === false
        || $realPublic === false || !str_starts_with($realManifest, $rootReal . DIRECTORY_SEPARATOR)
        || str_starts_with($realManifest, $realPublic . DIRECTORY_SEPARATOR)
        || filesize($manifest) > 32768) {
        $problems[] = 'PRIVATE_MANIFEST_LOCATION_OR_SIZE_INVALID';
        $manifestState = 'PRIVATE_MANIFEST_INVALID';
    } else {
        try {
            $pins = json_decode((string) file_get_contents($manifest), true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $pins = null;
        }
        if (!is_array($pins) || ($pins['format'] ?? '') !== 'PRISMA_INTRA_DEV_ACCESS_V2'
            || !is_array($pins['files'] ?? null)
            || count($pins['files']) !== 48
            || array_diff($names, array_keys($pins['files'])) !== []
            || array_diff(array_keys($pins['files']), $names) !== []) {
            $problems[] = 'PRIVATE_MANIFEST_V2_ALLOWLIST_MISMATCH';
            $manifestState = 'PRIVATE_MANIFEST_INVALID';
        } else {
            foreach ($names as $name) {
                $file = $root . '/' . $name;
                $expected = $pins['files'][$name] ?? null;
                // This exactly matches the runtime's one-time setup exception.
                if ($name === 'public/preparar-acces-dev.php'
                    && !file_exists($file) && !is_link($file)) continue;
                $real = realpath($file);
                if (!is_string($expected) || preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1
                    || $real === false || $rootReal === false
                    || !str_starts_with($real, $rootReal . DIRECTORY_SEPARATOR)
                    || !is_file($file) || !is_readable($file) || is_link($file)
                    || !hash_equals($expected, (string) hash_file('sha256', $real))) {
                    $mismatched[] = $name;
                }
            }
            $manifestState = $mismatched === [] ? '48_PINS_MATCH_LOCAL_FILES' : 'V2_PIN_DRIFT';
        }
    }
}
$checks['private_manifest_v2_pins_match'] = $manifestState === '48_PINS_MATCH_LOCAL_FILES';
if (!$checks['private_manifest_v2_pins_match']) $problems[] = $manifestState;

sort($missing, SORT_STRING);
sort($mismatched, SORT_STRING);
$problems = array_values(array_unique($problems));
sort($problems, SORT_STRING);
$codeReady = $checks['login_sources_present']
    && $checks['v2_allowlist_48']
    && $checks['dedicated_host_source']
    && $checks['public_rewrite_root'];
echo json_encode([
    'audit' => 'INTRA_DEV_LOGIN_ONLY_V2',
    'status' => $codeReady && $checks['private_manifest_v2_pins_match']
        ? 'LOCAL_LOGIN_PACKAGE_PARITY_OK_HTTP_PENDING'
        : 'LOGIN_PACKAGE_RECONCILIATION_REQUIRED',
    'source_ready' => $codeReady,
    'can_attempt_login_http' => $codeReady && $checks['private_manifest_v2_pins_match'],
    'checks' => $checks,
    'private_manifest_state' => $manifestState,
    'missing_login_sources' => $missing,
    'pin_mismatches' => $mismatched,
    'problems' => $problems,
    'excluded_from_login_scope' => [
        'alumnes-mostrar-alumne.js',
        'alumnes-canvi-curs-sif.js',
        'legacy student write handlers',
        'legacy private templates not used by login',
    ],
    'deferred_issue' => 'https://github.com/orgmeriemprismacat-del/verifactu/issues/1568',
    'limitations' => [
        'Run against a complete, faithful local mirror of the live DEV files',
        'A clean checkout without private config/media cannot pass V2 pin parity',
        'No live Apache, database, credentials, HTTP or session test was performed',
        'Do not repin, disable or modify the private manifest automatically',
    ],
    'http_verified' => false,
    'safe_to_deploy' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n");
exit($codeReady && $checks['private_manifest_v2_pins_match'] ? 0 : 2);
