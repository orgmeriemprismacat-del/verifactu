<?php
// Controlador recuperat de la intranet original. Enviament desactivat fins a validació.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); throw new RuntimeException('METHOD',405); }
    require_once __DIR__.'/../../Intranet.php';
    require_once __DIR__.'/../../Date.php';
    require_once __DIR__.'/../../IntranetSectionAccess.php';
    require_once __DIR__.'/../../IntranetMutationCsrf.php';
    require_once __DIR__.'/../../inc/comprovarSessio.php';
    $route = '/cursos/fi-cursos/curs-superat-no-superat-curs-aula/';
    $user = IntranetSectionAccess::authorize((bool)($configOk??false), $route, IntranetSectionAccess::WRITE);
    IntranetMutationCsrf::assertValid('course_outcome_curs_aula', $_SERVER);
    $id = filter_var($_POST['idInsc']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($id === false) throw new RuntimeException('INVALID_ID',422);
    $date = $_POST['data'] ?? null;
    if (!is_string($date) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$date,$m) || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) throw new RuntimeException('INVALID_DATE',422);
    // No enviar correus ni modificar registres abans de validar els destinataris i l'estat acadèmic.
    if (true) throw new RuntimeException('AVIS_WRITE_DISABLED',503);
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl($route);
    $result = $intranet->sendMsgAvisTutorCursNoSuperat($id,$date);
    if ($result === false) throw new RuntimeException('SMTP_NOT_CONFIRMED',503);
    echo $result;
} catch (Throwable $e) {
    $status = (int)$e->getCode();
    http_response_code(in_array($status,[401,403,405,422,503],true)?$status:503);
    echo 'Error: enviament no disponible o no autoritzat.';
}
