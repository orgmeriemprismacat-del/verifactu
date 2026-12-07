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
$csrfPolicy = $read('app/IntranetPaymentLinkCsrf.php');
$failurePolicy = $read('app/IntranetPaymentLinkFailure.php');
$service = $read('app/SifPaymentLinkAdminService.php');
$js = $read('public/js/sif-payment-link-admin.js');
$css = $read('public/css/sif-payment-link-admin.css');

$assertions = [
    'menu has exact route' => str_contains($home, "if (\$a['URL'] === '/facturacio-sif-bloquejar-enllac.php')"),
    'menu points to physical gateway' => str_contains($home, "is_file(\$file) && !is_link(\$file)"),
    'menu links to nested Facturacio path' => str_contains($home, "private const PAYMENT_LINK_ADMIN_PATH = '/facturacio/gestio-pagaments/anullar-enllac-pagament/'")
        && str_contains($home, "? self::PAYMENT_LINK_ADMIN_PATH : null;"),
    'menu groups open on active subpage' => str_contains($home, "str_contains(\$children, 'aria-current=\"page\"')")
        && str_contains($home, "' aria-current=\"page\"'"),
    'Apache rewrite uses protected gateway' => str_contains($htaccess,
        'RewriteRule ^facturacio/gestio-pagaments/anullar-enllac-pagament/?$ facturacio-sif-bloquejar-enllac.php [END,QSA]'),
    'boundary accepts only the nested DEV route' => str_contains($boundary, "case 'facturacio-sif-bloquejar-enllac.php':")
        && IntranetPublicBoundary::inspect($httpRequest, $gatewayFile) === null,
    'boundary rejects other host' => IntranetPublicBoundary::inspect(
        array_replace($httpRequest, ['HTTP_HOST' => 'intranet.prisma.cat']), $gatewayFile) === 'HOST_ONLY',
    'boundary rejects unrelated sibling' => IntranetPublicBoundary::inspect(
        array_replace($httpRequest, ['REQUEST_URI' => '/facturacio/gestio-pagaments/enviar-enllac/']), $gatewayFile) === 'PATH_ONLY',
    'old URL continues available' => IntranetPublicBoundary::inspect(
        array_replace($httpRequest, ['REQUEST_URI' => '/facturacio-sif-bloquejar-enllac.php']), $gatewayFile) === null,
    'active sidebar link has style' => str_contains($layoutCss, '.sidebar .nav-link[aria-current="page"]'),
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
    'AJAX rechecks CSRF after session and origin' => str_contains($ajax, 'IntranetPaymentLinkCsrf::rejectionReason(')
        && strpos($ajax, 'IntranetPaymentLinkAuthorization::assertSameOrigin()')
            < strpos($ajax, 'IntranetPaymentLinkCsrf::rejectionReason(')
        && strpos($ajax, 'IntranetPaymentLinkCsrf::rejectionReason(')
            < strpos($ajax, 'new SifPaymentLinkAdminService()'),
    'CSRF is issued from same session policy' => str_contains($privatePage, 'IntranetPaymentLinkCsrf::issue()')
        && str_contains($csrfPolicy, "public const SESSION_KEY = 'csrf_sif_link_admin'"),
    'dual transport with strict matching' => str_contains($js, 'csrf_token: csrf')
        && str_contains($js, "'X-CSRF-Token': csrf")
        && str_contains($ajax, 'IntranetPaymentLinkCsrf::BODY_KEY')
        && str_contains($csrfPolicy, 'hash_equals($expected, $header)')
        && str_contains($csrfPolicy, 'hash_equals($expected, $body)'),
    'CSRF errors are distinguishable with no automatic mutation retry' =>
        str_contains($ajax, "INTRA_PAYMENT_LINK_CSRF_DENIED reason=")
        && str_contains($js, "INTRA_PAYMENT_LINK_CSRF_INVALID")
        && str_contains($js, 'Never silently retry a fiscal action.'),
    'JS preflight matches both identifiers' => str_contains($js, 'preview_original_course_link')
        && str_contains($js, 'idpag: data.idpag'),
    'red errors match the Intranet look' => str_contains($css, '.payment-link-status[data-state="error"]')
        && str_contains($css, 'background:#fff0ee')
        && str_contains($css, 'color:#942f27'),
    'success alerts stay green and information blue' =>
        str_contains($css, '.payment-link-status[data-state="success"]')
        && str_contains($css, '.payment-link-status[data-state="info"]'),
    'all status messages use safe text and explicit status' =>
        str_contains($js, "node.textContent = message;")
        && str_contains($js, "node.dataset.state = state;")
        && str_contains($js, "state === 'error' ? 'alert' : 'status'")
        && !str_contains($js, 'previewText.textContent =')
        && !str_contains($js, 'resultText.textContent ='),
    '503 is not always a SIF outage' =>
        str_contains($ajax, 'INTRA_PAYMENT_LINK_ACTION_FAILURE ref=')
        && str_contains($ajax, 'IntranetPaymentLinkFailure::publicMessage(')
        && str_contains($failurePolicy, "'INTRANET_RUNTIME_UNAVAILABLE'")
        && !str_contains($js, "'El servei SIF no està disponible.'"),
    'upstream SIF status trace and 503 propagation' =>
        str_contains($service, 'INTRA_PAYMENT_LINK_SIF_PREVIEW_REJECTED http=')
        && str_contains($service, 'INTRA_PAYMENT_LINK_SIF_BLOCK_REJECTED http=')
        && str_contains($service, '$http >= 500 ? 503 : 409'),
    'unsafe 503 diagnostics never shown by browser' =>
        str_contains($js, 'const safeReference =')
        && str_contains($js, 'Comprova l’estat abans de repetir l’operació.'),
    'CSS scoped' => str_contains($css, '#payment-link-admin'),
    'PrisMa card headers and bodies' => substr_count($privatePage, 'class="card card-blau mt-5') === 2
        && substr_count($privatePage, 'class="card-body px-2 px-md-4 py-3 w-100"') === 2
        && str_contains($privatePage, 'class="titol-apartat'),
    'PrisMa form controls and buttons' => substr_count($privatePage, 'class="form-control"') === 4
        && substr_count($privatePage, 'class="boto-blau px-4 py-2"') === 6,
    'historical forms CSS loaded only for permitted modules' => str_contains($access,
        "(\$accessManager || \$paymentLinkAdmin) ? '<link rel=\"stylesheet\" href=\"/css/forms.min.css?v='"),
    'page-scoped brand CSS and responsive layout' => str_contains($css, '#content-page #payment-link-admin')
        && str_contains($css, 'var(--blauPrisma')
        && str_contains($css, '@media(max-width:700px)'),
    'existing ID and workflow contract remains intact' => !array_diff([
        'payment-link-admin', 'payment-link-admin-form', 'id_insc', 'idpag', 'reason_code',
        'preview-link', 'preview-result', 'confirm-link', 'block-link', 'block-result',
        'debt-original-title', 'preview-debt', 'debt-preview-result', 'confirm-debt',
        'prepare-debt', 'debt-prepare-result', 'withdrawn-link-publish-area',
        'confirm-publication', 'publish-debt-link', 'published-debt-url',
        'cancel-new-link-title', 'cancel-new-link-uuid', 'confirm-cancel-new-link',
        'cancel-new-link', 'cancel-new-link-result',
    ], (static function (string $html): array {
        preg_match_all('/\\bid="([^"]+)"/', $html, $matches);
        return $matches[1] ?? [];
    })($privatePage)),
    'unique HTML IDs' => (static function (string $html): bool {
        preg_match_all('/\\bid="([^"]+)"/', $html, $matches);
        return count($matches[1] ?? []) === count(array_unique($matches[1] ?? []));
    })($privatePage),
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
