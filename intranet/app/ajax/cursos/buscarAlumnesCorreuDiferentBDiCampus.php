<?php
require_once __DIR__ . '/../../Intranet.php';
require_once __DIR__ . '/../../Date.php';
require_once __DIR__ . '/../../IntranetSectionAccess.php';
require_once __DIR__ . '/../../inc/comprovarSessio.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    $user = IntranetSectionAccess::authorize((bool) ($configOk ?? false), '/cursos/inici-cursos/comprovar-correus-diferents/');
    foreach (['any', 'mes', 'orderBy', 'asc'] as $key) {
        if (!isset($_GET[$key]) || !is_string($_GET[$key])) throw new RuntimeException('INVALID_FILTER', 400);
    }
    if (!preg_match('/^[0-9]{4}$/D', $_GET['any']) || !in_array($_GET['asc'], ['0','1'], true)) throw new RuntimeException('INVALID_FILTER', 400);
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl('/cursos/inici-cursos/comprovar-correus-diferents/');
    echo $intranet->mostrarTable_Alumnes_CorreuDiferentBDCampus((int) $_GET['any'], $_GET['mes'], $_GET['orderBy'], (int) $_GET['asc']);
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [400,401,403,405], true) ? $e->getCode() : 503);
    echo 'No s’ha pogut carregar la consulta.';
}
