<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {
        header('Allow: GET');
        throw new RuntimeException('METHOD_NOT_ALLOWED',405);
    }
    if (in_array($_SERVER['HTTP_SEC_FETCH_SITE']??'',['cross-site','same-site'],true)) throw new RuntimeException('ORIGIN_NOT_ALLOWED',403);
    $app=dirname(__DIR__,2);
    require_once $app.'/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_REQUIRED',503);
    require $app.'/inc/comprovarSessio.php';
    if (!($configOk??false)||session_status()!==PHP_SESSION_ACTIVE) throw new RuntimeException('SESSION_REQUIRED',401);
    require_once $app.'/SifAuthenticatedActor.php';
    require_once $app.'/LegacyInvoiceReadAuthorization.php';
    $user=SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']??null);
    LegacyInvoiceReadAuthorization::assertCanView($user,'/curs/mostrar-curs/');
    session_write_close();
    require_once $app.'/CourseDetailReader.php';
    require_once $app.'/Intranet.php';
    echo Intranet::mostrarInformacioCursDev($_GET);
} catch(Throwable $e) {
    $code=(int)$e->getCode();
    $status=in_array($code,[401,403,404,405,409,422,503],true)?$code:503;
    http_response_code($status);
    if ($status===503||$status===409) {
        $ref=bin2hex(random_bytes(8));
        error_log('INTRA_COURSE_DETAIL_FAIL ref='.$ref.' stage=REQUEST http='.$status.' class='.get_class($e)
            .' mysql_errno='.($e instanceof mysqli_sql_exception?(int)$e->getCode():0)
            .' source='.basename($e->getFile()).':'.$e->getLine());
        header('X-Intra-Course-Detail-Ref: '.$ref);
    }
    echo '<p role="status">'.match($status){401=>'Sessió requerida',403=>'Sense permís de consulta del curs',404=>'Edició no trobada',409=>'Edició ambigua o inconsistent',422=>'Identitat d’edició no vàlida',default=>'Consulta no disponible'}.'</p>';
}
