<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCourseStateCommand.php';

$count=0;
function check(bool $ok):void {global $count;if(!$ok)throw new RuntimeException('FAIL case '.($count+1));++$count;}
function rejects(Closure $f,int $code):void {try{$f();}catch(RuntimeException $e){check($e->getCode()===$code);return;}check(false);}
$edition=['any'=>'2026','mes'=>'12','curs'=>'ABC'];
check(IntranetCourseStateManager::edition(array_reverse($edition,true))===$edition);
foreach ([['mes'=>'1'],['mes'=>'13'],['any'=>2026],['curs'=>'../ABC'],['curs'=>''],['extra'=>'x']] as $bad)
    rejects(fn()=>IntranetCourseStateManager::edition(array_replace($edition,$bad)),422);
foreach (['ACTIU>PENDENT','PENDENT>ACTIU','ACTIU>ANUL·LAT','PENDENT>ANUL·LAT'] as $pair){
    [$a,$b]=explode('>',$pair);check(IntranetCourseStateManager::transition($a,$b)===$pair);
}
foreach (['ANUL·LAT>ACTIU','ANUL·LAT>PENDENT','ACTIU>ACTIU','ACTIU>ANUL·LAR','UNKNOWN>ACTIU'] as $pair){
    [$a,$b]=explode('>',$pair);rejects(fn()=>IntranetCourseStateManager::transition($a,$b),409);
}
$plan=['revision'=>str_repeat('a',64),'steps'=>['fence','handoff'],'summary'=>['count'=>3],'manifest'=>[]];
check(IntranetCourseStateManager::checkedPlan($plan)===$plan);
foreach ([['steps'=>[]],['steps'=>['fence','fence']],['steps'=>['BAD']],['revision'=>'bad']] as $bad)
    rejects(fn()=>IntranetCourseStateManager::checkedPlan(array_replace($plan,$bad)),503);
$id=str_repeat('b',32);
check(IntranetCourseStateManager::stepKey($id,'fence')===IntranetCourseStateManager::stepKey($id,'fence'));
check(IntranetCourseStateManager::stepKey($id,'fence')!==IntranetCourseStateManager::stepKey($id,'handoff'));
check(IntranetCourseStateManager::stepKey($id,'fence')!==IntranetCourseStateManager::stepKey(str_repeat('c',32),'fence'));
$server=['REQUEST_METHOD'=>'POST','HTTP_HOST'=>'intranet-dev.prisma.cat','HTTP_ORIGIN'=>'https://intranet-dev.prisma.cat','HTTP_X_REQUESTED_WITH'=>'XMLHttpRequest','HTTP_SEC_FETCH_SITE'=>'same-origin','CONTENT_TYPE'=>'application/json'];
IntranetCourseStateCommand::checkRequest($server);check(true);
foreach ([['REQUEST_METHOD'=>'GET',405],['HTTP_HOST'=>'intranet.prisma.cat',403],['HTTP_ORIGIN'=>'',403],['HTTP_ORIGIN'=>'https://evil.example',403],['HTTP_X_REQUESTED_WITH'=>'',403],['HTTP_SEC_FETCH_SITE'=>'cross-site',403],['CONTENT_TYPE'=>'text/plain',415]] as $bad) {
    $code=$bad[0];unset($bad[0]);rejects(fn()=>IntranetCourseStateCommand::checkRequest(array_replace($server,$bad)),$code);
}
$p=['action'=>'confirm','edition'=>$edition,'operation_id'=>$id,'confirmed'=>true];
check(IntranetCourseStateCommand::parse(json_encode($p))===$p);
foreach ([['confirmed'=>false],['confirmed'=>'true'],['actor'=>'forged'],['operation_id'=>'invalid'],['action'=>'other']] as $bad)
    rejects(fn()=>IntranetCourseStateCommand::parse(json_encode(array_replace($p,$bad))),422);
rejects(fn()=>IntranetCourseStateCommand::parse('{'),422);
rejects(fn()=>IntranetCourseStateCommand::parse(str_repeat('x',8193)),413);
foreach (['resume','status'] as $action){
    $p2=['action'=>$action,'edition'=>$edition,'operation_id'=>$id];
    check(IntranetCourseStateCommand::parse(json_encode($p2))===$p2);
}
echo "$count PASS\n";
