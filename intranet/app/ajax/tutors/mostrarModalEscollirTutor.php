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
    if (!isset($_GET['codiCurs']) || !is_string($_GET['codiCurs'])) throw new RuntimeException('INVALID_FILTER', 400);
    $codiCurs = $_GET['codiCurs'];
    if (!isset($_GET['idCurs']) || !is_string($_GET['idCurs'])) throw new RuntimeException('INVALID_FILTER', 400);
    $idCurs = $_GET['idCurs'];
    if (!isset($_GET['aula']) || !is_string($_GET['aula'])) throw new RuntimeException('INVALID_FILTER', 400);
    $aula = $_GET['aula'];
    if (!isset($_GET['idCuho']) || !is_string($_GET['idCuho'])) throw new RuntimeException('INVALID_FILTER', 400);
    $idCuho = $_GET['idCuho'];
    echo $intranet->mostrarModal_PreviIniciCursos_PropostaTutoritzacio($codiCurs, $idCurs, $aula, $idCuho, $any, $mes);
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [400,401,403,405], true) ? $e->getCode() : 503);
    echo 'No s’ha pogut completar la consulta.';
}
