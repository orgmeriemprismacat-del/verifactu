<?php
declare(strict_types=1);

/**
 * Offline INTRA DEV notifications integration contract.
 * Run: php intranet/tests/test-intra-notifications-shell-static.php
 * It checks source wiring, not live MySQL, HTTP, roles, HMAC, or deployment.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
$root = dirname(__DIR__);
$read = static function (string $path) use ($root): string {
    $file = $root . '/' . $path;
    if (!is_file($file) || is_link($file) || !is_readable($file)) {
        throw new RuntimeException('SOURCE_MISSING:' . $path);
    }
    return (string) file_get_contents($file);
};
$checks = [];
try {
    $gateway = $read('public/notificacions.php');
    $ajaxGateway = $read('public/ajax/notificacions.php');
    $page = $read('app/pages/notificacions.php');
    $api = $read('app/ajax/notificacions.php');
    $sync = $read('app/ajax/syncSifNotificacions.php');
    $home = $read('app/IntranetDevHome.php');
    $access = $read('app/IntranetDevAccess.php');
    $env = $read('app/IntranetRuntimeEnvironment.php');
    $js = $read('public/js/notificacions.js');
    $css = $read('public/css/notificacions.css');
    $ddl = $read('database/migrations/2026_11_11_000001_add_notifications_menu_dev.sql');
    $preflight = $read('database/diagnostics/2026_11_11_intra_notifications_cutover_readonly.sql');

    $checks = [
        'public page boundary' => str_contains($gateway, 'IntranetPublicBoundary::enforce(__FILE__)'),
        'public ajax boundary' => str_contains($ajaxGateway, 'IntranetPublicBoundary::enforce(__FILE__)'),
        'private page session bootstrap' => str_contains($page, '/app/inc/comprovarSessio.php'),
        'private page DB apartats VIEW' => str_contains($page, "LegacyInvoiceReadAuthorization::assertCanView(\$user, '/notificacions.php')"),
        'private page verified session actor' => str_contains($page, 'SifAuthenticatedActor::fromSerializedSession'),
        'private page shared shell' => str_contains($page, 'IntranetDevHome::render(')
            && str_contains($page, 'renderNotificationsPortal('),
        'private page session expiry' => str_contains($page, 'dev_seen_at'),
        'private page DEV host' => str_contains($page, 'intranet-dev.prisma.cat'),
        'inbox API enforces DB apartats VIEW' => str_contains($api, "LegacyInvoiceReadAuthorization::assertCanView(\$user, '/notificacions.php')"),
        'inbox API verifies safe actor' => str_contains($api, 'SifAuthenticatedActor::fromSerializedSession'),
        'inbox API rejects arbitrary serialized objects' => !str_contains($api, 'unserialize('),
        'sync API verifies safe actor' => str_contains($sync, 'SifAuthenticatedActor::fromSerializedSession'),
        'sync API rejects arbitrary serialized objects' => !str_contains($sync, 'unserialize('),
        'UI flag OFF unless enabled' => str_contains($home, 'INTRA_NOTIFICACIONS_ENABLED')
            && str_contains($api, 'INTRA_NOTIFICACIONS_ENABLED'),
        'UI navigates only route in apartats' => str_contains($home, "'/notificacions.php'")
            && str_contains($home, 'sections'),
        'UI badge exists' => str_contains($home, 'data-notificacions-badge'),
        'shared page has notification stylesheet' => str_contains($access, '/css/notificacions.css'),
        'shared page has notification script' => str_contains($access, '/js/notificacions.js'),
        'shared page CSP allows same-origin fetch' => str_contains($access, "connect-src 'self'"),
        'API uses CSRF' => str_contains($api, 'hash_equals($expected, $received)'),
        'client uses CSRF' => str_contains($js, 'X-CSRF-Token'),
        'client escapes messages by textContent' => str_contains($js, 'textContent')
            && !str_contains($js, 'innerHTML'),
        'client uses same-origin credentials' => str_contains($js, 'credentials: "same-origin"'),
        'stylesheet scoped to notification surface' => str_contains($css, '.intra-notifications-'),
        'private loader supports inbox flag' => str_contains($env, "'INTRA_NOTIFICACIONS_ENABLED'"),
        'private loader supports signed SIF incident URL' => str_contains($env, "'SIF_INTERNAL_INCIDENTS_URL'"),
        'menu migration uses canonical apartats' => str_contains($ddl, 'INSERT INTO apartats'),
        'menu migration idempotent' => str_contains($ddl, 'NOT EXISTS'),
        'menu migration checks original source version' => str_contains($ddl, 'ORIGEN_UPDATED_AT'),
        'read-only schema preflight checks version' => str_contains($preflight, 'ORIGEN_UPDATED_AT')
            && !preg_match('/\b(?:INSERT|UPDATE|DELETE|DROP|ALTER|CREATE)\s+(?:INTO|TABLE|FROM)\b/i',
                preg_replace('/^[ \t]*--[^\r\n]*(?:\r?\n|$)/m', '', $preflight)),
    ];
} catch (Throwable $e) {
    $checks['audit exception: ' . $e->getMessage()] = false;
}
$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
echo json_encode([
    'suite' => 'INTRA_DEV_NOTIFICATION_SHELL_STATIC',
    'checks' => count($checks),
    'passed' => count($checks) - count($failed),
    'failed' => $failed,
    'php_or_mysql_runtime_verified' => false,
    'http_or_hmac_verified' => false,
    'deployment_verified' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 2);
