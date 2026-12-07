<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/src/Service/LateDiscountPaymentGroupEvidenceService.php';

use Prisma\Sif\Service\LateDiscountPaymentGroupEvidenceService as Service;

$payment = 'aaaaaaaa-1111-4222-8333-123456789012';
$group = [
    'status'=>'PAYER_IDENTITY_AND_FISCAL_REVIEW', 'id_insc'=>101, 'idpag'=>441,
    'fingerprint'=>str_repeat('a',64), 'reconciliation_complete'=>false,
    'financial_effect_authorized'=>false, 'payer_party_key'=>null, 'available_surplus_cents'=>null,
];
$payer = [
    'uuid_payment'=>$payment,'uuid_operation'=>'bbbbbbbb-1111-4222-8333-123456789012',
    'status'=>'DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED',
    'declared_payer_party_key'=>'COMPANY:ABC', 'snapshot_fingerprint'=>str_repeat('b',64),
    'bank_payer_verified'=>false,'reconciliation_complete'=>false,
    'financial_effect_authorized'=>false,'payer_party_key'=>null,'available_surplus_cents'=>null,
];
$n=0;
$ok = static function(bool $v,string $label) use (&$n): void {if (!$v) throw new RuntimeException('FAIL '.$label);$n++;};
$bad = static function(array $g,array $p,string $id,string $label) use($ok): void {
    try {Service::bindDeclaredPayer($g,$p,$id);} catch(DomainException) {$ok(true,$label);return;}
    $ok(false,$label);
};
$result=Service::bindDeclaredPayer($group,$payer,$payment);
$ok($result['status']==='DECLARED_PAYER_BANK_AND_FISCAL_REVIEW','declared payer can only be reviewed');
$ok($result['declared_payer_party_key']==='COMPANY:ABC','declared candidate');
$ok($result['payer_party_key']===null && $result['bank_payer_verified']===false,'bank not verified');
$ok($result['financial_effect_authorized']===false,'not a transfer');
$ok($result['reconciliation_complete']===false && $result['available_surplus_cents']===null,'no surplus');
$ok(strlen($result['snapshot_fingerprint'])===64,'combined fingerprint');
$ok(Service::bindDeclaredPayer($group,$payer,$payment)['snapshot_fingerprint']===$result['snapshot_fingerprint'],'stable');
$g=$group;$g['status']='COMMERCIAL_APPROVAL_REVIEW';
$ok(Service::bindDeclaredPayer($g,$payer,$payment)['declared_payer_party_key']===null,'no late discount approval means no payer shortcut');
$g=$group;$g['status']='PAYMENT_GROUP_ATTRIBUTION_REVIEW';
$ok(Service::bindDeclaredPayer($g,$payer,$payment)['status']==='PAYER_OR_FISCAL_REVIEW','incomplete group holds');
$p=$payer;$p['status']='PAYER_LINK_PROVENANCE_REVIEW';
$ok(Service::bindDeclaredPayer($group,$p,$payment)['declared_payer_party_key']===null,'link conflict holds');
$p=$payer;$p['uuid_payment']='ffffffff-1111-4222-8333-123456789012';
$bad($group,$p,$payment,'different payment');
$p=$payer;$p['bank_payer_verified']=true;
$bad($group,$p,$payment,'forged bank proof');
$p=$payer;$p['payer_party_key']='COMPANY:ABC';
$bad($group,$p,$payment,'forged confirmed payer');
$p=$payer;$p['available_surplus_cents']=2000;
$bad($group,$p,$payment,'forged surplus');
$p=$payer;$p['snapshot_fingerprint']='invalid';
$bad($group,$p,$payment,'missing payer hash');
$g=$group;$g['reconciliation_complete']=true;
$bad($g,$payer,$payment,'premature settlement');
$g=$group;$g['fingerprint']='invalid';
$bad($g,$payer,$payment,'invalid group fingerprint');
$p=$payer;$p['declared_payer_party_key']='../invalid';
$bad($group,$p,$payment,'malformed candidate');
$p=$payer;
$p['operational_payer']=['type'=>'ENTITY','ref'=>'DOC-SHA256:'.str_repeat('c',64)];
$p['operational_payer_source']='PAY_CHECKOUT_DECLARED';
$p['payment_operation_link_source']='FROZEN_RECEIPT_INTENT';
$bound=Service::bindDeclaredPayer($group,$p,$payment);
$ok($bound['operational_payer']===$p['operational_payer'],'group retains original checkout payer');
$ok($bound['operational_payer_source']==='PAY_CHECKOUT_DECLARED','group preserves provenance');
$ok($bound['payer_party_key']===null && $bound['financial_effect_authorized']===false,'declared identity grants no payout');
$p['payment_operation_link_source']='PRIMARY_PAYMENT_POINTER';
$bad($group,$p,$payment,'mutable primary pointer cannot substitute frozen checkout');
$p['payment_operation_link_source']='FROZEN_RECEIPT_INTENT';
$p['operational_payer']['ref']='raw-document';
$bad($group,$p,$payment,'raw identity is not carried by evidence binder');
$p=$payer;$p['operational_payer_source']='PAY_CHECKOUT_DECLARED';
$bad($group,$p,$payment,'provenance without identity rejected');
echo "UC090 payer-group binding: {$n} PASS / 0 FAIL\n";
