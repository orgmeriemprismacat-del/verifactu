<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeAcademicHandoff as Handoff;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeAcademicHandoff.php';
$scope=['origin'=>11,'destination'=>12,'origin_idpag'=>101,'destination_idpag'=>102,
    'approval_sha256'=>str_repeat('a',64),'new_effect'=>false];
$partition=['reserve_parts'=>[]];
$plan=['kind'=>'TRANSFER','operation'=>str_repeat('b',64),'sha256'=>str_repeat('c',64),'rows'=>[
    ['enrollment_id'=>11,'idpag'=>101,'before_cents'=>5000,'after_cents'=>0],
    ['enrollment_id'=>12,'idpag'=>102,'before_cents'=>0,'after_cents'=>5000]]];
$journal=['plan'=>$plan,'acknowledged'=>true,'events'=>[
    11=>'11111111-1111-4111-8111-111111111111',12=>'22222222-2222-4222-8222-222222222222'],
    'ack_events'=>[11=>'33333333-3333-4333-8333-333333333333',12=>'44444444-4444-4444-8444-444444444444']];
$verified=['status'=>'MONETARY_ACKNOWLEDGED','approval_scope'=>$scope,'projection'=>$plan,'surplus_case_id'=>null];
$actual=[11=>['idpag'=>101,'before_cents'=>0],12=>['idpag'=>102,'before_cents'=>5000]];
$held=[11=>[],12=>[]];
$n=0;
$check=static function(bool $ok) use (&$n):void {
    if (!$ok) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
$reject=static function(callable $fn) use ($check):void {
    try { $fn(); } catch (DomainException|JsonException) { $check(true);return; }
    throw new RuntimeException('Unsafe academic handoff accepted');
};
$details=Handoff::checkpoint($partition,$verified,$journal,$actual,$held,$scope);
$check($details===['approval_sha256'=>$scope['approval_sha256'],'projection_operation'=>$plan['operation'],
    'projection_sha256'=>$plan['sha256'],'ack_events'=>$journal['ack_events']]);
$check(Handoff::checkpoint($partition,$verified,$journal,array_reverse($actual,true),array_reverse($held,true),$scope)===$details);
$phase=['PHASE'=>'ECONOMIC','RESULT'=>'ACKNOWLEDGED','ACTOR_ID'=>'secretaria',
    'DETAILS_JSON'=>json_encode(array_reverse($details,true),JSON_THROW_ON_ERROR)];
Handoff::assertCheckpoint($phase,$details,'secretaria');$check(true);
foreach (['status'=>'PROJECTION_PENDING','approval_scope'=>[],'projection'=>[],'surplus_case_id'=>'case'] as $k=>$v) {
    $b=$verified;$b[$k]=$v;$reject(fn()=>Handoff::checkpoint($partition,$b,$journal,$actual,$held,$scope));
}
$reject(fn()=>Handoff::checkpoint(['reserve_parts'=>['lot'=>100]],$verified,$journal,$actual,$held,$scope));
$reject(fn()=>Handoff::checkpoint($partition,$verified,null,$actual,$held,$scope));
foreach (['acknowledged'=>false,'ack_events'=>[],'events'=>[],'plan'=>[]] as $k=>$v) {
    $b=$journal;$b[$k]=$v;$reject(fn()=>Handoff::checkpoint($partition,$verified,$b,$actual,$held,$scope));
}
$b=$journal;$b['ack_events'][12]=$b['ack_events'][11];$reject(fn()=>Handoff::checkpoint($partition,$verified,$b,$actual,$held,$scope));
$b=$journal;$b['ack_events'][11]=$b['events'][11];$reject(fn()=>Handoff::checkpoint($partition,$verified,$b,$actual,$held,$scope));
foreach ([11,12] as $id) {
    foreach (['idpag'=>103,'before_cents'=>1] as $k=>$v) {
        $b=$actual;$b[$id][$k]=$v;$reject(fn()=>Handoff::checkpoint($partition,$verified,$journal,$b,$held,$scope));
    }
    $b=$held;$b[$id]=['lot'=>100];$reject(fn()=>Handoff::checkpoint($partition,$verified,$journal,$actual,$b,$scope));
}
$b=$actual;unset($b[12]);$reject(fn()=>Handoff::checkpoint($partition,$verified,$journal,$b,$held,$scope));
$b=$held;unset($b[11]);$reject(fn()=>Handoff::checkpoint($partition,$verified,$journal,$actual,$b,$scope));
$b=$scope;$b['new_effect']=true;$v=$verified;$v['approval_scope']=$b;
$reject(fn()=>Handoff::checkpoint($partition,$v,$journal,$actual,$held,$b));
foreach (['PHASE'=>'FISCAL','RESULT'=>'PENDING','ACTOR_ID'=>'other','DETAILS_JSON'=>'{'] as $k=>$v) {
    $b=$phase;$b[$k]=$v;$reject(fn()=>Handoff::assertCheckpoint($b,$details,'secretaria'));
}
foreach (['approval_sha256'=>str_repeat('d',64),'projection_operation'=>str_repeat('d',64),
    'projection_sha256'=>str_repeat('d',64),'ack_events'=>[]] as $k=>$v) {
    $b=$details;$b[$k]=$v;$p=$phase;$p['DETAILS_JSON']=json_encode($b,JSON_THROW_ON_ERROR);
    $reject(fn()=>Handoff::assertCheckpoint($p,$details,'secretaria'));
}
echo "PASS $n academic handoff assertions\n";
