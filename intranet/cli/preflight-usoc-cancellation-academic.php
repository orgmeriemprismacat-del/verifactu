<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
require_once dirname(__DIR__).'/SifInternalUsocClient.php';
require_once dirname(__DIR__).'/UsocCourseChangeAcademicRuntime.php';
try {
    $roles=array_values(array_filter(array_map('trim',explode(',',(string)getenv('SIF_USOC_CANCELLATION_ACADEMIC_ROLES')))));
    $checks=UsocCourseChangeAcademicRuntime::createCancellation(new SifInternalUsocClient(),$roles)->inspectSchema();
    echo json_encode(['ok'=>true,'checks'=>$checks,'scope'=>'Schema/configuration only; no SIF call, writes, Moodle withdrawal or deployment approval']),PHP_EOL;
} catch(Throwable $error) {echo json_encode(['ok'=>false,'error'=>'Cancellation academic preflight unavailable','class'=>get_class($error)]),PHP_EOL;exit(1);}
