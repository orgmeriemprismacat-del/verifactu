<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {header('Allow: GET');throw new RuntimeException('METHOD',405);}
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    foreach (['CourseOutcomeAccess','CourseOutcomeReader','CourseOutcomeWriter','CourseOutcomeView','IntranetDevHome','IntranetDevAccess'] as $class) require_once dirname(__DIR__).'/'.$class.'.php';
    $user=CourseOutcomeAccess::actor((bool)$configOk);
    $write=false;
    try {CourseOutcomeAccess::actor((bool)$configOk,true);$write=CourseOutcomeWriter::enabled();} catch(RuntimeException $e){if($e->getCode()!==403)throw $e;}
    $token=IntranetMutationCsrf::token(CourseOutcomeAccess::SCOPE);
    $logout=$_SESSION['dev_csrf']??null;
    if(!is_string($logout)||!preg_match('/^[a-f0-9]{64}$/D',$logout))throw new RuntimeException('SESSION',401);
    $_SESSION['dev_seen_at']=time();
    session_write_close();
    $options=CourseOutcomeReader::options();
    $searched=isset($_GET['any'])||isset($_GET['mes'])||isset($_GET['hores'])||isset($_GET['estat']);
    $filters=$searched?CourseOutcomeReader::filters($_GET,$options):[];
    $rows=$searched?CourseOutcomeReader::search($filters):[];
    $content=CourseOutcomeView::render($options,$filters,$rows,$write,$token,$searched);
    $db=new ConnexioIntranet();
    try {
        $db->connectarBD();
        $shell=IntranetDevHome::render($db,$user,'','<input type="hidden" name="csrf" value="'.htmlspecialchars($logout,ENT_QUOTES,'UTF-8').'">',null,['route'=>CourseOutcomeAccess::ROUTE,'content'=>$content]);
    } finally {$db->desconectarBD();}
    IntranetDevAccess::renderCourseOutcomePortal($shell);
} catch(Throwable $e) {
    $status=in_array((int)$e->getCode(),[401,403,405,409,422,503],true)?(int)$e->getCode():503;
    http_response_code($status);header('Content-Type: text/plain; charset=utf-8');
    echo match($status){401=>'Sessió requerida.',403=>'No tens permisos.',405=>'Mètode no permès.',409=>'Consulta incompleta o dades inconsistents. Redueix l’abast o revisa les dades.',422=>'Filtres no vàlids.',default=>'Apartat no disponible.'};
}
