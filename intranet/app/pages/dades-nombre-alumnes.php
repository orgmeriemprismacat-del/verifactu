<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { header('Allow: GET'); throw new RuntimeException('METHOD',405); }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__).'/StudentCountAccess.php';
    require_once dirname(__DIR__).'/StudentCountReader.php';
    require_once dirname(__DIR__).'/StudentCountView.php';
    require_once dirname(__DIR__).'/IntranetDevHome.php';
    require_once dirname(__DIR__).'/IntranetDevAccess.php';
    $user=StudentCountAccess::actor((bool)$configOk);
    $csrf=$_SESSION['dev_csrf'] ?? null;
    if (!is_string($csrf) || !preg_match('/^[a-f0-9]{64}$/D',$csrf)) throw new RuntimeException('SESSION',401);
    $_SESSION['dev_seen_at']=time();
    session_write_close();
    $options=StudentCountReader::options();
    $year=$options['default']; $month='tots'; $result='';
    if (isset($_GET['any']) || isset($_GET['mes'])) {
        [$year,$month]=StudentCountReader::filters($_GET['any']??null,$_GET['mes']??null,$options);
        $result=StudentCountView::results(StudentCountReader::compare($year,$month));
    }
    $content=StudentCountView::form($options,$year,$month,$result);
    $db=new ConnexioIntranet();
    try {
        $db->connectarBD();
        $shell=IntranetDevHome::render($db,$user,'','<input type="hidden" name="csrf" value="'.htmlspecialchars($csrf,ENT_QUOTES,'UTF-8').'">',null,['route'=>StudentCountAccess::ROUTE,'content'=>$content]);
    } finally { $db->desconectarBD(); }
    IntranetDevAccess::renderStudentCountPortal($shell);
} catch (Throwable $e) {
    $status=in_array((int)$e->getCode(),[401,403,405,409,422,503],true)?(int)$e->getCode():503;
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo match($status){401=>'Sessió requerida.',403=>'No tens permisos.',405=>'Mètode no permès.',409=>'Comprovació incompleta; revisa les dades o redueix l’abast.',422=>'Filtres no vàlids.',default=>'Consulta no disponible.'};
}
