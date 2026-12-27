<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeEventBinding.php';
$event='11111111-1111-4111-8111-111111111111';
$op='22222222-2222-4222-8222-222222222222';
$a=['event'=>$event,'uuid_operation'=>$op,'actor'=>'secretaria','actor_role'=>'GESTIO',
    'origin'=>11,'destination'=>12,'operation_key'=>'change-1','approved'=>true,'fiscal_resolved'=>true,
    'requires_invoice_scope'=>false,'fiscal_action'=>'NONE','fiscal_evidence_ref'=>'approval-1',
    'source_edition'=>[2026,'12','A'],'target_edition'=>[2027,'01','B'],
    'amounts'=>['price'=>4000,'paid'=>5000],'reserve_parts'=>['lot'=>1000],
    'baseline'=>[11=>['idpag'=>101,'before_cents'=>5000],12=>['idpag'=>102,'before_cents'=>0]]];
$digest=Binding::digest($a);
$d=['mode'=>'TRANSITIONAL_2007','approval_sha256'=>$digest,'target_enrollment_id'=>12,
    'uuid_operation'=>$op,'fiscal_action'=>'NONE'];
$row=['UUID_EVENT'=>$event,'ACTOR_ID'=>'secretaria','ACTOR_ROLE'=>'GESTIO','STATUS'=>'ECONOMIC_PENDING',
    'ECONOMIC_ACTION'=>'TRANSITIONAL_FUNDS','FISCAL_ACTION'=>'NONE','SOURCE_ENROLLMENT_ID'=>'11',
    'TARGET_ENROLLMENT_ID'=>'12','IDEMPOTENCY_KEY'=>'change-1','SOURCE_COURSE'=>'A','TARGET_COURSE'=>'B',
    'PREVIEW_FINGERPRINT'=>$digest,'DECISION_JSON'=>json_encode($d,JSON_THROW_ON_ERROR)];
$n=0;
$check=static function(bool $ok) use (&$n):void { if (!$ok) throw new RuntimeException('Assertion '.($n+1)); ++$n; };
$verify=static fn(?array $r,array $p)=>Binding::assertRow($r,$p,$event,'secretaria',11,12);
$reject=static function(?array $r,array $p) use ($verify,$check):void {
    try { $verify($r,$p); } catch (DomainException|JsonException) { $check(true); return; }
    throw new RuntimeException('Unsafe durable approval accepted');
};
$verify($row,$a);$check(true);
$b=array_reverse($a,true);$b['amounts']=array_reverse($b['amounts'],true);
$check(Binding::digest($b)===$digest);$verify($row,$b);$check(true);
$b=$a;unset($b['event']);$check(Binding::digest($b)===$digest);$reject($row,$b);
$reject(null,$a);
foreach (['UUID_EVENT'=>$op,'ACTOR_ID'=>'other','ACTOR_ROLE'=>'OTHER','STATUS'=>'ACADEMIC_PENDING',
    'ECONOMIC_ACTION'=>'REALLOCATE_ONLY','FISCAL_ACTION'=>'RECTIFY_DIFFERENCE','SOURCE_ENROLLMENT_ID'=>'13',
    'TARGET_ENROLLMENT_ID'=>null,'IDEMPOTENCY_KEY'=>'other','SOURCE_COURSE'=>'X','TARGET_COURSE'=>'X',
    'PREVIEW_FINGERPRINT'=>str_repeat('0',64),'DECISION_JSON'=>'{'] as $k=>$v) {
    $b=$row;$b[$k]=$v;$reject($b,$a);
}
foreach (['mode'=>'LEGACY','approval_sha256'=>str_repeat('0',64),'target_enrollment_id'=>13,
    'uuid_operation'=>$event,'fiscal_action'=>'RECTIFY_DIFFERENCE'] as $k=>$v) {
    $b=$d;$b[$k]=$v;$r=$row;$r['DECISION_JSON']=json_encode($b,JSON_THROW_ON_ERROR);$reject($r,$a);
}
foreach (['approved'=>false,'fiscal_resolved'=>false,'requires_invoice_scope'=>true,'fiscal_action'=>'RECTIFY_AND_REISSUE',
    'fiscal_evidence_ref'=>'','source_edition'=>[2025,'12','A'],'target_edition'=>[2027,'02','B'],
    'event'=>$op,'actor'=>'other','destination'=>13,'reserve_parts'=>['lot'=>999]] as $k=>$v) {
    $b=$a;$b[$k]=$v;$reject($row,$b);
}
$b=$a;$b['amounts']['price']=4001;$reject($row,$b);
$b=$a;$b['baseline'][12]['idpag']=103;$reject($row,$b);
$b=$a;$b['amounts']['price']=40.0;$reject($row,$b);
// The pure preflight used before the irreversible attempt marker must
// have the same partition as the durable event path, without minting an ID.
require_once __DIR__.'/../src/Service/PendingRefundCourseChange.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeFunds.php';
$original=$a;
unset($original['event'],$original['reserve_parts']);
$original['origin_kind']='COURSE_CHANGE';
$original['amounts']=['price'=>5000,'fee'=>0,'paid'=>5000,'due'=>0,'refund'=>0,'treatment'=>''];
$original['parts']=[$op=>5000];$original['roots']=[$op=>$event];
$plan=Binding::preflight($original,'secretaria',11,12);
$check($plan===\Prisma\Sif\Service\TransitionalCourseChangeFunds::approvedPartition($original+['event'=>$event],$event,'secretaria',11,12));
$preReject=static function(array $p)use($check):void {
    try { Binding::preflight($p,'secretaria',11,12); }
    catch (DomainException|JsonException) { $check(true);return; }
    throw new RuntimeException('Unsafe preflight accepted');
};
foreach (['event'=>$event,'fiscal_action'=>'RECTIFY_AND_REISSUE','fiscal_evidence_ref'=>'','fiscal_resolved'=>false,'requires_invoice_scope'=>true,
    'target_edition'=>$original['source_edition'],'source_edition'=>[2026,'','A'],
    'uuid_operation'=>'invalid','actor_role'=>'','parts'=>[$op=>4999]] as $k=>$v) {
    $b=$original;$b[$k]=$v;$preReject($b);
}
$b=$original;$b['event']=null;$preReject($b);
$b=$original;$b['amounts']['fee']=100;$b['amounts']['due']=100;$preReject($b);
$b=$original;$b['amounts']['due']=1;$preReject($b);
$b=$original;$b['unexpected']=0.5;$preReject($b);

$scoped=$a;$scoped['requires_invoice_scope']=true;$scoped['fiscal_plan']='MANUAL_REPLACEMENT';
$scoped['invoice_scope_proposal']=['manifest'=>['source_invoice'=>$event,'destination_invoice'=>$op]];
$scoped['manual_fiscal_resolution']=['schema'=>'UC071_MANUAL_FISCAL_RESOLUTION_V1',
    'classification_event_uuid'=>'33333333-3333-4333-8333-333333333333',
    'rectification_invoice_uuid'=>'44444444-4444-4444-8444-444444444444',
    'rectification_audit_event_uuid'=>'55555555-5555-4555-8555-555555555555',
    'rectification_operational_event_uuid'=>'66666666-6666-4666-8666-666666666666'];
$sd=$d;$sd['approval_sha256']=Binding::digest($scoped);
$sd['manual_fiscal_resolution']=$scoped['manual_fiscal_resolution'];
$sr=$row;$sr['PREVIEW_FINGERPRINT']=$sd['approval_sha256'];$sr['DECISION_JSON']=json_encode($sd,JSON_THROW_ON_ERROR);
$verify($sr,$scoped);$check(true);
$bad=$scoped;unset($bad['manual_fiscal_resolution']);$reject($sr,$bad);
$bad=$sd;$bad['manual_fiscal_resolution']['rectification_invoice_uuid']=$op;
$mutated=$sr;$mutated['DECISION_JSON']=json_encode($bad,JSON_THROW_ON_ERROR);$reject($mutated,$scoped);
echo "PASS $n durable course-change approval assertions\n";
