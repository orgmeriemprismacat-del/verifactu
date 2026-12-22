<?php
// Consulta de certificats: només lectura, sense enviaments.
declare(strict_types=1);
require_once __DIR__ . '/../../Intranet.php';
require_once __DIR__ . '/../../Date.php';
require_once __DIR__ . '/../../IntranetSectionAccess.php';
require_once __DIR__ . '/../../inc/comprovarSessio.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new RuntimeException('METHOD', 405);
    $user = IntranetSectionAccess::authorize((bool) ($configOk ?? false), '/cursos/fi-cursos/correu-comunicat-certificat/');
    $intranet = new Intranet(serialize($user));
    $any = $_GET['any'] ?? null;
    if (!is_string($any) || trim($any) === '' || strlen($any) > 80) throw new RuntimeException('INPUT', 422);
    $mes = $_GET['mes'] ?? null;
    if (!is_string($mes) || trim($mes) === '' || strlen($mes) > 80) throw new RuntimeException('INPUT', 422);
    $curs = $_GET['curs'] ?? null;
    if (!is_string($curs) || trim($curs) === '' || strlen($curs) > 80) throw new RuntimeException('INPUT', 422);
    $aula = $_GET['aula'] ?? null;
    if (!is_string($aula) || trim($aula) === '' || strlen($aula) > 80) throw new RuntimeException('INPUT', 422);
    echo $intranet->mostrarTable_Alumnes_EnviarCertficat_Curs($any, $mes, $curs, $aula);
} catch (Throwable $error) {
    http_response_code(in_array($error->getCode(), [401,403,405,422], true) ? $error->getCode() : 503);
    echo "No s’ha pogut completar la consulta.";
}
