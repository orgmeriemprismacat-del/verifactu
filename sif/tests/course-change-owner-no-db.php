<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeOwner as Owner;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeOwner.php';
$n=0;
$check=static function(bool $ok) use (&$n):void {
    if (!$ok) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
foreach (['NEW','RECOVER','ACADEMIC','CLOSE_WEB','FINISH_MOODLE','ACK_ACADEMIC','RESUME_ACADEMIC','COMPLETE_NOTICE','OTHER'] as $mode) {
    foreach ([false,true] as $event) foreach ([false,true] as $anchor) {
        $expected=($mode==='NEW'&&!$event&&!$anchor)||(in_array($mode,['RECOVER','ACADEMIC','CLOSE_WEB','FINISH_MOODLE','ACK_ACADEMIC','RESUME_ACADEMIC','COMPLETE_NOTICE'],true)&&$event&&$anchor);
        try { Owner::assertDisposition($mode,$event,$anchor);$accepted=true; }
        catch (DomainException) { $accepted=false; }
        $check($accepted===$expected);
    }
}
$plan=Owner::lockPlan(12,11);
$check($plan===Owner::lockPlan(11,12));
$check(count($plan)===6);
$check($plan[0]===['sif','SIF.CURS.'.substr(hash('sha256','11'),0,40)]);
$check($plan[1]===['sif','SIF.CURS.'.substr(hash('sha256','12'),0,40)]);
$check($plan[2]===['sif','sif:uc014:course:11']);
$check($plan[3]===['sif','sif:uc014:course:12']);
$check($plan[4]===['web','intra-cancel-2008:11']);
$check($plan[5]===['web','intra-cancel-2008:12']);
foreach ([[0,12],[11,-1],[11,11],[11,2147483648]] as [$o,$d]) {
    try { Owner::lockPlan($o,$d);$accepted=true; } catch (DomainException) { $accepted=false; }
    $check(!$accepted);
}
$before=['status'=>'PROJECTION_PENDING','projection'=>['operation'=>str_repeat('a',64),'rows'=>[11,12]],
    'event'=>'11111111-1111-4111-8111-111111111111','approval_scope'=>['approval_sha256'=>str_repeat('b',64)],
    'surplus_case_id'=>null];
$ack=['status'=>'MONETARY_ACKNOWLEDGED','operation'=>$before['projection']['operation'],'surplus_case_id'=>null];
$after=array_replace($before,['status'=>'MONETARY_ACKNOWLEDGED']);
$rejectRecovery=static function(array $b,array $a,array $f) use ($check):void {
    try { Owner::assertProjectionRecovery($b,$a,$f); }
    catch (DomainException) { $check(true);return; }
    throw new RuntimeException('Unsafe projection recovery accepted');
};
Owner::assertProjectionRecovery($before,$ack,$after);$check(true);
foreach (['status'=>'PROJECTION_PENDING','operation'=>str_repeat('c',64),'surplus_case_id'=>'different'] as $field=>$value) {
    $changed=$ack;$changed[$field]=$value;$rejectRecovery($before,$changed,$after);
}
foreach (['status'=>'PROJECTION_PENDING','event'=>'different','projection'=>['operation'=>$ack['operation'],'rows'=>[12,11]],
    'approval_scope'=>['approval_sha256'=>str_repeat('c',64)],'surplus_case_id'=>'different'] as $field=>$value) {
    $changed=$after;$changed[$field]=$value;$rejectRecovery($before,$ack,$changed);
}
$changed=$ack;unset($changed['surplus_case_id']);$rejectRecovery($before,$changed,$after);
$changed=$after;unset($changed['surplus_case_id']);$rejectRecovery($before,$ack,$changed);
$changed=$before;$changed['status']='MONETARY_ACKNOWLEDGED';$rejectRecovery($changed,$ack,$after);
$case='22222222-2222-4222-8222-222222222222';
$before['surplus_case_id']=$ack['surplus_case_id']=$after['surplus_case_id']=$case;
Owner::assertProjectionRecovery($before,$ack,$after);$check(true);
$changed=$after;$changed['surplus_case_id']=null;$rejectRecovery($before,$ack,$changed);
$resumeExpected=[
    'ECONOMIC_PENDING'=>['PAID_DESTINATION_STAGED'=>'ACADEMIC'],
    'ACADEMIC_PENDING'=>['PAID_DESTINATION_STAGED'=>'CLOSE_WEB','PAID_MOODLE_PENDING'=>'FINISH_MOODLE',
        'PAID_MOODLE_ACKNOWLEDGED'=>'ACK_ACADEMIC'],
    'COMMUNICATION_PENDING'=>['PAID_MOODLE_ACKNOWLEDGED'=>'ACK_ACADEMIC','COMPLETE'=>'ACK_ACADEMIC'],
];
foreach (['ECONOMIC_PENDING','ACADEMIC_PENDING','COMMUNICATION_PENDING','COMPLETED','FISCAL_PENDING',null] as $status) {
    foreach (['PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','PAID_PREPARED','COMPLETE',null] as $phase) {
        try { $actual=Owner::resumeMode($status,$phase); } catch (DomainException) { $actual=null; }
        $check($actual===(is_string($status)&&is_string($phase)?($resumeExpected[$status][$phase]??null):null));
    }
}
$check(Owner::needsProjection(['status'=>'PROJECTION_PENDING'])===true);
foreach (['ACADEMIC_PENDING','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','COMMUNICATION_PENDING'] as $status)
    $check(Owner::needsProjection(['status'=>$status])===false);
foreach (['MONETARY_ACKNOWLEDGED','COMPLETED','NEW','REVIEW','PAID_PREPARED',null,[],true] as $status) {
    try { Owner::needsProjection(['status'=>$status]);$accepted=true; }
    catch (DomainException) { $accepted=false; }
    $check(!$accepted);
}
try { Owner::needsProjection([]);$accepted=true; }
catch (DomainException) { $accepted=false; }
$check(!$accepted);
echo "PASS $n course-change owner assertions\n";
