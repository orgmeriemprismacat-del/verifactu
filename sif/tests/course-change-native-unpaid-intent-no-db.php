<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\TransitionalCourseChangeNativeUnpaid as Native;
use Prisma\Sif\Service\TransitionalCourseChangePreparationPacket as Packet;

function reject(callable $run):void {
    try{$run();}catch(DomainException){return;}
    throw new RuntimeException('Unsafe no-document intent accepted');
}
function need(bool $ok):void {if(!$ok)throw new RuntimeException('Assertion failed');}
$id=17;$actor='secretaria';$key='cc2007:'.str_repeat('a',48);$target=['year'=>2027,'month'=>'01','course'=>'TEST'];
$draft=['price'=>8200,'fee'=>0,'paid'=>0,'expected'=>[8200,0,7200],'notes'=>'','kind'=>1,'reason'=>'QA','skip'=>false];
ksort($draft,SORT_STRING);
$input=['target'=>$target,'draft'=>$draft];
$hash=hash('sha256',json_encode(['UC071_REQUEST_V1',$actor,$id,123,$input],
    JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
$amounts=['price'=>8200,'fee'=>0,'paid'=>0,'destination_paid'=>0,'reserved_at_origin'=>0,
    'refund'=>0,'pending'=>8200,'excess'=>0,'due'=>8200,'treatment'=>''];
$request=['source_id'=>$id,'actor'=>$actor,'operation_key'=>$key,'source_idpag'=>123,'input_hash'=>$hash,
    'sif_attempted_at'=>null,'reviewed_input'=>json_encode($input,JSON_THROW_ON_ERROR),
    'reviewed_amounts'=>json_encode($amounts,JSON_THROW_ON_ERROR)];
$approval=['origin'=>$id,'actor'=>$actor,'operation_key'=>$key,'request_input_hash'=>$hash,
    'source_idpag'=>123,'target_edition'=>[2027,'01','TEST'],'source_edition'=>[2026,'12','ORIGINAL'],
    'paid_cents'=>0,'source_price_cents'=>7200,'destination_price_cents'=>8200,'destination_notes'=>'',
    'unpaid_no_document'=>true,'fiscal_resolved'=>true,'requires_invoice_scope'=>false,'fiscal_action'=>'NONE',
    'origin_kind'=>'COURSE_CHANGE','approved'=>true,'approval_ref'=>'qa-commercial','fiscal_evidence_ref'=>'qa-no-document',
    'source_identity_sha256'=>str_repeat('b',64)];
Native::assertIntent($approval,$request);
$packet=['schema'=>'UC071_EVIDENCE_CONTEXT_V1','status'=>'INDEPENDENT_APPROVAL_REQUIRED',
    'destination'=>null,'origin'=>['enrollment_id'=>$id,'idpag'=>123,'state'=>'0','price_cents'=>7200,'payment_cents'=>0],
    'operation_key'=>$key,'actor'=>$actor,'input_hash'=>$hash,'intent'=>['input'=>$input,'amounts'=>$amounts],
    'unresolved_lots'=>[],'reservations'=>[],'receipt_candidates'=>[],'source_documents'=>[],
    'source_edition'=>$approval['source_edition'],'target_edition'=>$approval['target_edition'],
    'unpaid_no_money'=>true,'unpaid_legacy_invoice_present'=>false,'preparation_phase'=>null,
    'preparation_scope'=>null,'reserved_idpag'=>null,'source_fraction_sha256'=>str_repeat('c',64),
    'source_fraction_requires_attestation'=>false,'source_identity_sha256'=>$approval['source_identity_sha256'],
    'target_edition_sha256'=>str_repeat('d',64)];
need(Packet::unpaidPlan($packet)===['NO_DOCUMENT',null]);
Packet::assertCandidate($packet,$approval);
$reserved=array_replace($packet,['preparation_phase'=>'PAY_PENDING','reserved_idpag'=>124]);
Packet::assertCandidate($reserved,$approval);
$staged=array_replace($reserved,['preparation_phase'=>'MOODLE_PENDING',
    'origin'=>array_replace($packet['origin'],['state'=>'C']),
    'unpaid_recovery_destination'=>['enrollment_id'=>18,'idpag'=>124,'state'=>'0','price_cents'=>8200,'payment_cents'=>0]]);
Packet::assertCandidate($staged,$approval);
Packet::assertCandidate(array_replace($staged,['preparation_phase'=>'UNPAID_MOODLE_ACKNOWLEDGED']),$approval);
foreach(['unpaid_no_document'=>false,'paid_cents'=>1,'destination_price_cents'=>7200,'requires_invoice_scope'=>true,
    'fiscal_action'=>'REPLACE','fiscal_plan'=>'MANUAL_UNPAID_NEW','fee_prior_cents'=>0,'source_invoice'=>'not-null'] as $field=>$value) {
    $changed=array_replace($approval,[$field=>$value]);reject(static fn()=>Native::assertIntent($changed,$request));
    reject(static fn()=>Packet::assertCandidate($packet,$changed));
}
reject(static fn()=>Packet::assertCandidate(array_replace($packet,['unpaid_legacy_invoice_present'=>true]),$approval));
reject(static fn()=>Packet::assertCandidate(array_replace($packet,['source_identity_sha256'=>str_repeat('e',64)]),$approval));
reject(static fn()=>Packet::assertCandidate(array_replace($staged,['reserved_idpag'=>123]),$approval));
reject(static fn()=>Packet::assertCandidate(array_replace($staged,['unpaid_recovery_destination'=>
    array_replace($staged['unpaid_recovery_destination'],['payment_cents'=>50])]),$approval));
$fee=array_replace($packet,['intent'=>['input'=>$input,'amounts'=>array_replace($amounts,['fee'=>500,'due'=>8700])]]);
need(Packet::unpaidPlan($fee)===['MANUAL_UNPAID_NEW',null]);
echo "PASS no-document approval, original amount, separate fiscal plan and resumable durable identity\n";

// Zero-paid multi-document replacement: a separate immutable V2 proof,
// one ordinary full-obligation destination, no payment or synthetic lot.
use Prisma\Sif\Service\TransitionalCourseChangeFiscalResolution as Fiscal;
use Prisma\Sif\Service\TransitionalCourseChangeUnpaidFiscalEvent as Event;
$u=static fn(int $i):string=>sprintf('%08x-1111-4111-8111-111111111111',$i);
$ids=[$u(1),$u(2)];
$doc=static fn(string $id,int $n):array=>['uuid_factura'=>$id,'historical'=>false,'issued_before_payment'=>true,
    'status'=>'BEFORE_PAYMENT_NO_CONFIRMED_CHARGE','attributed_charge_cents'=>null,'receipt_roots'=>[],
    'document_line_status'=>'DIRECT_DOCUMENT_NET','document_line_net_cents'=>$n];
$multi=array_replace($packet,['source_documents'=>[$doc($ids[1],3200),$doc($ids[0],4000)]]);
need(Packet::unpaidPlan($multi)===['MANUAL_UNPAID_MULTI_REPLACEMENT',$ids]);
$approvalMulti=array_replace($approval,['fiscal_resolved'=>false,'requires_invoice_scope'=>true,
    'fiscal_plan'=>'MANUAL_UNPAID_MULTI_REPLACEMENT','source_invoice'=>$ids]);
unset($approvalMulti['unpaid_no_document']);
Packet::assertCandidate($multi,$approvalMulti);
foreach ([
    [$doc($ids[0],4000),$doc($ids[0],3200)],
    [$doc($ids[0],4000),$doc($ids[1],3199)],
    [$doc($ids[0],4000),array_replace($doc($ids[1],3200),['historical'=>true])],
    [$doc($ids[0],4000),array_replace($doc($ids[1],3200),['receipt_roots'=>[$u(9)]])],
    [$doc($ids[0],4000),array_replace($doc($ids[1],3200),['document_line_status'=>'GROUPED_UC004_ORIGINAL_MEMBER'])]
] as $docs) reject(fn()=>Packet::unpaidPlan(array_replace($multi,['source_documents'=>$docs])));
reject(fn()=>Packet::assertCandidate($multi,array_replace($approvalMulti,['source_invoice'=>array_reverse($ids)])));
$correction=static fn(int $i,int $n):array=>['classification_event_uuid'=>$u($i),
    'rectification_invoice_uuid'=>$u($i+1),'rectification_audit_event_uuid'=>$u($i+2),
    'rectification_operational_event_uuid'=>$u($i+3),'source_total_cents'=>$n];
$scope=['schema'=>'UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1','origin'=>$id,'paid_cents'=>0,
    'requires_invoice_scope'=>true,'source_price_cents'=>7200,'destination_price_cents'=>8200,
    'source_invoice'=>$ids,'fiscal_plan'=>'MANUAL_UNPAID_MULTI_REPLACEMENT'];
$proof=['schema'=>'UC071_UNPAID_FISCAL_RESOLUTION_V2','source_invoice'=>$ids,'destination_invoice'=>$u(3),
    'destination_fee_line_id'=>null,'corrections'=>[$ids[0]=>$correction(10,4000),$ids[1]=>$correction(20,3200)]];
need(Fiscal::unpaidEnvelope($scope,$proof)['corrections']===$proof['corrections']);
foreach ([
    array_replace($proof,['schema'=>'UC071_UNPAID_FISCAL_RESOLUTION_V1']),
    array_replace($proof,['source_invoice'=>[$ids[0]]]),
    array_replace($proof,['destination_invoice'=>$ids[0]]),
    array_replace($proof,['corrections'=>[$ids[0]=>$correction(10,4000)]]),
    array_replace($proof,['corrections'=>[$ids[0]=>$correction(10,4000),$ids[1]=>$correction(10,3200)]]),
    array_replace($proof,['corrections'=>[$ids[0]=>$correction(10,4000),$ids[1]=>$correction(20,3201)]])
] as $bad) reject(fn()=>Fiscal::unpaidEnvelope($scope,$bad));
reject(fn()=>Fiscal::unpaidEnvelope(array_replace($scope,['source_price_cents'=>7201]),$proof));
reject(fn()=>Fiscal::unpaidOriginalList(array_replace($scope,['source_invoice'=>array_reverse($ids)])));
reject(fn()=>Fiscal::unpaidOriginalList(array_replace($scope,['source_invoice'=>[$ids[0],$ids[0]]])));
reject(fn()=>Fiscal::unpaidOriginalList(array_replace($scope,['fee_prior_cents'=>100])));
foreach ([0,500] as $extra) {
    $s=$scope;$p=$proof;
    if ($extra) {
        $s['fee_prior_cents']=0;$s['fee_increment_cents']=$extra;
        $s['destination_price_cents']+=$extra;$p['destination_fee_line_id']=12;
    }
    need(Fiscal::unpaidEnvelope($s,$p)['destination_invoice']===$u(3));
    $amount=['price'=>8200,'fee'=>$extra,'paid'=>0,'due'=>8200+$extra,'fee_prior'=>0,'fee_increment'=>$extra];
    $a=['schema'=>'UC071_UNPAID_FISCAL_FINAL_V1','origin'=>$id,'destination'=>18,'source_idpag'=>123,
        'destination_idpag'=>124,'actor'=>$actor,'operation_key'=>$key,'amounts'=>$amount,
        'notice_data_sha256'=>str_repeat('c',64),'unpaid_fiscal_resolution'=>$p,
        'source_edition'=>$approval['source_edition'],'target_edition'=>$approval['target_edition']];
    $facts=['invoice_uuid'=>$u(3),'course_price_cents'=>8200,'fee_prior_cents'=>0,'fee_increment_cents'=>$extra,
        'total_cents'=>8200+$extra,'course_line_id'=>11,'fee_line_id'=>$p['destination_fee_line_id']];
    $decision=Event::decision($a,$facts);$event=$u(40);
    $row=['DECISION_JSON'=>json_encode($decision,JSON_THROW_ON_ERROR),'UUID_EVENT'=>$event,'ACTOR_ID'=>$actor,
        'IDEMPOTENCY_KEY'=>$key,'SOURCE_ENROLLMENT_ID'=>$id,'TARGET_ENROLLMENT_ID'=>18,'SOURCE_COURSE'=>'ORIGINAL',
        'TARGET_COURSE'=>'TEST','STATUS'=>'ACADEMIC_PENDING','ECONOMIC_ACTION'=>'COLLECT_DIFFERENCE','FISCAL_ACTION'=>'NONE',
        'PREVIEW_FINGERPRINT'=>$decision['approval_sha256']];
    $phases=[];
    foreach ([['CONFIRMATION','SUCCEEDED',['approval_sha256'=>$decision['approval_sha256']]],
        ['EVENT','COMMITTED',['target_enrollment_id'=>18]],['ECONOMIC','SKIPPED',Event::checkpoint($decision)]] as [$phase,$result,$details])
        $phases[]=['PHASE'=>$phase,'RESULT'=>$result,'ACTOR_ID'=>$actor,'DETAILS_JSON'=>json_encode($details,JSON_THROW_ON_ERROR)];
    $validated=Event::validate($row,$phases,18,124,$a,false);
    $collection=Event::collectionProof($validated,$event);
    need($collection['already_paid_cents']===0&&$collection['movement_uuids']===[]&&$collection['invoice_uuid']===$u(3));
    need($extra===0?isset($collection['course_only_collection']):isset($collection['fee_collection']));
    // PAY must not accept a missing or duplicated rectifier on replay even
    // when the invoice includes an unpaid fee.
    $bad=$decision;unset($bad['unpaid_fiscal_resolution']['corrections'][$ids[0]]);
    $badRow=array_replace($row,['DECISION_JSON'=>json_encode($bad,JSON_THROW_ON_ERROR)]);
    reject(fn()=>Event::validate($badRow,$phases,18,124,null,false));
    $bad=$decision;$bad['unpaid_fiscal_resolution']['corrections'][$ids[0]]['rectification_invoice_uuid']=$u(99);
    $badRow=array_replace($row,['DECISION_JSON'=>json_encode($bad,JSON_THROW_ON_ERROR)]);
    reject(fn()=>Event::validate($badRow,$phases,18,124,null,false));
}
echo "PASS multiple unpaid F1 identities, exact independent corrections, full new obligation, zero-money PAY replay and tamper rejection\n";
