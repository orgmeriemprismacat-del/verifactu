<?php

declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountSettlementPreview.php';

use Prisma\Sif\Service\LateDiscountSettlementPreview;

$p = new LateDiscountSettlementPreview();
$n = 0;
$check = static function (bool $ok, string $msg) use (&$n): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $msg);
    ++$n;
};
$bad = static function (array $rows, string $msg) use ($p, $check): void {
    try { $p->preview($rows); }
    catch (InvalidArgumentException|DomainException) { $check(true, $msg); return; }
    $check(false, $msg);
};
$line = static fn(string $ref, int $insc, string $payer, string $base, string $old, string $new,
    string $paid, string $refund='0.00', string $credit='0.00') => [
    'line_ref'=>$ref,'id_insc'=>$insc,'payer_party_key'=>$payer,'base'=>$base,
    'discount_before'=>$old,'discount_after'=>$new,'paid_allocated'=>$paid,
    'already_refunded'=>$refund,'already_credited'=>$credit,
];
$part = $p->preview([$line('L1',11,'PERSON_A','100.00','0.00','20.00','50.00')]);
$check($part['remaining_debt_cents']===3000,'partial payment reduces debt only');
$check($part['candidate_surplus_cents']===0,'partial payment has no surplus');
$check($part['discount_reduction_cents']===2000,'exact reduction');
$check($part['financial_effect_authorized']===false,'pure function never authorizes money');
$full = $p->preview([$line('L1',11,'PERSON_A','100.00','0.00','20.00','100.00')]);
$check($full['candidate_surplus_cents']===2000,'fully paid surplus');
$check($full['remaining_debt_cents']===0,'fully paid no debt');
$paidBack = $p->preview([$line('L1',11,'PERSON_A','100.00','0.00','20.00','100.00','5.00','5.00')]);
$check($paidBack['candidate_surplus_cents']===1000,'already settled deducted');
$combined = $p->preview([
    $line('A',11,'SCHOOL','100.00','0.00','20.00','100.00'),
    $line('B',12,'PERSON_B','80.00','0.00','10.00','50.00'),
]);
$check(count($combined['by_payer'])===2,'mixed payers are not collapsed');
$check($combined['by_payer']['SCHOOL']['candidate_surplus_cents']===2000,'school payer retains right');
$check($combined['by_payer']['PERSON_B']['remaining_debt_cents']===2000,'student debt separate');
$check($combined['candidate_surplus_cents']===2000,'group aggregate only advisory');
$check($combined['status']==='REVIEW_REQUIRED','mandatory downstream review');
$bad([],'empty line list');
$bad(array_fill(0,201,$line('L',1,'P','10.00','0.00','1.00','10.00')),'too many lines');
$bad([$line('L',1,'P','10.00','0.00','1.00','10.00'),$line('L',2,'P','10.00','0.00','1.00','10.00')],'duplicate line');
$bad([$line('L',0,'P','10.00','0.00','1.00','10.00')],'invalid enrollment');
$bad([$line('L',1,'','10.00','0.00','1.00','10.00')],'no payer');
$bad([$line('L',1,'P','10.00','5.00','1.00','10.00')],'cannot increase charge by removing discount');
$bad([$line('L',1,'P','10.00','5.00','11.00','5.00')],'discount exceeds base');
$bad([$line('L',1,'P','10.00','0.00','2.00','11.00')],'overpayment requires manual reconciliation');
$bad([$line('L',1,'P','10.00','0.00','2.00','10.00','5.00')],'refund already exceeds surplus');
$bad([$line('L',1,'P','10.00','0.00','2.00','10.00','1.00','2.00')],'combined settlements exceed surplus');
$bad([$line('L',1,'P','10.00','0.00','2.00','10.00','0.000')],'precision strict');
$bad([$line('L',1,'P','10.00','0.00','2.00','10.00','-1.00')],'no negative refunds');
$bad([$line('L',1,'P','10.00','0.00','2.00','10.00','0.00','100.00')],'credit cannot exceed payments');
$bad([array_merge($line('L',1,'P','10.00','0.00','2.00','10.00'),['paid_allocated'=>10.0])],'float not accepted');
echo "UC090 settlement preview: {$n} PASS / 0 FAIL\n";
