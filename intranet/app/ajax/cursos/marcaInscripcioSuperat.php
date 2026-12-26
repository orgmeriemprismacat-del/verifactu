<?php
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); throw new RuntimeException('METHOD',405); }
    require dirname(__DIR__,2).'/inc/comprovarSessio.php';
    foreach (['IntranetSectionAccess','IntranetMutationCsrf','LegacyInvoiceMutationAuthorization','CourseOutcomeWriter'] as $class) require_once dirname(__DIR__,2).'/'.$class.'.php';
    IntranetSectionAccess::authorize((bool)($configOk??false), '/cursos/fi-cursos/curs-superat-no-superat-curs-aula/', IntranetSectionAccess::WRITE);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid('course_outcome_curs_aula',$_SERVER);
    $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($id===false) throw new RuntimeException('ID',422);
    // Bloqueig explícit fins a validar el flux a DEV.
    if (true) throw new RuntimeException('PENDING_VALIDATION',503);
    $input=$_POST;
    $input['estat']='no-superat';
    $filters=CourseOutcomeReader::filters($input,CourseOutcomeReader::options());
    CourseOutcomeWriter::apply($id,$filters);
    echo 'OK';
} catch (Throwable $e) {
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[401,403,405,409,422,503],true)?$status:503);
    echo 'Error: operació no disponible o no autoritzada.';
}
