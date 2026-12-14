<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') { header('Allow: GET'); throw new RuntimeException('METHOD',405); }
    if (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && !in_array($_SERVER['HTTP_SEC_FETCH_SITE'],['same-origin','none'],true)) throw new RuntimeException('ORIGIN',403);
    $app=dirname(__DIR__,2);
    require $app.'/inc/comprovarSessio.php';
    require_once $app.'/StudentCountAccess.php';
    require_once $app.'/StudentCountReader.php';
    require_once $app.'/StudentCountView.php';
    StudentCountAccess::actor((bool)$configOk);
    session_write_close();
    [$year,$month]=StudentCountReader::filters($_GET['any']??null,$_GET['mes']??null,StudentCountReader::options());
    echo StudentCountView::results(StudentCountReader::compare($year,$month));
} catch (Throwable $e) {
    $status=in_array((int)$e->getCode(),[401,403,405,409,422,503],true)?(int)$e->getCode():503;
    http_response_code($status);
    echo match($status){401=>'Sessió requerida.',403=>'No tens permisos.',405=>'Mètode no permès.',409=>'Comprovació incompleta; revisa les dades o redueix l’abast.',422=>'Filtres no vàlids.',default=>'Consulta no disponible.'};
}
