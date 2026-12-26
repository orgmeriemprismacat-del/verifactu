<?php
require_once __DIR__ . '/../../Intranet.php';
require_once __DIR__ . '/../../Date.php';
require_once __DIR__ . '/../../IntranetSectionAccess.php';
require_once __DIR__ . '/../../inc/comprovarSessio.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    $user = IntranetSectionAccess::authorize((bool) ($configOk ?? false), '/cursos/fi-cursos/curs-superat-no-superat-curs-aula/');
    foreach (['any', 'mes', 'curs', 'aula'] as $key) {
        if (!isset($_GET[$key]) || !is_string($_GET[$key]) || strlen($_GET[$key]) > 80) throw new RuntimeException('INVALID_FILTER', 400);
    }
    if (!preg_match('/^[0-9]{4}$/D', $_GET['any'])) throw new RuntimeException('INVALID_FILTER', 400);
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl('/cursos/fi-cursos/curs-superat-no-superat-curs-aula/');
    echo $intranet->mostrarTable_Alumnes_EnviarMsgCursSuperat_Curs_aula($_GET['any'], $_GET['mes'], $_GET['curs'], $_GET['aula']);
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [400,401,403,405], true) ? $e->getCode() : 503);
    echo 'No s’ha pogut carregar la consulta.';
}
