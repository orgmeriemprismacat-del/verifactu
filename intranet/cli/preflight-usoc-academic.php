<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require_once dirname(__DIR__).'/SifInternalUsocClient.php';
require_once dirname(__DIR__).'/UsocCourseChangeAcademicRuntime.php';
$checks=[]; $error=null;
try {
    $roles=array_filter(array_map('trim',explode(',',(string)getenv('SIF_USOC_COURSE_CHANGE_ACADEMIC_ROLES'))));
    UsocCourseChangeAcademicRuntime::assertAllowed($roles);
    $checks['academic_gate_and_declared_roles']=true;
    $checks+=UsocCourseChangeAcademicRuntime::create(new SifInternalUsocClient())->inspectSchema();
} catch (Throwable $exception) {
    $error='Academic configuration/schema inspection failed ('.get_class($exception).')';
}
$ok=$error===null;
echo json_encode(['ok'=>$ok,'scope'=>'intranet_usoc_academic_schema','checks'=>$checks,'error'=>$error,
    'limits'=>'SELECT-only schema/configuration inspection; does not prove DB write grants, a signed SIF call, a real Moodle operation or deployment approval.'],
    JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
exit($ok?0:1);
