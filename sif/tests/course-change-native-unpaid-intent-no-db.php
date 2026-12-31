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
