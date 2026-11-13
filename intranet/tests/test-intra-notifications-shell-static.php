<?php
declare(strict_types=1);

/**
 * Offline contract for role-based notifications through the INTRA DEV dispatcher.
 * Run: php intranet/tests/test-intra-notifications-shell-static.php
 * No live MySQL, login, HTTP or HMAC activity is asserted.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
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
    $rewrite = $read('public/.htaccess');
    $gateway = $read('public/notificacions.php');
    $ajaxGateway = $read('public/ajax/notificacions.php');
    $page = $read('app/pages/notificacions.php');
    $api = $read('app/ajax/notificacions.php');
    $sync = $read('app/ajax/syncSifNotificacions.php');
    $syncApp = $read('app/SifIncidentSyncApplication.php');
    $resolver = $read('app/NotificationAudienceResolver.php');
    $producer = $read('app/IntranetErrorNotificationProducer.php');
    $menu = $read('app/ajax/menu.php');
    $home = $read('app/IntranetDevHome.php');
    $access = $read('app/IntranetDevAccess.php');
    $env = $read('app/IntranetRuntimeEnvironment.php');
    $js = $read('public/js/notificacions.js');
    $css = $read('public/css/notificacions.css');
    $ddl = $read('database/migrations/2026_11_11_000001_add_notifications_menu_dev.sql');
    $preflight = $read('database/diagnostics/2026_11_11_intra_notifications_cutover_readonly.sql');

    $checks = [
        'clean URL rewritten through INTRA index' => str_contains(
            $rewrite, 'RewriteRule ^notificacions/?$ index.php?vista=notificacions [END,QSA]'
        ),
        'index login accepts clean path' => str_contains($access, "self::BASE_PATH . 'notificacions/'"),
        'public PHP gateway redirects' => str_contains($gateway, "'Location: /notificacions/'")
            && str_contains($gateway, 'IntranetPublicBoundary::enforce(__FILE__)'),
        'public AJAX boundary' => str_contains($ajaxGateway, 'IntranetPublicBoundary::enforce(__FILE__)'),
        'private view is fragment only' => str_contains($page, 'final class IntranetNotificationsView')
            && !str_contains($page, 'session_start(')
            && !str_contains($page, '<!doctype html>'),
        'view dispatched through existing shell' => str_contains($home, "elseif (\$view === 'notificacions')")
            && str_contains($home, 'IntranetNotificationsView::render()'),
        'view gate reads exact apartats route' => str_contains(
            $home, "LegacyInvoiceReadAuthorization::assertCanView(\$user, '/notificacions/')"
        ),
        'view requires visible section' => str_contains($home, 'INTRA_NOTIFICATIONS_SECTION_FORBIDDEN'),
        'menu reads current section roles' => str_contains($home, 'LegacyMenuRoleVisibility::apartatPredicate'),
        'menu links only to clean route' => str_contains($home, 'href="/notificacions/"'),
        'AJAX menu supports clean route' => str_contains($menu, "'/notificacions/' => '/notificacions/'"),
        'inbox API uses clean apartats route' => str_contains(
            $api, "LegacyInvoiceReadAuthorization::assertCanView(\$user, '/notificacions/')"
        ),
        'inbox API binds recipient identity' => str_contains($api, 'WHERE USUARI = ?')
            && str_contains($api, '$userId'),
        'inbox API no normalized origin role gate' => !str_contains($api, 'allowedOriginsForUser(')
            && !str_contains($api, 'INTRA_NOTIFICACIONS_SIF_ROLS'),
        'sync recipients from section ACL' => str_contains($syncApp, 'usersAllowedByApartat($db)'),
        'sync recipients use current legacy roles' => str_contains($resolver, 'COALESCE(u.ROLS')
            && str_contains($resolver, 'ROLS_VISUALITZAR'),
        'sync recipients bound by role ID exact match' => str_contains($resolver, "CONCAT('|', CAST(r.ID AS CHAR), '|')"),
        'manual sync requires read section ACL' => str_contains(
            $sync, "LegacyInvoiceReadAuthorization::assertCanView(\$user, '/notificacions/')"
        ),
        'manual sync requires edit section ACL' => str_contains($sync, 'assertCanManageApartat($db, $user)')
            && str_contains($resolver, 'ROLS_EDITAR'),
        'WEB/INTRA publisher may use same section audience' => str_contains(
            $producer, 'publishForNotificationSection('
        ) && str_contains($producer, 'usersAllowedByApartat($db)'),
        'no new SMTP transport' => !str_contains($producer, 'sendMessage(')
            && !str_contains($producer, 'PHPMailer'),
        'safe actors in both AJAX endpoints' => str_contains($api, 'SifAuthenticatedActor::fromSerializedSession')
            && str_contains($sync, 'SifAuthenticatedActor::fromSerializedSession')
            && !str_contains($api, 'unserialize(')
            && !str_contains($sync, 'unserialize('),
        'notification inbox OFF by default' => str_contains($home, 'INTRA_NOTIFICACIONS_ENABLED')
            && str_contains($api, 'INTRA_NOTIFICACIONS_ENABLED'),
        'bell badge and unread count present' => str_contains($home, 'data-notificacions-badge')
            && str_contains($js, 'data-notificacions-badge'),
        'portal uses scoped styles and scripts' => str_contains($access, '/css/notificacions.css')
            && str_contains($access, '/js/notificacions.js')
            && str_contains($css, '.intra-notifications-'),
        'portal CSP same-origin fetch' => str_contains($access, "connect-src 'self'"),
        'POST uses CSRF and same-origin credentials' => str_contains($api, 'hash_equals($expected, $received)')
            && str_contains($js, 'X-CSRF-Token')
            && str_contains($js, 'credentials: "same-origin"'),
        'JS never renders notification HTML unsafely' => str_contains($js, 'textContent')
            && !str_contains($js, 'innerHTML'),
        'private runtime allows opt-in only' => str_contains($env, "'INTRA_NOTIFICACIONS_ENABLED'"),
        'menu migration uses clean route not PHP path' => str_contains($ddl, "'/notificacions/'")
            && !str_contains($ddl, "'/notificacions.php'"),
        'menu migration chooses existing role' => str_contains($ddl, "@notif_initial_role_name := 'Meriem'")
            && str_contains($ddl, '@notif_legacy_members'),
        'menu migration refuses duplicates' => str_contains($ddl, 'NOT EXISTS')
            && str_contains($ddl, '@notif_preflight_ok=1'),
        'menu migration does not create roles or tables' => !preg_match(
            '/^[ \t]*CREATE\s+TABLE|^[ \t]*INSERT\s+INTO\s+rols/im',
            $ddl
        ),
        'read-only preflight includes source version' => str_contains($preflight, 'ORIGEN_UPDATED_AT')
            && !preg_match('/\b(?:INSERT|UPDATE|DELETE|DROP|ALTER|CREATE)\s+(?:INTO|TABLE|FROM)\b/i',
                preg_replace('/^[ \t]*--[^\r\n]*(?:\r?\n|$)/m', '', $preflight)),
    ];
} catch (Throwable $e) {
    $checks['audit exception: ' . $e->getMessage()] = false;
}
$failed = array_keys(array_filter($checks, static fn(bool $ok): bool => !$ok));
echo json_encode([
    'suite' => 'INTRA_DEV_NOTIFICATION_ROLE_ROUTE_STATIC',
    'checked' => count($checks),
    'passed' => count($checks)-count($failed),
    'failed' => $failed,
    'php_mysql_http_hmac_verified' => false,
    'deployment_verified' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 2);
