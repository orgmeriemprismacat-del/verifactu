<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');throw new RuntimeException('METHOD',405);}
    require dirname(__DIR__,2).'/inc/comprovarSessio.php';
    foreach(['CourseOutcomeAccess','CourseOutcomeReader','CourseOutcomeWriter','LegacyInvoiceMutationAuthorization'] as $class) require_once dirname(__DIR__,2).'/'.$class.'.php';
    $user=CourseOutcomeAccess::actor((bool)$configOk,true);
    [$actor]=SifAuthenticatedActor::fromUser($user);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid(CourseOutcomeAccess::SCOPE,$_SERVER);
    $action=$_POST['action']??null;
    if (in_array($action,['send-student','send-tutor-passed','send-tutor-failed'],true)) throw new RuntimeException('MAIL_DISABLED',503);
    if ($action!=='change') throw new RuntimeException('ACTION',422);
    $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($id===false) throw new RuntimeException('ID',422);
    $filters=CourseOutcomeReader::filters($_POST,CourseOutcomeReader::options());
    CourseOutcomeWriter::apply($id,$filters,$actor);
    echo json_encode(['ok'=>true,'status'=>'UPDATED'],JSON_THROW_ON_ERROR);
} catch(Throwable $e) {
    $status=in_array((int)$e->getCode(),[401,403,405,409,422,503],true)?(int)$e->getCode():503;
    http_response_code($status);
    echo json_encode(['ok'=>false,'error'=>match($status){401=>'SESSION',403=>'ACCESS',405=>'METHOD',409=>'STALE_OR_GRADE',422=>'INVALID',default=>'UNAVAILABLE'}],JSON_THROW_ON_ERROR);
}
