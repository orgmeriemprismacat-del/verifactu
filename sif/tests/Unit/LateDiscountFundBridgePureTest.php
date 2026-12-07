<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountWebSifEvidenceBridge.php';

use Prisma\Sif\Service\LateDiscountWebSifEvidenceBridge;

$base = [
    'id_insc' => 101,
    'composite_fingerprint' => str_repeat('a', 64),
    'reconciliation_complete' => false,
    'financial_effect_authorized' => false,
];
$fund = [
    'id_insc' => 101,
    'status' => 'REVIEW_REQUIRED',
    'snapshot_fingerprint' => str_repeat('b', 64),
    'external_allocated_cents' => 10000,
    'refund_exit_recorded_cents' => 2000,
    'credit_created_cents' => 1000,
    'net_internal_transfer_cents' => 500,
    'contains_unclassified_movement' => false,
    'reconciliation_complete' => false,
    'bank_refund_verified' => false,
    'payer_party_key' => null,
    'available_surplus_cents' => null,
    'financial_effect_authorized' => false,
];
$n = 0;
$assert = static function(bool $pass,string $label) use (&$n):void {
    if (!$pass) throw new RuntimeException('FAIL ' . $label);
    ++$n;
};
$reject = static function(array $preview,array $ledger,string $label) use($assert):void {
    try {
        LateDiscountWebSifEvidenceBridge::bindFundEvidence($preview,$ledger,101);
    } catch (DomainException) {
        $assert(true,$label);
        return;
    }
    $assert(false,$label);
};
$result=LateDiscountWebSifEvidenceBridge::bindFundEvidence($base,$fund,101);
$assert($result['funds_review']['external_allocated_cents']===10000,'external cents');
$assert($result['funds_review']['refund_exit_recorded_cents']===2000,'refunded cents');
$assert($result['funds_review']['credit_created_cents']===1000,'credit cents');
$assert($result['funds_review']['net_internal_transfer_cents']===500,'transfers separate');
$assert($result['financial_effect_authorized']===false,'no money authorized');
$assert($result['reconciliation_complete']===false,'no fake completion');
$assert($result['composite_fingerprint']!==$base['composite_fingerprint'],'fund fingerprint added');
$assert(LateDiscountWebSifEvidenceBridge::bindFundEvidence($base,$fund,101)['composite_fingerprint']===$result['composite_fingerprint'],'stable fingerprint');
foreach([
    ['id_insc',102], ['status','DONE'], ['snapshot_fingerprint','invalid'],
    ['bank_refund_verified',true], ['reconciliation_complete',true],
    ['financial_effect_authorized',true], ['payer_party_key','USER_1'],
    ['available_surplus_cents',2000], ['external_allocated_cents',-1],
    ['refund_exit_recorded_cents','20.00'], ['credit_created_cents',null],
    ['net_internal_transfer_cents','-500'], ['contains_unclassified_movement','false'],
] as [$field,$value]) {
    $candidate=$fund;
    $candidate[$field]=$value;
    $reject($base,$candidate,'reject invalid fund '. $field);
}
$p=$base;$p['financial_effect_authorized']=true;
$reject($p,$fund,'reject preview authorization');
$p=$base;$p['id_insc']=102;
$reject($p,$fund,'reject different enrollment');
echo "UC090 fund bridge binding: {$n} PASS / 0 FAIL\n";
