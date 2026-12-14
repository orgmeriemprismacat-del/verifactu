<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') { header('Allow: GET'); throw new RuntimeException('METHOD',405); }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__).'/CourseClosingRead.php';
    CourseClosingRead::authorize((bool)($configOk??false));
    session_write_close();
    $data=match($closingOperation) {
        'container'=>CourseClosingRead::courses($_GET,false),
        'table'=>CourseClosingRead::courses($_GET,true),
        'preview'=>CourseClosingRead::preview($_GET),
        default=>throw new RuntimeException('INVALID_OPERATION',404)
    };
    echo json_encode(['ok'=>true,'data'=>$data],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
} catch(Throwable $e) {
    $status=in_array((int)$e->getCode(),[401,403,404,405,422],true)?(int)$e->getCode():503;
    http_response_code($status);
    error_log('COM007_READ_FAILED class='.get_class($e).' code='.$e->getCode());
    echo json_encode(['ok'=>false,'error'=>match($status){401=>'Sessió caducada',403=>'Accés denegat',404=>'Edició no trobada o ambigua',405=>'Mètode no permès',422=>'Paràmetres no vàlids',default=>'Consulta temporalment no disponible'}]);
}
