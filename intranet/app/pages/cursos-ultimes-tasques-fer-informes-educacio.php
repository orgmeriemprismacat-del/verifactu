<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
$method=$_SERVER['REQUEST_METHOD']??''; $post=$method==='POST';
try {
    if (!in_array($method,['GET','POST'],true)) { header('Allow: GET, POST'); throw new RuntimeException('EDUCATION_METHOD_DENIED',405); }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__).'/IntranetEducationReportsAccess.php';
    require_once dirname(__DIR__).'/IntranetEducationReports.php';
    $user=IntranetEducationReportsAccess::user((bool)($configOk??false));
    IntranetEducationReportsAccess::authorize($user,$post);
    if ($post) {
        IntranetEducationReportsAccess::assertMutation();
        if (strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''),2)[0]))!=='application/json') throw new RuntimeException('EDUCATION_CONTENT_TYPE_INVALID',422);
        $raw=file_get_contents('php://input',false,null,0,8193);
        if (!is_string($raw)||strlen($raw)>8192) throw new RuntimeException('EDUCATION_BODY_INVALID',422);
        try { $body=json_decode($raw,true,8,JSON_THROW_ON_ERROR); } catch (JsonException) { throw new RuntimeException('EDUCATION_BODY_INVALID',422); }
        if (!is_array($body)||count($body)!==2||!in_array($body['action']??null,['mark_generated','confirm'],true)) throw new RuntimeException('EDUCATION_ACTION_INVALID',422);
        $key=IntranetEducationReports::key($body['key']??null);
        [$actor]=SifAuthenticatedActor::fromUser($user);
        session_write_close();
        if ($body['action']==='mark_generated') IntranetEducationReports::markGenerated($key);
        else { require_once dirname(__DIR__).'/IntranetEducationReportsWriter.php'; IntranetEducationReportsWriter::confirm($key); }
        error_log('CUR-026 '.json_encode(['actor'=>$actor,'action'=>$body['action'],'scope'=>$key,'result'=>'OK'],JSON_INVALID_UTF8_SUBSTITUTE));
        header('Content-Type: application/json; charset=utf-8'); echo '{"ok":true}'; exit;
    }
    require_once dirname(__DIR__).'/IntranetEducationReportsView.php';
    require_once dirname(__DIR__).'/IntranetDevHome.php';
    require_once dirname(__DIR__).'/IntranetDevAccess.php';
    $page=$_GET['pagina']??'1';
    if (!is_string($page)||preg_match('/^[1-9][0-9]{0,4}$/D',$page)!==1||(int)$page>10000) throw new RuntimeException('EDUCATION_PAGE_INVALID',422);
    $write=IntranetEducationReportsAccess::enabled();
    if ($write) {
        try { IntranetEducationReportsAccess::authorize($user,true); }
        catch (RuntimeException $error) { if ((int)$error->getCode()!==403) throw $error; $write=false; }
    }
    $csrf=IntranetEducationReportsAccess::csrf(); $logout=$_SESSION['dev_csrf']??null;
    if (!is_string($logout)||preg_match('/^[a-f0-9]{64}$/D',$logout)!==1) throw new RuntimeException('EDUCATION_SESSION_REQUIRED',401);
    $_SESSION['dev_seen_at']=time();
    $content=IntranetEducationReportsView::render(IntranetEducationReports::page((int)$page),(int)$page,$write,$csrf);
    $db=new ConnexioIntranet();
    try {
        $db->connectarBD();
        $shell=IntranetDevHome::render($db,$user,'','<input type="hidden" name="csrf" value="'.htmlspecialchars($logout,ENT_QUOTES,'UTF-8').'">',null,
            ['route'=>IntranetEducationReportsAccess::ROUTE,'content'=>$content]);
    } finally { $db->desconectarBD(); }
    IntranetDevAccess::renderEducationReportsPortal($shell);
} catch (Throwable $e) {
    $code=(int)$e->getCode(); $status=in_array($code,[401,403,405,409,422,503],true)?$code:503;
    error_log('CUR-026 failed status='.$status.' class='.get_class($e));
    if ($post) {
        http_response_code($status); header('Content-Type: application/json; charset=utf-8');
        $message=match($status) {401=>'Sessió caducada.',403=>'Acció no autoritzada.',409=>'Dades modificades o inconsistents; revisa el curs.',422=>'Petició no vàlida.',default=>'Operació no disponible; revisa configuració i servei.'};
        echo json_encode(['ok'=>false,'message'=>$message],JSON_THROW_ON_ERROR); exit;
    }
    require_once dirname(__DIR__).'/IntranetErrorPage.php';
    IntranetErrorPage::render($status===422?404:$status);
}
