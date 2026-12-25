<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$stage = 'REQUEST';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('COURSE_STATUS_METHOD_NOT_ALLOWED', 405);
    }
    if (in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site', 'same-site'], true)) {
        throw new RuntimeException('ORIGIN_NOT_ALLOWED', 403);
    }
    $stage = 'SESSION';
    $app = dirname(__DIR__, 2);
    require_once $app . '/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    if (getenv('SIF_ENV') !== 'development') throw new RuntimeException('COURSE_STATUS_DEV_REQUIRED', 503);
    require $app . '/inc/comprovarSessio.php';
    if (!($configOk ?? false) || session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('COURSE_STATUS_SESSION_REQUIRED', 401);
    }
    require_once $app . '/SifAuthenticatedActor.php';
    require_once $app . '/LegacyInvoiceReadAuthorization.php';
    require_once $app . '/CourseStatusReader.php';
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
    LegacyInvoiceReadAuthorization::assertCanView($user, CourseStatusReader::ROUTE);
    $stage = 'FILTER';
    $action = $_GET['action'] ?? 'rows';
    $format = $_GET['format'] ?? 'html';
    if (!in_array($action, ['rows','options'], true) || !in_array($format, ['html','json'], true)
        || array_diff(array_keys($_GET), ['action','format','any','mes','orderBy','asc']) !== []) {
        throw new RuntimeException('COURSE_STATUS_FILTER_INVALID', 422);
    }
    if ($action === 'rows') {
        [$year,$month,$order,$asc] = CourseStatusReader::filters(
            $_GET['any'] ?? null, $_GET['mes'] ?? null, $_GET['orderBy'] ?? 'codi', $_GET['asc'] ?? '1');
    }
    session_write_close();
    $stage = 'WEB_CONNECT';
    $web = new ConnexioWeb();
    try {
        $web->connectarBD();
        $stage = $action === 'options' ? 'WEB_OPTIONS' : 'WEB_CENSUS';
        if ($action === 'options') {
            $data = CourseStatusReader::options($web);
        } else {
            $rows = CourseStatusReader::read($web,$year,$month,$order,$asc);
            $data = ['rows'=>$rows,'any'=>$year,'mes'=>$month,'orderBy'=>$order,'asc'=>$asc,
                'counts_source'=>CourseStatusReader::SOURCE,'financially_authoritative'=>false];
        }
    } finally {
        $web->desconectarBD();
    }
    $stage = 'RESPONSE';
    if ($action === 'options' || $format === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>true]+$data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo CourseStatusReader::render($rows,$year,$month,$order,$asc);
    }
} catch (Throwable $error) {
    $status = in_array($error->getCode(), [401,403,405,422,503], true) ? $error->getCode() : 503;
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    $reference = bin2hex(random_bytes(8));
    header('X-Course-Status-Reference: ' . $reference);
    error_log('INTRA_COURSE_STATUS_READ_FAILED ref=' . $reference . ' stage=' . $stage . ' http=' . $status . ' code=' . (int)$error->getCode() . ' class=' . get_class($error));
    echo json_encode(['ok'=>false,'reference'=>$reference,'error'=>match ($status) {
        401=>'SESSION_REQUIRED',403=>'READ_FORBIDDEN',405=>'METHOD_NOT_ALLOWED',
        422=>'INVALID_FILTER',default=>'READ_UNAVAILABLE',
    }]);
}
