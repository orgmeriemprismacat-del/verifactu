<?php
declare(strict_types=1);
/**
 * Read-only direct-host topology verification. Retains the historic filename
 * so the consolidated physical preflight and runbooks still invoke it.
 * Does not contact Apache, a DB, the network or private secrets.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$paths = [
    'login' => $root . '/app/IntranetDevAccess.php',
    'environment_check' => $root . '/app/IntranetDevEnvironmentCheck.php',
    'home' => $root . '/app/IntranetDevHome.php',
    'http_boundary' => $root . '/app/IntranetPublicBoundary.php',
    'shell_css' => $root . '/public/css/intra-dev-access.css',
    'apache' => $root . '/public/.htaccess',
];
$source = [];
$findings = [];
foreach ($paths as $label => $path) {
    if (!is_file($path) || is_link($path) || !is_readable($path)) {
        $findings[] = 'SOURCE_MISSING_OR_UNSAFE_' . strtoupper($label);
        continue;
    }
    $body = file_get_contents($path);
    if (!is_string($body)) {
        $findings[] = 'SOURCE_UNREADABLE_' . strtoupper($label);
        continue;
    }
    $source[$label] = $body;
}
foreach (['login', 'environment_check', 'http_boundary'] as $label) {
    if (!isset($source[$label])) continue;
    if (!str_contains($source[$label], 'intranet-dev.prisma.cat')
        || str_contains($source[$label], "'intranet-pre.prisma.cat'")) {
        $findings[] = 'HOST_NOT_DEV_ONLY_' . strtoupper($label);
    }
}
foreach (['login', 'environment_check', 'http_boundary'] as $label) {
    if (isset($source[$label]) && !str_contains($source[$label], '$document !== $public')) {
        $findings[] = 'DOCUMENTROOT_MUST_MATCH_PUBLIC_' . strtoupper($label);
    }
}
if (isset($source['login'])
    && (!str_contains($source['login'], "private const BASE_PATH = '/';")
        || !str_contains($source['login'], "'path' => self::BASE_PATH")
        || !str_contains($source['login'], 'SCRIPT_FILENAME'))) {
    $findings[] = 'DEV_LOGIN_ROOT_OR_COOKIE_PATH_MISMATCH';
}
if (isset($source['home']) && !str_contains($source['home'], "private const BASE_PATH = '/';")) {
    $findings[] = 'DEV_HOME_ROOT_PATH_MISMATCH';
}
if (isset($source['http_boundary']) && !str_contains($source['http_boundary'], "private const PREFIX = '/';")) {
    $findings[] = 'DEV_GATEWAY_ROOT_PATH_MISMATCH';
}
if (isset($source['apache']) && !preg_match('~^RewriteBase /$~m', $source['apache'])) {
    $findings[] = 'APACHE_ROOT_REWRITE_MISMATCH';
}
foreach ($source as $label => $body) {
    if (str_contains($body, '/intranet-dev/') || str_contains($body, 'https://intranet-pre.prisma.cat')) {
        $findings[] = 'STALE_SHARED_HOST_PREFIX_' . strtoupper($label);
    }
}
$findings = array_values(array_unique($findings));
sort($findings, SORT_STRING);
echo json_encode([
    'audit' => 'INTRA_DEV_DIRECT_HOST_CONTRACT_V2',
    'approved_dev_base' => 'https://intranet-dev.prisma.cat/',
    'expected_document_root' => 'intranet/public/',
    'status' => $findings === [] ? 'STATIC_DIRECT_HOST_ALIGNED_HTTP_PENDING' : 'NO_GO_DIRECT_HOST_CONFLICT',
    'findings' => $findings,
    'safe_to_deploy' => false,
    'not_verified' => [
        'Live Apache vhost and exact DocumentRoot',
        'Private path isolation and AllowOverride', 'DEV/PRE session isolation',
        'Authenticated login/home/logout', 'HTTP gateways', 'Live assets', 'Private V2 manifest'
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($findings === [] ? 0 : 2);
