<?php
declare(strict_types=1);

/**
 * Static deployment contract for the new Intranet payment-link sidebar route.
 * Does not perform database writes or access a live customer link.
 * Usage: php intranet/tests/test-payment-link-menu-integration.php
 */
$root = dirname(__DIR__);
$read = static function (string $relative) use ($root): string {
    $path = $root . '/' . $relative;
    if (!is_file($path) || is_link($path) || !is_readable($path)) {
        throw new RuntimeException('MISSING_FILE: ' . $relative);
    }
    return (string) file_get_contents($path);
};
$home = $read('app/IntranetDevHome.php');
$access = $read('app/IntranetDevAccess.php');
$auth = $read('app/IntranetPaymentLinkAuthorization.php');
$privatePage = $read('app/pages/facturacio-sif-bloquejar-enllac.php');
$gateway = $read('public/facturacio-sif-bloquejar-enllac.php');
$boundary = $read('app/IntranetPublicBoundary.php');
$htaccess = $read('public/.htaccess');
$layoutCss = $read('public/css/intra-dev-access.css');
require_once $root . '/app/IntranetPublicBoundary.php';
$gatewayFile = $root . '/public/facturacio-sif-bloquejar-enllac.php';
$httpRequest = [
    'HTTP_HOST' => 'intranet-dev.prisma.cat',
    'SCRIPT_FILENAME' => $gatewayFile,
    'DOCUMENT_ROOT' => $root . '/public',
    'HTTPS' => 'on',
    'REQUEST_URI' => '/facturacio/gestio-pagaments/anullar-enllac-pagament/',
];
$ajax = $read('app/ajax/facturacio/sifBloquejarEnllacPagament.php');
$js = $read('public/js/sif-payment-link-admin.js');
$css = $read('public/css/sif-payment-link-admin.css');

$assertions = [
    'menu has exact route' => str_contains($home, "if (\$a['URL'] === '/facturacio-sif-bloquejar-enllac.php')"),
    'menu points to physical gateway' => str_contains($home, "is_file(\$file) && !is_link(\$file)"),
    'menu links to its nested canonical location' => str_contains($home, "private const PAYMENT_LINK_ADMIN_PATH = '/facturacio/gestio-pagaments/anullar-enllac-pagament/'")
        && str_contains($home, "? self::PAYMENT_LINK_ADMIN_PATH : null;"),
    'nested menu is expanded and current' => str_contains($home, "str_contains(\$children, 'aria-current=\"page\"')")
        && str_contains($home, "' aria-current=\"page\"'"),
    'rewrite target shares existing protected gateway' => str_contains($htaccess,
        'RewriteRule ^facturacio/gestio-pagaments/anullar-enllac-pagament/?$ facturacio-sif-bloquejar-enllac.php [END,QSA]'),
    'public boundary recognizes nested route' => str_contains($boundary, "case 'facturacio-sif-bloquejar-enllac.php':")
        && IntranetPublicBoundary::inspect($httpRequest, $gatewayFile) === null,
    'public boundary denies other origin' => IntranetPublicBoundary::inspect(
        array_replace($httpRequest, ['HTTP_HOST' => 'intranet.prisma.cat']), $gatewayFile) === 'HOST_ONLY',
    'public boundary denies similar sibling' => IntranetPublicBoundary::inspect(
        array_replace($httpRequest, ['REQUEST_URI' => '/facturacio/gestio-pagaments/enviar-enllac/']), $gatewayFile) === 'PATH_ONLY',
    'legacy PHP link still supported' => IntranetPublicBoundary::inspect(
        array_replace($httpRequest, ['REQUEST_URI' => '/facturacio-sif-bloquejar-enllac.php']), $gatewayFile) === null,
    'active link styling' => str_contains($layoutCss, '.sidebar .nav-link[aria-current="page"]'),
    'shared shell routes authorized page' => str_contains($home, "INTRA_DEV_AUTHORIZED_PAGE_NOT_VISIBLE"),
    'shared shell assets loaded' => str_contains($access, '/css/sif-payment-link-admin.css')
        && str_contains($access, '/js/sif-payment-link-admin.js'),
    'private gateway boundary' => str_contains($gateway, 'IntranetPublicBoundary::enforce(__FILE__)'),
    'page uses current DB ACL' => str_contains($privatePage, 'IntranetPaymentLinkAuthorization::open()'),
    'page uses shared shell' => str_contains($privatePage, 'IntranetDevHome::render(')
        && str_contains($privatePage, 'renderPaymentLinkAdminPortal('),
    'page preserves existing debt controls' => str_contains($privatePage, 'id="preview-debt"')
        && str_contains($privatePage, 'id="cancel-new-link"'),
    'legacy payment link feature flag absent on main page' => !str_contains($privatePage, "getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED')"),
    'exact route ACL read' => str_contains($auth, 'SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats'),
    'AJAX rechecks ACL' => str_contains($ajax, 'IntranetPaymentLinkAuthorization::open()'),
    'AJAX rechecks CSRF' => str_contains($ajax, 'hash_equals($csrfSession, $csrfHeader)'),
    'JS preflight matches both identifiers' => str_contains($js, 'preview_original_course_link')
        && str_contains($js, 'idpag: data.idpag'),
    'CSS scoped' => str_contains($css, '#payment-link-admin'),
];
$failed = array_keys(array_filter($assertions, static fn (bool $pass): bool => !$pass));
echo json_encode([
    'suite' => 'INTRA_DEV_PAYMENT_LINK_MENU_STATIC',
    'checked' => count($assertions),
    'passed' => count($assertions) - count($failed),
    'failed' => $failed,
    'database_checked' => false,
    'http_checked' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
exit($failed === [] ? 0 : 2);
