<?php
require_once __DIR__ . '/../../Intranet.php';
require_once __DIR__ . '/../../IntranetSectionAccess.php';
require_once __DIR__ . '/../../inc/comprovarSessio.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    $user = IntranetSectionAccess::authorize((bool) ($configOk ?? false), '/tutors/proposta-tutoritzacio/');
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl('/tutors/proposta-tutoritzacio/');
    if (!isset($_GET['any']) || !is_string($_GET['any'])) throw new RuntimeException('INVALID_FILTER', 400);
    $any = $_GET['any'];
    if (!isset($_GET['mes']) || !is_string($_GET['mes'])) throw new RuntimeException('INVALID_FILTER', 400);
    $mes = $_GET['mes'];
    if (!isset($_GET['orderBy']) || !is_string($_GET['orderBy'])) throw new RuntimeException('INVALID_FILTER', 400);
    $orderBy = $_GET['orderBy'];
    if (!isset($_GET['asc']) || !is_string($_GET['asc'])) throw new RuntimeException('INVALID_FILTER', 400);
    $asc = $_GET['asc'];
    echo $intranet->mostrarCursos_PreviIniciCursos_PropostaTutoritzacio($any, $mes, $orderBy, $asc);
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [400,401,403,405], true) ? $e->getCode() : 503);
    echo 'No s’ha pogut completar la consulta.';
}
