<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {
        header('Allow: GET'); throw new RuntimeException('Mètode no disponible',405);
    }
    $app=dirname(__DIR__);
    require_once $app.'/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    if (getenv('SIF_ENV')!=='development' || getenv('INTRA_COURSE_DETAIL_DEV')!=='1') {
        throw new RuntimeException('Consulta no disponible',404);
    }
    require $app.'/inc/comprovarSessio.php';
    if (!($configOk??false) || session_status()!==PHP_SESSION_ACTIVE) throw new RuntimeException('Sessió requerida',401);
    require_once $app.'/SifAuthenticatedActor.php';
    require_once $app.'/LegacyInvoiceReadAuthorization.php';
    require_once $app.'/IntranetCourseDetailReader.php';
    require_once $app.'/LegacyConnexioWeb.php';
    require_once $app.'/IntranetDevHome.php';
    require_once $app.'/IntranetDevAccess.php';
    $user=SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']??null);
    LegacyInvoiceReadAuthorization::assertCanView($user,IntranetCourseDetailReader::ROUTE);
    $csrf=$_SESSION['dev_csrf']??null;
    if (!is_string($csrf) || preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1) throw new RuntimeException('Sessió requerida',401);
    $_SESSION['dev_seen_at']=time();
    $code=$_GET['codi']??'';
    $row=null;
    if ($code!=='') {
        IntranetCourseDetailReader::parts($code);
        $web=new LegacyConnexioWeb();
        try {
            $web->connectarBD();
            if ($web->nomBD!=='web_dev') throw new RuntimeException('WEB no disponible',503);
            $row=IntranetCourseDetailReader::read($web,$code);
        } finally { if ($web->connexio instanceof mysqli) $web->desconectarBD(); }
    }
    $intra=new ConnexioIntranet();
    try {
        $intra->connectarBD();
        $shell=IntranetDevHome::render($intra,$user,'','<input type="hidden" name="csrf" value="'.htmlspecialchars($csrf,ENT_QUOTES,'UTF-8').'">',
            null,['route'=>IntranetCourseDetailReader::ROUTE,'content'=>IntranetCourseDetailReader::render($row,$code)]);
    } finally { $intra->desconectarBD(); }
    IntranetDevAccess::renderCourseDetailPortal($shell);
} catch (Throwable $error) {
    $status=(int)$error->getCode();
    if ($status===422) $status=404;
    if (!in_array($status,[401,403,404,405,503],true)) $status=503;
    error_log('INTRA_COURSE_DETAIL_FAILED class='.get_class($error).' status='.$status);
    require_once dirname(__DIR__).'/IntranetErrorPage.php';
    IntranetErrorPage::render($status,'course-detail');
}
