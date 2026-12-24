<?php
require_once __DIR__ . '/../../Intranet.php';
require_once __DIR__ . '/../../Date.php';
require_once __DIR__ . '/../../IntranetSectionAccess.php';
require_once __DIR__ . '/../../inc/comprovarSessio.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    $route = ($_GET['origen'] ?? '') === 'ao' ? '/cursos/fi-cursos/pujar-aules-obertes/' : '/cursos/inici-cursos/generar-fitxer-pujada-alumnes/';
    $user = IntranetSectionAccess::authorize((bool) ($configOk ?? false), $route);
    $id = filter_var($_GET['idInsc'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) throw new RuntimeException('INVALID_ID', 400);
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl($route);
    header('Cache-Control: no-store');
    echo $intranet->modalEditaInscripcio_pujadaAlumnes($id);
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [400,401,403,405], true) ? $e->getCode() : 503);
    echo 'No s’ha pogut carregar la consulta.';
}
