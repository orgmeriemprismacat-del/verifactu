<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

$stage = 'METHOD';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('DUPLICATES_METHOD_NOT_ALLOWED', 405);
    }
    $stage = 'RUNTIME';
    $app = dirname(__DIR__);
    require_once $app . '/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    // This gateway is DEV-only. Never read a production schema on the DEV host.
    if (getenv('SIF_ENV') !== 'development') {
        throw new RuntimeException('DUPLICATES_DEV_REQUIRED', 503);
    }
    $stage = 'SESSION_BOOTSTRAP';
    require $app . '/inc/comprovarSessio.php';
    if (!($configOk ?? false) || session_status() !== PHP_SESSION_ACTIVE) {
        // The shared bootstrap distinguishes expired credentials from an unavailable DB.
        $sessionStage = $intraSessionStage ?? '';
        if (is_string($sessionStage) && preg_match('/^SESSION_[A-Z_]{1,60}$/D', $sessionStage) === 1) {
            $stage = $sessionStage;
        }
        $status = ($intraSessionFailureStatus ?? 503) === 401 ? 401 : 503;
        throw new RuntimeException('DUPLICATES_SESSION_UNAVAILABLE', $status,
            ($intraSessionError ?? null) instanceof Throwable ? $intraSessionError : null);
    }
    $stage = 'DEPENDENCIES';
    require_once $app . '/SifAuthenticatedActor.php';
    require_once $app . '/LegacyInvoiceReadAuthorization.php';
    require_once $app . '/CourseDuplicateReader.php';
    require_once $app . '/CourseDuplicateView.php';
    require_once $app . '/IntranetDevHome.php';
    require_once $app . '/IntranetDevAccess.php';
    $stage = 'ACTOR';
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
    $stage = 'PAGE_ACL';
    LegacyInvoiceReadAuthorization::assertCanView($user, CourseDuplicateReader::ROUTE);
    $stage = 'SESSION_CSRF';
    $logoutCsrf = $_SESSION['dev_csrf'] ?? null;
    if (!is_string($logoutCsrf) || preg_match('/^[a-f0-9]{64}$/D', $logoutCsrf) !== 1) {
        throw new RuntimeException('DUPLICATES_SESSION_REQUIRED', 401);
    }
    $stage = 'PAGINATION';
    $page = CourseDuplicateReader::pageNumber($_GET['pagina'] ?? '1');
    $stage = 'STUDENT_ACL';
    $canViewStudent = false;
    try {
        LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/mostrar-alumne/');
        $canViewStudent = true;
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 403) throw $error;
    }
    $_SESSION['dev_seen_at'] = time();
    $stage = 'WEB_CONNECTION';
    $web = new ConnexioWeb();
    try {
        $web->connectarBD();
        $stage = 'WEB_READ';
        $data = CourseDuplicateReader::read($web, $page);
    } finally {
        $web->desconectarBD();
    }
    $stage = 'VIEW';
    $content = CourseDuplicateView::render($data, $page, $canViewStudent);
    $stage = 'INTRA_CONNECTION';
    $intra = new ConnexioIntranet();
    try {
        $intra->connectarBD();
        $stage = 'SHELL';
        $shell = IntranetDevHome::render($intra, $user, '',
            '<input type="hidden" name="csrf" value="' . htmlspecialchars($logoutCsrf, ENT_QUOTES, 'UTF-8') . '">',
            null, ['route'=>CourseDuplicateReader::ROUTE,'content'=>$content]);
    } finally {
        $intra->desconectarBD();
    }
    $stage = 'DOCUMENT';
    IntranetDevAccess::renderDuplicatesPortal($shell);
} catch (Throwable $error) {
    $code = (int)$error->getCode();
    $status = in_array($code, [401,403,404,405,503], true) ? $code : 503;
    $reference = bin2hex(random_bytes(8));
    $cause = $error->getPrevious() ?? $error;
    // Do not log request parameters, credentials, query text, learner data or exception messages.
    error_log('INTRA_DUPLICATES_FAILED ref=' . $reference . ' stage=' . $stage
        . ' http=' . $status . ' code=' . $code . ' class=' . get_class($cause)
        . ($cause instanceof mysqli_sql_exception ? ' mysql_errno=' . (int)$cause->getCode() : ''));
    require_once dirname(__DIR__) . '/IntranetErrorPage.php';
    IntranetErrorPage::render($status, 'duplicates', $reference);
}
