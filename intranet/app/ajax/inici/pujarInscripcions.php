<?php
// Operacions de pujada: mantenir bloquejades fins a validació DEV.
require_once __DIR__ . '/../../Intranet.php';
require_once __DIR__ . '/../../Date.php';
require_once __DIR__ . '/../../IntranetSectionAccess.php';
require_once __DIR__ . '/../../IntranetMutationCsrf.php';
require_once __DIR__ . '/../../inc/comprovarSessio.php';
try {
    $route = ($_POST['origen'] ?? '') === 'ao' ? '/cursos/fi-cursos/pujar-aules-obertes/' : '/cursos/inici-cursos/generar-fitxer-pujada-alumnes/';
    $user = IntranetSectionAccess::authorize((bool) ($configOk ?? false), $route, IntranetSectionAccess::WRITE);
    IntranetMutationCsrf::assertValid($route === '/cursos/fi-cursos/pujar-aules-obertes/' ? 'pujada_ao' : 'pujada_alumnes', $_SERVER);
    header('Cache-Control: no-store');
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl($route);
    $v = [];
    foreach (['usuari', 'any', 'mes', 'curs', 'aula', 'fitxer', 'nom', 'cognoms', 'email', 'poblacio'] as $key) {
        if (!isset($_POST[$key]) || !is_string($_POST[$key]) || strlen($_POST[$key]) > 512) throw new RuntimeException('INVALID_INPUT', 400);
        $v[$key] = $_POST[$key];
    }
    if (true) throw new RuntimeException('PUJADA_WRITE_DISABLED', 503);
    if (($_SESSION['pujada_fitxers'][$v['fitxer']] ?? null) !== $route) throw new RuntimeException('FILE_DENIED', 403);
    echo $intranet->pujar_Inscripcions(...array_values($v));
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [400,401,403,405,503], true) ? $e->getCode() : 503);
    echo 'Error: no s’ha pogut completar l’operació.';
}
