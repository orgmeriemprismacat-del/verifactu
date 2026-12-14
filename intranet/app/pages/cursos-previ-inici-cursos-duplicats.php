<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('DUPLICATES_METHOD_NOT_ALLOWED', 405);
    }
    $app = dirname(__DIR__);
    require_once $app . '/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    // This gateway is DEV-only. Never read a production schema on the DEV host.
    if (getenv('SIF_ENV') !== 'development') {
        throw new RuntimeException('DUPLICATES_DEV_REQUIRED', 503);
    }
    require $app . '/inc/comprovarSessio.php';
    if (!($configOk ?? false) || session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('DUPLICATES_SESSION_REQUIRED', 401);
    }
    require_once $app . '/SifAuthenticatedActor.php';
    require_once $app . '/LegacyInvoiceReadAuthorization.php';
    require_once $app . '/CourseDuplicateReader.php';
    require_once $app . '/CourseDuplicateView.php';
    require_once $app . '/IntranetDevHome.php';
    require_once $app . '/IntranetDevAccess.php';
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
    LegacyInvoiceReadAuthorization::assertCanView($user, CourseDuplicateReader::ROUTE);
    $logoutCsrf = $_SESSION['dev_csrf'] ?? null;
    if (!is_string($logoutCsrf) || preg_match('/^[a-f0-9]{64}$/D', $logoutCsrf) !== 1) {
        throw new RuntimeException('DUPLICATES_SESSION_REQUIRED', 401);
    }
    $page = CourseDuplicateReader::pageNumber($_GET['pagina'] ?? '1');
    $canViewStudent = false;
    try {
        LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/mostrar-alumne/');
        $canViewStudent = true;
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 403) throw $error;
    }
    $_SESSION['dev_seen_at'] = time();
    $web = new ConnexioWeb();
    try {
        $web->connectarBD();
        $data = CourseDuplicateReader::read($web, $page);
    } finally {
        $web->desconectarBD();
    }
    $content = CourseDuplicateView::render($data, $page, $canViewStudent);
    $intra = new ConnexioIntranet();
    try {
        $intra->connectarBD();
        $shell = IntranetDevHome::render($intra, $user, '',
            '<input type="hidden" name="csrf" value="' . htmlspecialchars($logoutCsrf, ENT_QUOTES, 'UTF-8') . '">',
            null, ['route'=>CourseDuplicateReader::ROUTE,'content'=>$content]);
    } finally {
        $intra->desconectarBD();
    }
    IntranetDevAccess::renderDuplicatesPortal($shell);
} catch (Throwable $error) {
    $code = (int)$error->getCode();
    $status = in_array($code, [401,403,404,405,503], true) ? $code : 503;
    error_log('INTRA_DUPLICATES_FAILED code=' . $code . ' class=' . get_class($error));
    require_once dirname(__DIR__) . '/IntranetErrorPage.php';
    IntranetErrorPage::render($status, 'duplicates');
}
