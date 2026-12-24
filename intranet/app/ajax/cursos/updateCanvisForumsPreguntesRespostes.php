<?php
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); throw new RuntimeException('METHOD',405); }
    require_once __DIR__.'/../../Intranet.php';
    require_once __DIR__.'/../../IntranetSectionAccess.php';
    require_once __DIR__.'/../../IntranetMutationCsrf.php';
    require_once __DIR__.'/../../inc/comprovarSessio.php';
    $route = '/cursos/fi-cursos/canviar-forums-debat-simple/';
    $user = IntranetSectionAccess::authorize((bool)($configOk??false), $route, IntranetSectionAccess::WRITE);
    IntranetMutationCsrf::assertValid('forums_debat_simple', $_SERVER);
    $idCurs = filter_var($_POST['idCurs']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $idForum = filter_var($_POST['idForum']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$idCurs || !$idForum) throw new RuntimeException('INVALID_ID',422);
    // Bloquejat fins a validar la relació curs-fòrum i les actualitzacions Moodle/WEB.
    if (true) throw new RuntimeException('FORUM_WRITE_DISABLED',503);
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl($route);
    echo $intranet->updateCanvisForumsPreguntesRespostes($idCurs,$idForum);
} catch (Throwable $e) {
    $status = (int)$e->getCode();
    http_response_code(in_array($status,[401,403,405,422,503],true)?$status:503);
    echo 'Error: canvi de fòrum no disponible o no autoritzat.';
}
