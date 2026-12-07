<?php
declare(strict_types=1);
/**
 * Offline contract for independent INTRANET DEV/PRE hosts and root assets.
 * Does not make HTTP requests, start sessions, inspect secrets or connect to DB.
 * A PASS is NOT evidence of Apache, manifest, login or cookie behavior on Comvive.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$intra = dirname(__DIR__);
$repo = dirname($intra);
require_once $repo . '/sif/src/Http/IncidentIntranetUrl.php';

$read = static function (string $path): string {
    $full = $repo = dirname(__DIR__, 2) . '/' . $path;
    if (!is_file($full) || is_link($full)) throw new RuntimeException('SOURCE_UNAVAILABLE: ' . $path);
    $s = file_get_contents($full);
    if (!is_string($s)) throw new RuntimeException('SOURCE_UNREADABLE: ' . $path);
    return $s;
};
$assertions = 0;
$errors = [];
$check = static function (bool $ok, string $what) use (&$errors, &$assertions): void {
    $assertions++;
    if (!$ok) $errors[] = $what;
};

try {
    $origins = [
        'development' => 'https://intranet-dev.prisma.cat',
        'dev' => 'https://intranet-dev.prisma.cat',
        'preproduction' => 'https://intranet-pre.prisma.cat',
        'production' => 'https://intranet.prisma.cat',
        'test' => 'https://intranet-test.prisma.cat',
    ];
    foreach ($origins as $env => $expected) {
        foreach ([$expected, $expected . '/', $expected . ':443/'] as $url) {
            $check(\Prisma\Sif\Http\IncidentIntranetUrl::forEnvironment($env, $url) === $expected, 'URL_CANONICAL:' . $env);
        }
    }
    foreach ([
        ['development', 'https://intranet-pre.prisma.cat'],
        ['preproduction', 'https://intranet-dev.prisma.cat'],
        ['development', 'https://intranet-pre.prisma.cat/intranet-dev/'],
        ['preproduction', 'https://intranet-pre.prisma.cat/intranet-pre/'],
        ['development', 'https://intranet-dev.prisma.cat/intranet-dev/'],
        ['preproduction', 'https://intranet-pre.prisma.cat/intranet-pre/'],
        ['development', 'http://intranet-dev.prisma.cat'],
        ['development', 'https://intranet-dev.prisma.cat:444'],
        ['development', 'https://intranet-dev.prisma.cat/%2e%2e'],
        ['preproduction', 'https://intranet-pre.prisma.cat/?continue=1'],
        ['preproduction', 'https://user@intranet-pre.prisma.cat/'],
        ['production', 'https://intranet-dev.prisma.cat'],
    ] as [$env, $url]) {
        $blocked = false;
        try { \Prisma\Sif\Http\IncidentIntranetUrl::forEnvironment($env, $url); }
        catch (RuntimeException) { $blocked = true; }
        $check($blocked, 'URL_CROSS_ENV_OR_PREFIX_ACCEPTED:' . $env);
    }

    $config = $read('sif/config/sif.php');
    $dev = $read('intranet/app/IntranetDevAccess.php');
    $boundary = $read('intranet/app/IntranetPublicBoundary.php');
    $publicIndex = $read('intranet/public/index.php');
    $publicSif = $read('intranet/public/sif-verifactu.php');
    $page = $read('intranet/app/pages/sif-verifactu.php');
    $script = $read('intranet/public/js/sif-verifactu.js');
    $htaccess = $read('intranet/public/.htaccess');
    $httpSmoke = $read('intranet/tests/intra_dev_login_http_smoke.py');

    $check(str_contains($config, "'development', 'dev' => 'https://intranet-dev.prisma.cat'"), 'SIF_DEV_DEFAULT');
    $check(str_contains($config, "'preproduction' => 'https://intranet-pre.prisma.cat'"), 'SIF_PRE_DEFAULT');
    $check(!str_contains($config, 'intranet-pre.prisma.cat/intranet-dev'), 'SIF_OLD_DEV_PREFIX');
    $check(!str_contains($config, 'intranet-pre.prisma.cat/intranet-pre'), 'SIF_OLD_PRE_PREFIX');
    $check(str_contains($dev, "session_name('PRISMA_INTRA_DEV_SESSION')"), 'DEV_COOKIE_NAME');
    $check(str_contains($dev, "private const BASE_PATH = '/'"), 'DEV_ROOT_PATH');
    $check(str_contains($dev, "'path' => self::BASE_PATH"), 'DEV_COOKIE_PATH');
    foreach (["'secure' => true", "'httponly' => true", "'samesite' => 'Strict'", "session.use_strict_mode"] as $flag) {
        $check(str_contains($dev, $flag), 'DEV_COOKIE_FLAG:' . $flag);
    }
    $check(!preg_match('/session_set_cookie_params\s*\([^;]*[\x27\x22]domain[\x27\x22]\s*=>/s', $dev), 'DEV_COOKIE_DOMAIN_SET');
    $check(str_contains($dev, '$document !== $public'), 'DEV_STRICT_DOCUMENT_ROOT');
    $check(str_contains($dev, 'PRISMA_INTRA_DEV_ACCESS_V2'), 'DEV_MANIFEST_GUARD');
    $check(str_contains($boundary, 'intranet-dev.prisma.cat'), 'DEV_GATEWAY_HOST_ONLY');
    $check(str_contains($boundary, '$document !== $public'), 'DEV_GATEWAY_ROOT_ONLY');
    $check(str_contains($publicIndex, 'IntranetDevAccess::serve(false)'), 'DEV_INDEX_LOGIN');
    $check(str_contains($publicSif, 'IntranetPublicBoundary::enforce(__FILE__)'), 'SIF_PUBLIC_GATEWAY_GUARD');
    $check(str_contains($publicSif, '/app/pages/sif-verifactu.php'), 'SIF_PRIVATE_PAGE');
    $check(str_contains($htaccess, 'RewriteBase /'), 'ROOT_REWRITE');
    $check(!str_contains($htaccess, 'RewriteBase /intranet-dev'), 'LEGACY_REWRITE');
    $check(str_contains($httpSmoke, 'COOKIE_NAME = "PRISMA_INTRA_DEV_SESSION"'), 'HTTP_SMOKE_COOKIE');
    $check(str_contains($httpSmoke, 'ROOT_PATH = "/"'), 'HTTP_SMOKE_ROOT');

    $assets = [
        'intranet/public/css/general.min.css' => '/css/general.min.css',
        'intranet/public/assets/css/general_v5.min.css' => '/assets/css/general_v5.min.css',
        'intranet/public/css/sif-verifactu.css' => '/css/sif-verifactu.css',
        'intranet/public/js/general_v5.js' => '/js/general_v5.js',
        'intranet/public/js/sif-verifactu.js' => '/js/sif-verifactu.js',
    ];
    foreach ($assets as $physical => $httpPath) {
        $check(is_file($repo . '/' . $physical), 'ASSET_MISSING:' . $physical);
        $check(str_contains($page, $httpPath), 'ASSET_URL_MISSING:' . $httpPath);
    }
    foreach (['/ajax/sif/sifIncidents.php', '/ajax/sif/sifPanelLaunch.php'] as $endpoint) {
        $check(str_contains($script, $endpoint), 'AJAX_ROOT_MISSING:' . $endpoint);
        $check(is_file($repo . '/intranet/public' . $endpoint), 'AJAX_GATEWAY_MISSING:' . $endpoint);
    }
    foreach ([$page, $script, $htaccess] as $source) {
        $check(!str_contains($source, '/intranet-dev/') && !str_contains($source, '/intranet-pre/'),
            'LEGACY_SUBPATH_IN_CANONICAL_SOURCE');
    }
} catch (Throwable $e) {
    $errors[] = 'AUDIT_EXCEPTION:' . $e->getMessage();
}
$ok = $errors === [];
echo json_encode([
    'audit' => 'INTRANET_DEV_PRE_ROOT_DOMAIN_CONTRACT',
    'status' => $ok ? 'OFFLINE_STATIC_PASS_HTTP_PENDING' : 'OFFLINE_STATIC_FAIL',
    'assertions' => $assertions,
    'issues' => $errors,
    'http_verified' => false,
    'session_verified' => false,
    'safe_to_deploy' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($ok ? 0 : 2);
