<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Service/LateDiscountCanonicalOutcomePolicy.php';

use Prisma\Sif\Service\LateDiscountCanonicalOutcomePolicy;

$checks=0;
$ok=static function(bool $condition,string $reason)use(&$checks):void{
    if(!$condition)throw new RuntimeException('UC090 terminal policy FAIL: '.$reason);
    ++$checks;
};
$reject=static function(callable $fn,string $reason)use($ok):void{
    try{$fn();}catch(DomainException $e){$ok(true,$reason);return;}
    throw new RuntimeException('UC090 terminal policy expected rejection: '.$reason);
};
$h=str_repeat('a',64);
$j=str_repeat('b',64);
$k=str_repeat('c',64);
$case='UC090-CASE-1';
$choice=[
 'status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT','case_id'=>$case,
 'choice'=>'REFUND','payer_party_key'=>'COMPANY:1','choice_payload_hash'=>$h,
 'source_fingerprint'=>$j,'consent_evidence_hash'=>$k,
 'consent_evidence_ref'=>'private/consent1', 'amount_cents'=>2000,
];
$fiscal=[
 'correction_confirmed'=>true,'approval_case_id'=>$case,
 'correction_fingerprint'=>$k,'invoice_scope_fingerprint'=>$h,
 'has_untreated_invoices'=>false,
];
$payer=[
 'owner_verified'=>true,'consent_verified'=>true,'source_fingerprint'=>$j,
 'payer_party_key'=>'COMPANY:1','consent_evidence_hash'=>$k,
 'selected_fund_lots_fingerprint'=>$j,'selected_fund_lots_complete'=>true,
];
$uuid1='11111111-1111-4111-8111-111111111111';
$uuid2='22222222-2222-4222-8222-222222222222';
$ref=[
 'result_uuid'=>$uuid1,'idempotency_key'=>'UC090|CASE:'.$case.'|REFUND:1',
 'amount_cents'=>2000,'payer_party_key'=>'COMPANY:1','choice_payload_hash'=>$h,
 'source_fingerprint'=>$j,'canonical_receipt_hash'=>$h,'canonical_ledger_verified'=>true,
 'movement_type'=>'REFUND_EXIT','external_refund_confirmed'=>true,
 'source_payment_owner_verified'=>true,'bank_confirmation_hash'=>$k,
];
$policy=new LateDiscountCanonicalOutcomePolicy();
$r=$policy->confirm($choice,$fiscal,$payer,[$ref]);
$ok($r['status']==='CANONICAL_EFFECTS_VERIFIED','confirmed result only after evidence');
$ok($r['amount_cents']===2000,'full exact cents');
$ok($r['result_uuids']===[$uuid1],'canonical ref retained');
$ok($r['financial_effect_authorized']===false,'never request second movement');
$ok(strlen($r['certificate_hash'])===64,'immutable certificate hash');
$second=$ref;
$second['result_uuid']=$uuid2;
$second['amount_cents']=1000;
$second['idempotency_key']='UC090|CASE:'.$case.'|REFUND:2';
$second['bank_confirmation_hash']=$j;
$first=$ref;$first['amount_cents']=1000;
$s=$policy->confirm($choice,$fiscal,$payer,[$second,$first]);
$t=$policy->confirm($choice,$fiscal,$payer,[$first,$second]);
$ok($s['certificate_hash']===$t['certificate_hash'],'order independent terminal replay');
$ok(count($s['result_uuids'])===2,'two verified refunds');
$bad=$first;$bad['bank_confirmation_hash']=$k;
$reject(fn()=>$policy->confirm($choice,$fiscal,$payer,[$first,$bad]),'duplicate result rejected');
$bad=$second;$bad['bank_confirmation_hash']=$k;
$reject(fn()=>$policy->confirm($choice,$fiscal,$payer,[$first,$bad]),'same bank confirmation rejected');
$bad=$ref;$bad['amount_cents']=2001;
$reject(fn()=>$policy->confirm($choice,$fiscal,$payer,[$bad]),'over refund');
$bad=$ref;$bad['amount_cents']=1999;
$reject(fn()=>$policy->confirm($choice,$fiscal,$payer,[$bad]),'partial financial effect cannot close');
$bad=$ref;$bad['external_refund_confirmed']=false;
$reject(fn()=>$policy->confirm($choice,$fiscal,$payer,[$bad]),'unconfirmed external refund');
$bad=$ref;$bad['canonical_ledger_verified']=false;
$reject(fn()=>$policy->confirm($choice,$fiscal,$payer,[$bad]),'unverified ledger');
$bad=$ref;$bad['idempotency_key']='EXTERNAL-ANOTHER-CASE';
$reject(fn()=>$policy->confirm($choice,$fiscal,$payer,[$bad]),'idempotency must belong to case');
$bad=$ref;$bad['payer_party_key']='STUDENT';
$reject(fn()=>$policy->confirm($choice,$fiscal,$payer,[$bad]),'different payer denied');
$bad=$ref;$bad['source_fingerprint']=$h;
$reject(fn()=>$policy->confirm($choice,$fiscal,$payer,[$bad]),'drifted source denied');
$bad=$choice;$bad['status']='AWAITING_CHOICE';
$reject(fn()=>$policy->confirm($bad,$fiscal,$payer,[$ref]),'no choice => no payout');
$bad=$payer;$bad['owner_verified']=false;
$reject(fn()=>$policy->confirm($choice,$fiscal,$bad,[$ref]),'owner unknown denied');
$bad=$payer;$bad['selected_fund_lots_complete']=false;
$reject(fn()=>$policy->confirm($choice,$fiscal,$bad,[$ref]),'unresolved shared lots denied');
$bad=$fiscal;$bad['correction_confirmed']=false;
$reject(fn()=>$policy->confirm($choice,$bad,$payer,[$ref]),'fiscal correction not confirmed');
$bad=$fiscal;$bad['has_untreated_invoices']=true;
$reject(fn()=>$policy->confirm($choice,$bad,$payer,[$ref]),'other invoice not treated');
$creditChoice=$choice;$creditChoice['choice']='CREDIT_BALANCE';
$credit=$ref;
$credit['movement_type']='CREDIT_CREATE';
$credit['credit_persisted']=true;
$credit['holder_verified']=true;
$credit['uuid_credit']=$uuid2;
unset($credit['external_refund_confirmed'],$credit['bank_confirmation_hash'],$credit['source_payment_owner_verified']);
$r=$policy->confirm($creditChoice,$fiscal,$payer,[$credit]);
$ok($r['choice']==='CREDIT_BALANCE','canonical credit alternative');
$bad=$credit;$bad['holder_verified']=false;
$reject(fn()=>$policy->confirm($creditChoice,$fiscal,$payer,[$bad]),'wrong credit holder denied');
$bad=$credit;$bad['credit_persisted']=false;
$reject(fn()=>$policy->confirm($creditChoice,$fiscal,$payer,[$bad]),'unpersisted credit denied');
$bad=$credit;$bad['movement_type']='REFUND_EXIT';
$reject(fn()=>$policy->confirm($creditChoice,$fiscal,$payer,[$bad]),'no refund under credit choice');
$bad=$ref;
$reject(fn()=>$policy->confirm($creditChoice,$fiscal,$payer,[$bad]),'no mixing credit with refund');
$reject(fn()=>$policy->confirm($choice,$fiscal,$payer,[]),'no empty closure');
echo "{$checks} PASS / 0 FAIL\n";
