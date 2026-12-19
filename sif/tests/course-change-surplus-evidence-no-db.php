<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeSurplusEvidence as Evidence;
use Prisma\Sif\Service\TransitionalCourseChangeAcademicHandoff as Handoff;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeSurplusEvidence.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeAcademicHandoff.php';
$a=['event'=>'11111111-1111-4111-8111-111111111111','case_id'=>'22222222-2222-4222-8222-222222222222',
    'actor'=>'secretaria','origin'=>11,'destination'=>12];
$l='33333333-3333-4333-8333-333333333333';
$m='44444444-4444-4444-8444-444444444444';
$p=['reserve_parts'=>[$l=>600,$m=>400],'decision'=>true];
$display=['origin'=>'Canvi de curs','enrollment_ids'=>[11],'destination_enrollment_id'=>12,'kept_at_origin_cents'=>0];
$row=['case_id'=>$a['case_id'],'origin_key'=>hash('sha256','CANVI:'.$a['event'],true),'input_hash'=>str_repeat('x',32),
    'display_json'=>json_encode($display,JSON_THROW_ON_ERROR),'state'=>'DECISION_REQUIRED','version'=>'1',
    'requested_cents'=>'1000','reserved_cents'=>'1000','confirmed_cents'=>'0','authorized_cents'=>'0'];
$lots=[['enrollment_id'=>'11','lot_uuid'=>$m,'reserved_cents'=>'400'],['enrollment_id'=>'11','lot_uuid'=>$l,'reserved_cents'=>'600']];
$history=[['version'=>'1','actor_id'=>'secretaria','action_name'=>'decision','reason'=>'','allocation_json'=>null]];
$n=0;
$check=static function(bool $ok) use (&$n):void {if (!$ok) throw new RuntimeException('Assertion '.($n+1));++$n;};
$reject=static function(callable $fn) use ($check):void {try {$fn();} catch (DomainException|JsonException) {$check(true);return;} throw new RuntimeException('Unsafe surplus accepted');};
$read=static fn(array $r,array $ls,array $h,array $part)=>Evidence::validate($a,$part,'secretaria',11,12,$r,$ls,$h);
$proof=$read($row,$lots,$history,$p);
$check($proof['lots']===$p['reserve_parts']&&$proof['reserved_cents']===1000);
$check($proof===$read($row,array_reverse($lots),$history,$p));
$check(Evidence::digest($proof)===Evidence::digest(array_reverse($proof,true)));
foreach (['case_id'=>$l,'origin_key'=>str_repeat('z',32),'input_hash'=>'bad','version'=>'2','state'=>'PARTIAL',
    'requested_cents'=>'999','reserved_cents'=>'999','confirmed_cents'=>'1','authorized_cents'=>'1000'] as $k=>$v) {
    $b=$row;$b[$k]=$v;$reject(fn()=>$read($b,$lots,$history,$p));
}
foreach (['origin'=>'Baixa','enrollment_ids'=>[12],'destination_enrollment_id'=>13,'kept_at_origin_cents'=>1] as $k=>$v) {
    $d=$display;$d[$k]=$v;$b=$row;$b['display_json']=json_encode($d,JSON_THROW_ON_ERROR);$reject(fn()=>$read($b,$lots,$history,$p));
}
foreach (['enrollment_id'=>'12','lot_uuid'=>$l,'reserved_cents'=>'401'] as $k=>$v) {
    $b=$lots;$b[0][$k]=$v;$reject(fn()=>$read($row,$b,$history,$p));
}
foreach (['actor_id'=>'other','action_name'=>'authorized','reason'=>'changed','allocation_json'=>'[]'] as $k=>$v) {
    $b=$history;$b[0][$k]=$v;$reject(fn()=>$read($row,$lots,$b,$p));
}
$reject(fn()=>$read($row,[],$history,$p));
$reject(fn()=>$read($row,$lots,[$history[0],$history[0]],$p));
$auth=$row;$auth['state']='AUTHORIZED';$auth['authorized_cents']='1000';$h=$history;$h[0]['action_name']='authorized';$pa=$p;$pa['decision']=false;
$check($read($auth,$lots,$h,$pa)['state']==='AUTHORIZED');
$scope=['origin'=>11,'destination'=>12,'origin_idpag'=>101,'destination_idpag'=>102,'approval_sha256'=>str_repeat('a',64),'new_effect'=>false];
$plan=['kind'=>'TRANSFER','operation'=>str_repeat('b',64),'sha256'=>str_repeat('c',64),'rows'=>[
    ['enrollment_id'=>11,'idpag'=>101,'before_cents'=>5000,'after_cents'=>1000],
    ['enrollment_id'=>12,'idpag'=>102,'before_cents'=>0,'after_cents'=>4000]]];
$journal=['plan'=>$plan,'acknowledged'=>true,'events'=>[11=>$a['event'],12=>$a['case_id']],
    'ack_events'=>[11=>$l,12=>$m]];
$v=['status'=>'MONETARY_ACKNOWLEDGED','approval_scope'=>$scope,'projection'=>$plan,'surplus_case_id'=>$a['case_id']];
$actual=[11=>['idpag'=>101,'before_cents'=>1000],12=>['idpag'=>102,'before_cents'=>4000]];
$held=[11=>$proof['lots'],12=>[]];
$details=Handoff::checkpoint($p,$v,$journal,$actual,$held,$scope,$proof);
$check($details['surplus_case_sha256']===Evidence::digest($proof));
$reject(fn()=>Handoff::checkpoint($p,$v,$journal,$actual,$held,$scope));
$b=$held;$b[11][$l]=601;$reject(fn()=>Handoff::checkpoint($p,$v,$journal,$actual,$b,$scope,$proof));
$b=$held;$b[12][$m]=1;$reject(fn()=>Handoff::checkpoint($p,$v,$journal,$actual,$b,$scope,$proof));
$b=$v;$b['surplus_case_id']=$l;$reject(fn()=>Handoff::checkpoint($p,$b,$journal,$actual,$held,$scope,$proof));
$b=$actual;$b[11]['before_cents']=0;$reject(fn()=>Handoff::checkpoint($p,$v,$journal,$b,$held,$scope,$proof));
$phase=['PHASE'=>'ECONOMIC','RESULT'=>'ACKNOWLEDGED','ACTOR_ID'=>'secretaria','DETAILS_JSON'=>json_encode($details,JSON_THROW_ON_ERROR)];
Handoff::assertCheckpoint($phase,$details,'secretaria');$check(true);
$b=$proof;$b['input_sha256']=str_repeat('z',64);$changed=Handoff::checkpoint($p,$v,$journal,$actual,$held,$scope,$b);
$reject(fn()=>Handoff::assertCheckpoint($phase,$changed,'secretaria'));
echo "PASS $n surplus evidence assertions\n";
