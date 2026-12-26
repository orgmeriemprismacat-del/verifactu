<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangePreparationPacket as Packet;

require_once __DIR__.'/../src/autoload.php';

$n=0;
$ok=static function(bool $v)use(&$n):void {
    if (!$v) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
$refuse=static function(Closure $f)use($ok):void {
    try {$f();} catch (DomainException|JsonException) {$ok(true);return;}
    throw new RuntimeException('Unsafe preparation accepted');
};
$key='cc2007:'.str_repeat('a',48);$actor='secretaria';$inputHash=str_repeat('b',64);
$history=str_repeat('c',64);
$old=[2026,'11','ORIG'];$target=[2026,'12','DEST'];
$p=['schema'=>'UC071_EVIDENCE_CONTEXT_V1','status'=>'INDEPENDENT_APPROVAL_REQUIRED',
    'operation_key'=>$key,'actor'=>$actor,'origin'=>['enrollment_id'=>10,'idpag'=>101,'payment_cents'=>4000,'price_cents'=>6000],
    'destination'=>null,'input_hash'=>$inputHash,
    'intent'=>['input'=>['target'=>['year'=>2026,'month'=>'12','course'=>'DEST'],
        'draft'=>['expected'=>[8000,0,6000],'notes'=>'Fixture']],
        'amounts'=>['price'=>8000,'fee'=>0,'paid'=>4000]],
    'preparation_phase'=>null,'preparation_scope'=>null,'reserved_idpag'=>null,
    'receipt_candidates'=>['lot'=>['candidate_sha256'=>str_repeat('d',64)]],
    'unresolved_lots'=>[],'reservations'=>[],'receipt_fiscal_groups'=>[['current_invoice_uuid'=>null]],'source_edition'=>$old,'target_edition'=>$target,
    'target_edition_sha256'=>str_repeat('e',64),'source_fraction_sha256'=>$history,
    'source_fraction_requires_attestation'=>false];
$r=Packet::request($p);
$ok($r===['source_id'=>10,'source_idpag'=>101,'actor'=>$actor,'operation_key'=>$key,'input_hash'=>$inputHash]);
$a=['origin'=>10,'source_idpag'=>101,'actor'=>$actor,'operation_key'=>$key,'request_input_hash'=>$inputHash,
    'origin_kind'=>'COURSE_CHANGE','approved'=>true,'source_edition'=>$old,'target_edition'=>$target,
    'paid_cents'=>4000,'source_price_cents'=>6000,'destination_price_cents'=>8000,'destination_notes'=>'Fixture',
    'approval_ref'=>'approval-fixture','fiscal_evidence_ref'=>'fiscal-fixture','fiscal_action'=>'NONE',
    'fiscal_resolved'=>true,'requires_invoice_scope'=>false];
Packet::assertCandidate($p,$a);$ok(true);
foreach (['origin'=>11,'source_idpag'=>102,'actor'=>'different','operation_key'=>'different','request_input_hash'=>str_repeat('f',64),
    'paid_cents'=>3999,'source_price_cents'=>6001,'destination_price_cents'=>8001,'destination_notes'=>'Different',
    'source_edition'=>$target,'target_edition'=>$old,'fiscal_resolved'=>false,'fiscal_action'=>'VOID',
    'approval_ref'=>'','fiscal_evidence_ref'=>"bad\nref",'source_fraction_sha256'=>str_repeat('1',64)] as $f=>$v)
    $refuse(fn()=>Packet::assertCandidate($p,array_replace($a,[$f=>$v])));
foreach (['status'=>'REVIEW','preparation_phase'=>'PAID_DESTINATION_STAGED','destination'=>['enrollment_id'=>20],
    'unresolved_lots'=>['lot'],'reservations'=>['refund'],'receipt_candidates'=>[],'reserved_idpag'=>200] as $f=>$v)
    $refuse(fn()=>Packet::request(array_replace($p,[$f=>$v])));

$partial=$p;$partial['source_fraction_requires_attestation']=true;
$refuse(fn()=>Packet::assertCandidate($partial,$a));
Packet::assertCandidate($partial,$a+['source_fraction_sha256'=>$history]);$ok(true);

// Prior+new fee retained exactly, with the historical manual fiscal plan.
$fee=$p;$fee['receipt_fiscal_groups']=[['current_invoice_uuid'=>'11111111-1111-4111-8111-111111111111']];$fee['intent']['amounts']+=['fee_prior'=>500,'fee_increment'=>1000];$fee['intent']['amounts']['fee']=1500;
$fa=array_replace($a,['destination_price_cents'=>9500,'fiscal_plan'=>'MANUAL_REPLACEMENT',
    'fiscal_resolved'=>false,'requires_invoice_scope'=>true,'fee_prior_cents'=>500,'fee_increment_cents'=>1000]);
Packet::assertCandidate($fee,$fa);$ok(true);
$refuse(fn()=>Packet::assertCandidate(array_replace($fee,['receipt_fiscal_groups'=>[
    ['current_invoice_uuid'=>'11111111-1111-4111-8111-111111111111'],
    ['current_invoice_uuid'=>'22222222-2222-4222-8222-222222222222']]]),$fa));
$refuse(fn()=>Packet::assertCandidate(array_replace($fee,['receipt_fiscal_groups'=>[['current_invoice_uuid'=>null]]]),$fa));
$refuse(fn()=>Packet::assertCandidate(array_replace($p,['receipt_fiscal_groups'=>[['current_invoice_uuid'=>'11111111-1111-4111-8111-111111111111']]]),$a));

$refuse(fn()=>Packet::assertCandidate($fee,array_replace($fa,['fee_prior_cents'=>0,'fee_increment_cents'=>1500])));
$refuse(fn()=>Packet::assertCandidate($fee,array_replace($fa,['requires_invoice_scope'=>false])));
$refuse(fn()=>Packet::assertCandidate($fee,array_replace($fa,['fiscal_resolved'=>true])));
$refuse(fn()=>Packet::assertCandidate($p,$a+['fee_prior_cents'=>0,'fee_increment_cents'=>0]));

$scope=['schema'=>'PAID_COURSE_CHANGE_PREPARATION_V1','origin'=>10,'actor'=>$actor,'operation_key'=>$key,
    'approval_ref'=>$a['approval_ref'],'fiscal_evidence_ref'=>$a['fiscal_evidence_ref'],
    'source_edition'=>$old,'target_edition'=>$target,'source_idpag'=>101,'paid_cents'=>4000,
    'source_price_cents'=>6000,'destination_price_cents'=>9500,'requires_invoice_scope'=>true,
    'fee_prior_cents'=>500,'fee_increment_cents'=>1000,'fiscal_plan'=>'MANUAL_REPLACEMENT'];
foreach (['PAID_PREPARED','PAID_PAY_BLOCKED'] as $phase) {
    $prepared=array_replace($fee,['preparation_phase'=>$phase,'preparation_scope'=>$scope,'reserved_idpag'=>202]);
    Packet::assertCandidate($prepared,$fa);$ok(true);
    $refuse(fn()=>Packet::assertCandidate($prepared,array_replace($fa,['approval_ref'=>'renewed-but-different'])));
    $refuse(fn()=>Packet::request(array_replace($prepared,['reserved_idpag'=>101])));
}

// Unpaid fiscal staging is a distinct, signed plan, never a fake receipt.
// The actual candidate capture proves absence of money under the owner locks.
$zero=$fee;$zero['origin']['payment_cents']=0;
$zero['receipt_candidates']=[];$zero['source_documents']=[];
$zero['unpaid_no_money']=true;$zero['unpaid_legacy_invoice_present']=false;
$zero['intent']['amounts']=array_replace($fee['intent']['amounts'],[
    'paid'=>0,'due'=>9500,'destination_paid'=>0,'reserved_at_origin'=>0,'refund'=>0,'treatment'=>'']);
$za=array_replace($fa,['paid_cents'=>0,'fiscal_plan'=>'MANUAL_UNPAID_NEW','source_invoice'=>null]);
$ok(Packet::request($zero)===$r);
Packet::assertCandidate($zero,$za);$ok(true);
$refuse(fn()=>Packet::assertCandidate($zero,$fa));
$refuse(fn()=>Packet::assertCandidate($zero,array_replace($za,['source_invoice'=>'00000000-0000-4000-8000-000000000001'])));
foreach (['unpaid_no_money'=>false,'unpaid_legacy_invoice_present'=>true,'receipt_candidates'=>['unexpected'=>[]]] as $f=>$v)
    $refuse(fn()=>Packet::request(array_replace($zero,[$f=>$v])));
$invoice='00000000-0000-4000-8000-000000000001';
$priorDoc=['uuid_factura'=>$invoice,'historical'=>false,'issued_before_payment'=>true,
    'status'=>'BEFORE_PAYMENT_NO_CONFIRMED_CHARGE','attributed_charge_cents'=>null,'receipt_roots'=>[]];
$priorZero=array_replace($zero,['source_documents'=>[$priorDoc],'unpaid_legacy_invoice_present'=>true]);
$priorApproval=array_replace($za,['fiscal_plan'=>'MANUAL_UNPAID_REPLACEMENT','source_invoice'=>$invoice]);
Packet::assertCandidate($priorZero,$priorApproval);$ok(true);
$refuse(fn()=>Packet::assertCandidate($priorZero,$za));
foreach (['historical'=>true,'issued_before_payment'=>false,'status'=>'ATTRIBUTED_CHARGE','attributed_charge_cents'=>1] as $f=>$v)
    $refuse(fn()=>Packet::request(array_replace($priorZero,['source_documents'=>[array_replace($priorDoc,[$f=>$v])]])));
$refuse(fn()=>Packet::request(array_replace($priorZero,['source_documents'=>[$priorDoc,$priorDoc]])));
$zeroScope=array_replace($scope,['schema'=>'UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1','paid_cents'=>0,
    'fiscal_plan'=>'MANUAL_UNPAID_REPLACEMENT','source_invoice'=>$invoice]);
$preparedZero=array_replace($priorZero,['preparation_phase'=>'PAID_PAY_BLOCKED','preparation_scope'=>$zeroScope,'reserved_idpag'=>202]);
Packet::assertCandidate($preparedZero,$priorApproval);$ok(true);
$refuse(fn()=>Packet::assertCandidate($preparedZero,array_replace($priorApproval,['approval_ref'=>'new-ref'])));

$noFee=$priorZero;
$noFee['intent']['amounts']['fee']=0;$noFee['intent']['amounts']['due']=8000;
unset($noFee['intent']['amounts']['fee_prior'],$noFee['intent']['amounts']['fee_increment']);
$approvalNoFee=array_replace($priorApproval,['destination_price_cents'=>8000]);
unset($approvalNoFee['fee_prior_cents'],$approvalNoFee['fee_increment_cents']);
Packet::assertCandidate($noFee,$approvalNoFee);$ok(true);
$refuse(fn()=>Packet::request(array_replace($noFee,['source_documents'=>[],'unpaid_legacy_invoice_present'=>false])));
$refuse(fn()=>Packet::assertCandidate($noFee,$approvalNoFee+['fee_prior_cents'=>0,'fee_increment_cents'=>0]));

// Ephemeral test key only. No signing material used by the real CLI.
$private=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
if ($private===false) throw new RuntimeException('OpenSSL fixture unavailable');
$pem=openssl_pkey_get_details($private)['key'];
$now=1797850000;
$sign=static function(array $v,string $domain="PRISMA/DEV/COURSE_CHANGE/PREPARATION/1\n")use($private):array {
    $json=json_encode($v,JSON_THROW_ON_ERROR);
    if (!openssl_sign($domain.$json,$sig,$private,OPENSSL_ALGO_SHA256)) throw new RuntimeException('Test signature failed');
    return ['json'=>$json,'signature'=>base64_encode($sig)];
};
$envelope=['schema'=>'UC071_PREPARATION_APPROVAL_V1','issued'=>$now-10,'expires'=>$now+300,'approval'=>$a];
$record=$sign($envelope);
$ok(Packet::verify($r,$record,$pem,$now)===$a);
$refuse(fn()=>Packet::verify($r,$record,$pem,$now+301));
$refuse(fn()=>Packet::verify($r,$sign(array_replace($envelope,['expires'=>$now+901])),$pem,$now));
$refuse(fn()=>Packet::verify($r,$sign($envelope,"WRONG DOMAIN\n"),$pem,$now));
$refuse(fn()=>Packet::verify(array_replace($r,['source_idpag'=>102]),$record,$pem,$now));
$refuse(fn()=>Packet::verify($r,array_replace($record,['json'=>$record['json'].' ']),$pem,$now));
echo "PASS $n UC071 preparation packet assertions\n";
