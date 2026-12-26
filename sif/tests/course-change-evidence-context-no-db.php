<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeEvidenceContext as Context;

use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
use Prisma\Sif\Service\TransitionalCourseChangeApprovedEvidence as Approval;
use Prisma\Sif\Service\TransitionalCourseChangeAcademicClosure as Academic;
require_once __DIR__.'/../src/autoload.php';
$n=0;
$check=static function(bool $ok)use(&$n):void{
    if (!$ok) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
$reject=static function(Closure $f)use($check):void{
    try {$f();} catch (DomainException|JsonException) {$check(true);return;}
    throw new RuntimeException('Unsafe candidate accepted');
};
$key='cc2007:'.str_repeat('a',48);$actor='secretaria';$id=10;$idpag=101;
$target=['year'=>2026,'month'=>'12','course'=>'TEST'];
foreach ([0,3500,7000] as $paid) foreach ([3000,6000,8000] as $price) {
    $fee=500;$due=$price+$fee-$paid;$reserve=max(0,-$due);
    $draft=['version'=>str_repeat('b',64),'kind'=>4,'reason'=>'Fixture','notes'=>'','skip'=>true,'price'=>$price,
        'fee'=>$fee,'why'=>'Fixture','choice'=>$reserve>0?'DECIDE_LATER':'NONE','partial'=>0,'expected'=>[$price,500,7000],'paid'=>$paid];
    ksort($draft,SORT_STRING);
    $input=['target'=>$target,'draft'=>$draft];
    $amounts=['price'=>$price,'fee'=>$fee,'paid'=>$paid,'due'=>$due,'refund'=>0,
        'treatment'=>$reserve>0?'decisio-pendent':'','destination_paid'=>$paid-$reserve,'reserved_at_origin'=>$reserve,
        'pending'=>max(0,$due),'excess'=>$reserve];
    $hash=hash('sha256',json_encode(['UC071_REQUEST_V1',$actor,$id,$idpag,$input],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    $r=['source_id'=>$id,'source_idpag'=>$idpag,'actor'=>$actor,'operation_key'=>$key,'input_hash'=>$hash,
        'reviewed_input'=>json_encode($input,JSON_THROW_ON_ERROR),'reviewed_amounts'=>json_encode($amounts,JSON_THROW_ON_ERROR),
        'sif_attempted_at'=>null];
    $check(Context::intent($r,$id,$key,$actor)===['input'=>$input,'amounts'=>$amounts]);
    $reject(fn()=>Context::intent(array_replace($r,['sif_attempted_at'=>'2026-12-21']),$id,$key,$actor));
    $reject(fn()=>Context::intent(array_replace($r,['source_idpag'=>102]),$id,$key,$actor));
    $bad=$amounts;$bad['destination_paid']++;
    $reject(fn()=>Context::intent(array_replace($r,['reviewed_amounts'=>json_encode($bad)]),$id,$key,$actor));
    $reject(fn()=>Context::intent($r,$id,$key,'another'));
}
// Scheduler accepts only complete original journal identities.
$check(Context::workIdentity($id,$key,$actor));
foreach ([
    [0,$key,$actor], [2147483648,$key,$actor], [$id,'new-key',$actor], [$id,$key,''],
    [$id,$key,' '.$actor], [$id,$key,"secretaria\n"], [$id,$key,str_repeat('x',121)],
    [$id,null,$actor], [$id,$key,42]
] as [$badId,$badKey,$badActor]) $check(!Context::workIdentity($badId,$badKey,$badActor));
$reject(fn()=>Context::assertSignedCandidate(['schema'=>'UC071_EVIDENCE_CONTEXT_V1','status'=>'REVIEW'],[]));
// Materialized paid candidate from the locked staged journal. No signed
// approval, authorization ref or generated money operation is returned.
$old=[2026,'11','ORIG'];$new=[2026,'12','DEST'];$notice=str_repeat('e',64);
$origin=['enrollment_id'=>10,'idpag'=>101,'state'=>'0','price_cents'=>6000,'payment_cents'=>4000];
$dest=['enrollment_id'=>20,'idpag'=>202,'state'=>'0','price_cents'=>8000,'payment_cents'=>0];
$from=['ID'=>10,'IDPAG'=>101,'DNI'=>'fixture','ANY'=>2026,'MES'=>'11','CURS'=>'ORIG','Grup'=>'',
    'usuari'=>'fixture-user','PERENNE'=>'0','CERTIFICAT'=>'0','state'=>'0','DATA_BAIXA'=>null,'FRACCIONAT'=>'1','FRACCIO'=>'0'];
$to=array_replace($from,['ID'=>20,'IDPAG'=>202,'MES'=>'12','CURS'=>'DEST','FRACCIONAT'=>'0']);
$scope=['schema'=>'PAID_COURSE_CHANGE_PREPARATION_V1','origin'=>10,'actor'=>$actor,'operation_key'=>$key,
    'source_edition'=>$old,'target_edition'=>$new,'source_idpag'=>101,'paid_cents'=>4000,'source_price_cents'=>6000,
    'destination_price_cents'=>8000,'approval_ref'=>'fixture-original','fiscal_evidence_ref'=>'fixture-fiscal'];
$hash=Binding::digest($scope);$snapshot=str_repeat('f',64);
$reservation=['schema'=>'UC071_STAGE_RESERVATION_V1','operation_key'=>$key,'origin'=>10,'actor'=>$actor,
    'source_idpag'=>101,'reserved_idpag'=>202,'request_hash'=>$hash,'snapshot_hash'=>$snapshot];
$stage=['schema'=>'UC071_STAGE_PROOF_V1','reservation_sha256'=>Binding::digest($reservation),'destination'=>20,
    'destination_idpag'=>202,'evidence_ref'=>'fixture-stage'];
$job=['phase'=>'PAID_DESTINATION_STAGED','actor'=>$actor,'source_id'=>10,'target_id'=>20,'old_idpag'=>101,'new_idpag'=>202,
    'request_hash'=>$hash,'snapshot_hash'=>$snapshot,'moodle_plan'=>'[]','paid_academic'=>null,
    'paid_stage'=>json_encode($stage,JSON_THROW_ON_ERROR),'paid_preparation'=>json_encode(['scope'=>$scope,'reserved_idpag'=>202],JSON_THROW_ON_ERROR)];
$money=['price'=>8000,'fee'=>0,'paid'=>4000,'due'=>4000,'refund'=>0,'treatment'=>'','destination_paid'=>4000,'reserved_at_origin'=>0];
$packet=['origin'=>$origin,'destination'=>$dest,'actor'=>$actor,'operation_key'=>$key,'input_hash'=>str_repeat('c',64),
    'stage_sha256'=>Binding::digest($stage),'intent'=>['input'=>['draft'=>['reason'=>'Fixture']], 'amounts'=>$money]];
$fixed=Context::paidStageFacts($packet,$job,$scope,$from,$to,$notice);
$check($fixed['academic']['source_identity_sha256']===Academic::sourceIdentity($from)
    &&$fixed['academic']['destination_identity_sha256']===Academic::sourceIdentity($to)
    &&$fixed['notice_data_sha256']===$notice&&$fixed['fiscal_evidence_ref']==='fixture-fiscal'
    &&!isset($fixed['approved'],$fixed['uuid_operation'],$fixed['grants']));
$check(!array_key_exists('DNI',$fixed)&&!array_key_exists('usuari',$fixed));
Academic::assertJob($fixed,$job);Academic::assertStageProof($fixed,$job);$check(true);
foreach (['ID'=>21,'IDPAG'=>203,'DNI'=>'other','state'=>'1','FRACCIONAT'=>'1','PERENNE'=>'1','CERTIFICAT'=>'1','DATA_BAIXA'=>'2026-12-22'] as $name=>$value)
    $reject(fn()=>Context::paidStageFacts($packet,$job,$scope,$from,array_replace($to,[$name=>$value]),$notice));
foreach (['phase'=>'PAID_PAY_BLOCKED','paid_academic'=>'{}','request_hash'=>str_repeat('0',64),'paid_stage'=>'{}','moodle_plan'=>'[[]]'] as $name=>$value)
    $reject(fn()=>Context::paidStageFacts($packet,array_replace($job,[$name=>$value]),$scope,$from,$to,$notice));
$reject(fn()=>Context::paidStageFacts($packet,$job,$scope,$from,$to,'bad'));
$lot='11111111-1111-4111-8111-111111111111';$root='22222222-2222-4222-8222-222222222222';
$lot2='33333333-3333-4333-8333-333333333333';
$entry=static function(string $lot,string $root,int $cents):array {
    $s=['lot_uuid'=>$lot,'root_movement_uuid'=>$root,'remaining_cents'=>$cents];
    return ['scope'=>$s,'candidate_sha256'=>Approval::fingerprint($s+['verified'=>true])];
};
$packet['receipt_candidates']=[$lot=>$entry($lot,$root,4000)];
$receipts=Context::paidReceiptFacts($packet);
$check($receipts['parts']===[$lot=>4000]&&$receipts['roots']===[$lot=>$root]&&$receipts['reserve_parts']===[]);
$fixed+=$receipts;
Context::assertPaidFacts($fixed,$fixed+['approved'=>true]);$check(true);
foreach (['source_identity_sha256','destination_identity_sha256','moodle_plan_sha256','preparation_request_hash','stage_sha256'] as $name)
    $reject(fn()=>Context::assertPaidFacts($fixed,array_replace($fixed,['academic'=>array_replace($fixed['academic'],[$name=>str_repeat('0',64)])])));
$reject(fn()=>Context::assertPaidFacts($fixed,array_replace($fixed,['notice_data_sha256'=>str_repeat('0',64)])));
$reject(fn()=>Context::assertPaidFacts($fixed,array_replace($fixed,['parts'=>[$lot=>3999]])));
$reject(fn()=>Context::assertPaidFacts($fixed,array_replace($fixed,['source_fraction_sha256'=>str_repeat('0',64)])));
$bad=$packet;$bad['receipt_candidates'][$lot]['scope']['remaining_cents']=3999;
$reject(fn()=>Context::paidReceiptFacts($bad));
$held=$packet;$held['intent']['amounts']['destination_paid']=3000;$held['intent']['amounts']['reserved_at_origin']=1000;
$parts=Context::paidReceiptFacts($held);$check($parts['parts']===[$lot=>3000]&&$parts['reserve_parts']===[$lot=>1000]);
$held['receipt_candidates']=[$lot=>$entry($lot,$root,2000),$lot2=>$entry($lot2,$lot2,2000)];
$parts=Context::paidReceiptFacts($held);
$check(!isset($parts['parts'],$parts['roots'],$parts['reserve_parts'])&&count($parts['receipt_scope_sha256'])===2);
$held['intent']['amounts']['destination_paid']=4000;$held['intent']['amounts']['reserved_at_origin']=0;
$parts=Context::paidReceiptFacts($held);$check($parts['parts']===[$lot=>2000,$lot2=>2000]);
$invoice='44444444-4444-4444-8444-444444444444';$newInvoice='55555555-5555-4555-8555-555555555555';
$payment='66666666-6666-4666-8666-666666666666';
$scoped=$packet;
$scoped['receipt_attributions']=[$lot=>['current_invoice_uuid'=>$invoice,'remaining_cents'=>4000,
    'root_movement_uuid'=>$root,'uuid_payment'=>$payment,'uuid_factura'=>$invoice,'line_id'=>21,'root_enrollment_id'=>10]];
$scopedFacts=array_replace($fixed,['requires_invoice_scope'=>true]);
$fiscal=['source_invoice'=>$invoice,'destination_invoice'=>$newInvoice,'coverage'=>['mode'=>'FULL_OBLIGATION','destination_line_cents'=>8000],
    'proof'=>['schema'=>'UC071_MANUAL_FISCAL_RESOLUTION_V1']];
$proposal=Context::paidFiscalFacts($scoped,$scopedFacts,$fiscal);
$check($proposal['invoice_scope_proposal']['status']==='REVIEW'
    &&$proposal['invoice_scope_proposal']['manifest']['lots'][$lot]['uuid_payment']===$payment
    &&$proposal['invoice_scope_proposal']['manifest']['lots'][$lot]['transfer_cents']===4000);
$combined=$scopedFacts+$proposal;Context::assertPaidFacts($combined,$combined+['approved'=>true]);$check(true);
$reject(fn()=>Context::assertPaidFacts($combined,array_replace($combined,['invoice_coverage_mode'=>'RECEIVED_ONLY'])));
$bad=$scoped;$bad['receipt_attributions'][$lot]['current_invoice_uuid']=$newInvoice;
$reject(fn()=>Context::paidFiscalFacts($bad,$scopedFacts,$fiscal));
echo "PASS $n UC071 evidence context assertions\n";
