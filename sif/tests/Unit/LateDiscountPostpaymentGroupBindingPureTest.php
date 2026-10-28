<?php

declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountPostpaymentGroupEvidenceService.php';

use Prisma\Sif\Service\LateDiscountPostpaymentGroupEvidenceService as Binding;

$payment = 'aaaaaaaa-1111-4222-8333-123456789012';
$group = [
    'status' => 'COMMERCIAL_APPROVAL_REVIEW',
    'id_insc' => 99,
    'idpag' => 441,
    'confirmed_charge_cents' => 5000,
    'target_recorded_allocation_cents' => 5000,
    'fingerprint' => str_repeat('a', 64),
    'reconciliation_complete' => false,
    'financial_effect_authorized' => false,
    'payer_party_key' => null,
    'available_surplus_cents' => null,
];
$approval = [
    'status' => 'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW',
    'id_insc' => 99,
    'idpag' => 441,
    'uuid_payment' => $payment,
    'approval_id' => 'APPROVAL-UC090-99',
    'source_ref' => 'SOURCE-UC090-99',
    'candidate_reduction_cents' => 2000,
    'snapshot_fingerprint' => str_repeat('b', 64),
    'reconciliation_complete' => false,
    'financial_effect_authorized' => false,
    'fiscal_effect_authorized' => false,
    'bank_payer_verified' => false,
    'payer_party_key' => null,
    'available_surplus_cents' => null,
];
$n = 0;
$ok = static function (bool $success, string $label) use (&$n): void {
    if (!$success) throw new RuntimeException('FAIL '.$label);
    ++$n;
};
$bad = static function (array $g, array $a, string $p, int $insc, string $label) use ($ok): void {
    try { Binding::bind($g, $a, $p, $insc); } catch (DomainException|InvalidArgumentException) {
        $ok(true, $label); return;
    }
    $ok(false, $label);
};
$r = Binding::bind($group, $approval, $payment, 99);
$ok($r['status']==='POSTPAY_COMMERCIAL_APPROVAL_FISCAL_AND_PAYER_REVIEW', 'postpay grant is distinct from prepay projection');
$ok($r['id_insc']===99 && $r['idpag']===441 && $r['uuid_payment']===$payment, 'identity and group remain bound');
$ok($r['candidate_reduction_cents']===2000, 'commercial reduction is not refundable amount');
$ok($r['target_recorded_allocation_cents']===5000, 'partial payment allocation is preserved');
$ok($r['group_status']==='COMMERCIAL_APPROVAL_REVIEW', 'group prepay source absence remains visible');
$ok(strlen($r['snapshot_fingerprint'])===64, 'combined snapshot fingerprint');
$ok($r['snapshot_fingerprint']===Binding::bind($group,$approval,$payment,99)['snapshot_fingerprint'], 'digest deterministic');
$ok($r['payer_party_key']===null && $r['bank_payer_verified']===false, 'bank owner remains unverified');
$ok($r['available_surplus_cents']===null && $r['reconciliation_complete']===false, 'no pretend surplus');
$ok($r['financial_effect_authorized']===false && $r['fiscal_effect_authorized']===false, 'no funds or fiscal action');
$g = $group;
$g['status'] = 'PAYER_IDENTITY_AND_FISCAL_REVIEW';
$ok(Binding::bind($g,$approval,$payment,99)['group_status']==='PAYER_IDENTITY_AND_FISCAL_REVIEW',
    'group with precise allocations still needs payer and fiscal review');
$g = $group;
$g['status'] = 'PAYMENT_GROUP_ATTRIBUTION_REVIEW';
$ok(Binding::bind($g,$approval,$payment,99)['group_status']==='PAYMENT_GROUP_ATTRIBUTION_REVIEW',
    'group with ambiguous invoice allocations still held');
$changes = [
    ['status','AWAITING_CHOICE','approval status must be explicitly postpayment'],
    ['id_insc',98,'no other enrollment accepted'],
    ['idpag',442,'no other IDPAG accepted'],
    ['uuid_payment','ffffffff-1111-4222-8333-123456789012','other payment disallowed'],
    ['candidate_reduction_cents',0,'only real reduction candidate'],
    ['candidate_reduction_cents','2000','exact integer cents only'],
    ['snapshot_fingerprint','broken','invalid frozen commercial hash'],
    ['reconciliation_complete',true,'approval reader cannot claim completion'],
    ['financial_effect_authorized',true,'approval reader cannot execute money'],
    ['fiscal_effect_authorized',true,'approval reader cannot authorize fiscal effect'],
    ['bank_payer_verified',true,'approval reader cannot assert bank payer'],
    ['payer_party_key','COMPANY_A','approval reader cannot assert payer'],
    ['available_surplus_cents',2000,'approval reader cannot assert surplus'],
];
foreach ($changes as [$key,$value,$label]) {
    $a = $approval; $a[$key] = $value;
    $bad($group,$a,$payment,99,$label);
}
$gchanges = [
    ['status','READY_TO_SETTLE','group cannot approve settlement'],
    ['id_insc',98,'group enrollment mismatch'],
    ['idpag',442,'group payment mismatch'],
    ['confirmed_charge_cents',0,'empty charge disallowed'],
    ['confirmed_charge_cents','5000','raw numeric string disallowed'],
    ['fingerprint','bad','invalid WEB-SIF fingerprint'],
    ['reconciliation_complete',true,'group cannot claim completion'],
    ['financial_effect_authorized',true,'group cannot execute money'],
    ['payer_party_key','COMPANY_A','group cannot infer payer'],
    ['available_surplus_cents',2000,'group cannot infer surplus'],
];
foreach ($gchanges as [$key,$value,$label]) {
    $g = $group; $g[$key] = $value;
    $bad($g,$approval,$payment,99,$label);
}
$bad($group,$approval,'ffffffff-1111-4222-8333-123456789012',99,'requested payment mismatch');
$bad($group,$approval,'payment-not-uuid',99,'malformed request payment rejected');
$bad($group,$approval,$payment,0,'invalid requested enrollment rejected');
$bad($group,$approval,$payment,98,'different requested enrollment rejected');
$ok(Binding::bind($group,$approval,$payment,99)['financial_effect_authorized']===false,
    'later replay still read only');
echo "UC090 postpayment group binding: {$n} PASS / 0 FAIL\n";
