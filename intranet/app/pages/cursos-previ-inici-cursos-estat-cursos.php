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
        throw new RuntimeException('COURSE_STATUS_METHOD_NOT_ALLOWED', 405);
    }
    $app = dirname(__DIR__);
    require_once $app . '/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    // This gateway is DEV-only. Never read a production schema on the DEV host.
    if (getenv('SIF_ENV') !== 'development') {
        throw new RuntimeException('COURSE_STATUS_DEV_REQUIRED', 503);
    }
    require $app . '/inc/comprovarSessio.php';
    if (!($configOk ?? false) || session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('COURSE_STATUS_SESSION_REQUIRED', 401);
    }
    require_once $app . '/SifAuthenticatedActor.php';
    require_once $app . '/LegacyInvoiceReadAuthorization.php';
    require_once $app . '/CourseStatusReader.php';
    require_once $app . '/CourseStatusView.php';
    require_once $app . '/IntranetDevHome.php';
    require_once $app . '/IntranetDevAccess.php';
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
    LegacyInvoiceReadAuthorization::assertCanView($user, CourseStatusReader::ROUTE);
    $logoutCsrf = $_SESSION['dev_csrf'] ?? null;
    if (!is_string($logoutCsrf) || preg_match('/^[a-f0-9]{64}$/D', $logoutCsrf) !== 1) {
        throw new RuntimeException('COURSE_STATUS_SESSION_REQUIRED', 401);
    }
    $_SESSION['dev_seen_at'] = time();
    $web = new ConnexioWeb();
    try {
        $web->connectarBD();
        $data = CourseStatusReader::read($web->connexio, $_GET);
    } finally {
        $web->desconectarBD();
    }
    $content = CourseStatusView::render($data);
    $intra = new ConnexioIntranet();
    try {
        $intra->connectarBD();
        $shell = IntranetDevHome::render($intra, $user, '',
            '<input type="hidden" name="csrf" value="' . htmlspecialchars($logoutCsrf, ENT_QUOTES, 'UTF-8') . '">',
            null, ['route'=>CourseStatusReader::ROUTE,'content'=>$content]);
    } finally {
        $intra->desconectarBD();
    }
    IntranetDevAccess::renderCourseStatusPortal($shell);
} catch (Throwable $error) {
    $code = (int)$error->getCode();
    $status = in_array($code, [401,403,404,405,503], true) ? $code : 503;
    error_log('INTRA_COURSE_STATUS_FAILED code=' . $code . ' class=' . get_class($error));
    require_once dirname(__DIR__) . '/IntranetErrorPage.php';
    IntranetErrorPage::render($status, 'course-status');
}
