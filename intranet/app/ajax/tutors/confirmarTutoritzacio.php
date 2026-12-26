<?php
// Adaptador preparat; les escriptures continuen bloquejades fins a validació.
require_once __DIR__ . '/../../Intranet.php';
require_once __DIR__ . '/../../Date.php';
require_once __DIR__ . '/../../IntranetSectionAccess.php';
require_once __DIR__ . '/../../IntranetMutationCsrf.php';
require_once __DIR__ . '/../../inc/comprovarSessio.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    $route = '/tutors/confirmacio-tutoritzacio/';
    $user = IntranetSectionAccess::authorize((bool) ($configOk ?? false), $route, IntranetSectionAccess::WRITE);
    IntranetMutationCsrf::assertValid('tutors_confirmacio', $_SERVER);
    $values = [];
    foreach (['any', 'mes', 'codiCurs', 'aula'] as $key) {
        if (!isset($_POST[$key]) || !is_string($_POST[$key]) || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $_POST[$key])) throw new RuntimeException('INVALID_INPUT', 400);
        $values[$key] = $_POST[$key];
    }
    // No retirar fins a validar identificadors, actualitzacions i correus a DEV.
    if (true) throw new RuntimeException('TUTORS_WRITE_DISABLED', 503);
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl($route);
    echo $intranet->updCursos_Tutors_ConfirmacioTutoritzacio($values['any'], $values['mes'], $values['codiCurs'], $values['aula']);
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [400,401,403,405,503], true) ? $e->getCode() : 503);
    echo 'No s’ha pogut completar l’operació de tutorització.';
}
