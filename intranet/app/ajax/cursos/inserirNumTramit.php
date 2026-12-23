<?php
require_once __DIR__ . '/../../Intranet.php';
require_once __DIR__ . '/../../Date.php';
require_once __DIR__ . '/../../IntranetSectionAccess.php';
require_once __DIR__ . '/../../IntranetMutationCsrf.php';
require_once __DIR__ . '/../../inc/comprovarSessio.php';
header('Content-Type: application/json; charset=utf-8');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    $route = '/cursos/afegir-edicions/';
    $user = IntranetSectionAccess::authorize((bool) ($configOk ?? false), $route, IntranetSectionAccess::WRITE);
    IntranetMutationCsrf::assertValid('cursos_edicions', $_SERVER);
    // Mode transitori: no activar fins a validar CSRF, lot i motors de taula a DEV.
    if (true) throw new RuntimeException('WRITE_PENDING_VALIDATION', 503);
    $values = [];
    foreach (['dataRes', 'numTramit'] as $key) {
        if (!isset($_POST[$key]) || !is_string($_POST[$key]) || strlen($_POST[$key]) > 4096) throw new RuntimeException('INVALID_INPUT', 400);
        $values[$key] = $_POST[$key];
    }
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl($route);
    $intranet->inserirNumTramit($values['dataRes'], $values['numTramit']);
    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [400,401,403,405,503], true) ? $e->getCode() : 503);
    echo json_encode(['ok' => false, 'error' => 'OPERATION_FAILED']);
}
