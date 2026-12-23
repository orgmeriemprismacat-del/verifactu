<?php
// Recuperació del controlador original. No habilitar fins a validar a DEV.
require_once __DIR__ . '/../../Intranet.php';
require_once __DIR__ . '/../../Date.php';
require_once __DIR__ . '/../../IntranetSectionAccess.php';
require_once __DIR__ . '/../../IntranetMutationCsrf.php';
require_once __DIR__ . '/../../inc/comprovarSessio.php';
try {
    $route = '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents-tots/';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    $user = IntranetSectionAccess::authorize((bool) ($configOk ?? false), $route, IntranetSectionAccess::WRITE);
    IntranetMutationCsrf::assertValid('avis_inici_tots', $_SERVER);
    $values = [];
    foreach (['dniTutor', 'any', 'mes', 'curs', 'dataMaxim', 'hourDataMaxim'] as $key) {
        if (!isset($_POST[$key]) || !is_string($_POST[$key])) throw new RuntimeException('INVALID_INPUT', 400);
        $values[$key] = $_POST[$key];
    }
    if (isset($values['idInsc']) && !preg_match('/^[1-9][0-9]*$/D', $values['idInsc'])) throw new RuntimeException('INVALID_ID', 400);
    // Bloqueig transitori: manca validació funcional i dels destinataris.
    if (true) throw new RuntimeException('AVIS_WRITE_DISABLED', 503);
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl($route);
    echo $intranet->sendMsgTutorAvisCursosPendentsTots($values['dniTutor'], $values['any'], $values['mes'], $values['curs'], $values['dataMaxim'], $values['hourDataMaxim']);
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [400,401,403,405,503], true) ? $e->getCode() : 503);
    echo 'Operació pendent de validació o no autoritzada.';
}
