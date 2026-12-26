<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCourseChangeUnpaidCompletion.php';
use IntranetCourseChangeUnpaidCompletion as Completion;
$op='cc2007:'.str_repeat('a',48);$event=Completion::event($op);
if (Completion::event($op)!==$event||Completion::event('cc2007:'.str_repeat('b',48))===$event)
    throw new RuntimeException('Unstable notice identity');
$ctx=['schema'=>'UC071_UNPAID_NOTICE_CONTEXT_V1','event'=>$event,'source_state'=>'0',
    'approval_sha256'=>str_repeat('a',64),'projection_sha256'=>str_repeat('b',64),
    'origin'=>11,'destination'=>12,'origin_idpag'=>101,'destination_idpag'=>102,
    'price_cents'=>5000,'fee_cents'=>0,'original_paid_cents'=>0,'destination_paid_cents'=>0,
    'reserved_at_origin_cents'=>0,'refund_cents'=>0,'treatment'=>'','surplus_case_id'=>null];
if (CanviCursMail::confirmedAmounts($ctx)['paid']!==0) throw new RuntimeException('Unpaid context rejected');
foreach (['schema'=>'UC071_TRANSITIONAL_NOTICE_CONTEXT_V1','original_paid_cents'=>100,'fee_cents'=>100,
    'reserved_at_origin_cents'=>100,'refund_cents'=>100,'destination_paid_cents'=>100] as $k=>$v) {
    $b=$ctx;$b[$k]=$v;$ok=false;
    try{CanviCursMail::confirmedAmounts($b);}catch(DomainException){$ok=true;}
    if(!$ok)throw new RuntimeException('Unsafe unpaid context');
}
$progress=[];
foreach (['alumne','inscripcions','resguard-alumne'] as $role)
    $progress[$event.':'.$role]=hash('sha256',$role);
$receipt=['event_id'=>$event,'scope_sha256'=>str_repeat('d',64),'manifest'=>str_repeat('e',64),
    'revision'=>6,'progress'=>json_encode($progress,JSON_THROW_ON_ERROR)];
$ack=IntranetCourseChangeNotice::terminalReceipt($event,$receipt['scope_sha256'],$receipt);
if (!Completion::terminalProof($ack,$receipt)) throw new RuntimeException('Receipt rejected');
foreach (['revision'=>1,'progress'=>json_encode([$event.':alumne'=>'IN_FLIGHT']),'manifest'=>str_repeat('f',64)] as $k=>$v) {
    $b=$receipt;$b[$k]=$v;
    if (Completion::terminalProof($ack,$b)) throw new RuntimeException('Unverified receipt accepted');
}
$partial=[$event.':alumne'=>str_repeat('c',64)];
$b=$receipt;$b['revision']=2;$b['progress']=json_encode($partial,JSON_THROW_ON_ERROR);
$forged=$ack;$forged['count']=1;$forged['receipts_sha256']=hash('sha256',json_encode($partial,JSON_THROW_ON_ERROR));
if (Completion::terminalProof($forged,$b)) throw new RuntimeException('Partial batch accepted');
Completion::assertMoodle(['source_state'=>'0','source_perenne'=>'0'],[],[]);
$ok=false;try{Completion::assertMoodle(['source_state'=>'1','source_perenne'=>'0'],[],[]);}catch(DomainException){$ok=true;}
if(!$ok)throw new RuntimeException('Missing original classroom accepted');
Completion::assertTerminalSelection($event,'0',false,$progress);
Completion::assertTerminalSelection($event,'0',true,[]);
foreach ([['0',false,[]],['0',true,$progress],['0',true,[$event.':tutor-origen'=>str_repeat('a',64)]]]
    as [$state,$skip,$batch]) {
    $ok=false;try{Completion::assertTerminalSelection($event,$state,$skip,$batch);}catch(DomainException){$ok=true;}
    if(!$ok)throw new RuntimeException('Receipt selection differs from original intent');
}
// Independently captured real WEB scope is not an approval. The existing
// signature verifier is still required before either publishing or finishing.
$actor='secretaria';$hash=str_repeat('b',64);$notice=str_repeat('c',64);
$scope=['event'=>$event,'origin'=>11,'destination'=>12,'origin_idpag'=>101,'destination_idpag'=>102,
    'source_state'=>'0','price_cents'=>5000,'source_price_cents'=>3000,
    'target_edition'=>[2026,'12','TEST'],'projection_sha256'=>str_repeat('d',64)];
$packet=['schema'=>'UC071_UNPAID_NOTICE_CANDIDATE_V1',
    'request'=>['source_id'=>11,'source_idpag'=>101,'actor'=>$actor,'operation_key'=>$op,'input_hash'=>$hash],
    'scope'=>$scope,'notice_data_sha256'=>$notice];
$approval=['notice_schema'=>'UC071_UNPAID_NOTICE_APPROVAL_V1','approved'=>true,'origin_kind'=>'COURSE_CHANGE',
    'fiscal_resolved'=>true,'fiscal_action'=>'NONE','requires_invoice_scope'=>false,'paid_cents'=>0,
    'origin'=>11,'destination'=>12,'source_idpag'=>101,'destination_idpag'=>102,'source_state'=>'0',
    'destination_price_cents'=>5000,'source_price_cents'=>3000,'target_edition'=>$scope['target_edition'],
    'actor'=>$actor,'operation_key'=>$op,'request_input_hash'=>$hash,'notice_data_sha256'=>$notice];
Completion::assertCandidate($packet,$approval);
foreach (['schema'=>'WRONG','notice_data_sha256'=>str_repeat('f',64)] as $k=>$v) {
    $ok=false;try{Completion::assertCandidate(array_replace($packet,[$k=>$v]),$approval);}catch(DomainException){$ok=true;}
    if(!$ok)throw new RuntimeException('Candidate alteration accepted');
}
foreach (['origin'=>12,'destination'=>13,'source_idpag'=>999,'destination_idpag'=>999,
    'source_state'=>'1','destination_price_cents'=>5100,'source_price_cents'=>3100,
    'target_edition'=>[2026,'11','TEST'],'actor'=>'another','operation_key'=>'different',
    'request_input_hash'=>str_repeat('f',64),'notice_data_sha256'=>str_repeat('f',64),
    'approved'=>false,'fiscal_resolved'=>false,'fiscal_action'=>'RECTIFY','requires_invoice_scope'=>true,'paid_cents'=>100]
    as $k=>$v) {
    $ok=false;try{Completion::assertCandidate($packet,array_replace($approval,[$k=>$v]));}catch(DomainException){$ok=true;}
    if(!$ok)throw new RuntimeException('Signed scope alteration accepted: '.$k);
}
echo "PASS unpaid notice scope and terminal proof\n";
