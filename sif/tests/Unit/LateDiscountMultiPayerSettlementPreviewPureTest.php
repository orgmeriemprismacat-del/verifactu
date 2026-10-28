<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Service/LateDiscountMultiPayerSettlementPreview.php';
require_once __DIR__ . '/../../src/Service/LateDiscountUseCasePlanner.php';

use Prisma\Sif\Service\LateDiscountMultiPayerSettlementPreview;

$count = 0;
function ok(bool $value, string $description): void {
    global $count;
    if (!$value) throw new RuntimeException('FAIL ' . $description);
    ++$count;
}
function rejects(callable $operation, string $description): void {
    try { $operation(); } catch (InvalidArgumentException|DomainException|TypeError $e) {
        ok(true, $description); return;
    }
    throw new RuntimeException('FAIL expected rejection: ' . $description);
}
$preview = new LateDiscountMultiPayerSettlementPreview();
$a = '11111111-1111-4111-8111-111111111111';
$b = '22222222-2222-4222-8222-222222222222';
$c = '33333333-3333-4333-8333-333333333333';
$d = '44444444-4444-4444-8444-444444444444';
$line = ['line_ref'=>'F1-L1','id_insc'=>42,'invoice_uuid'=>$a,
    'net_before_cents'=>10000,'net_after_cents'=>8000];
$lot = ['uuid_movement'=>$b,'uuid_payment'=>$c,'line_ref'=>'F1-L1',
    'payer_party_key'=>'COMPANY-1','paid_cents'=>10000,'reversed_cents'=>0,
    'refunded_cents'=>0,'credited_cents'=>0];
$x = $preview->preview([$line], [$lot], 2000);
ok($x['candidate_surplus_cents'] === 2000, '100 paid / 80 after => 20 candidate');
ok($x['remaining_debt_cents'] === 0, 'no pending debt');
ok($x['by_payer']['COMPANY-1']['candidate_surplus_cents'] === 2000, 'single payer, display only');
ok(!$x['financial_effect_authorized'] && !$x['fiscal_effect_authorized'] && !$x['payer_verified'], 'never authorize');
ok($x['status'] === 'CANDIDATE_ONLY_REVIEW', 'always review');
$partial = $lot; $partial['paid_cents'] = 5000;
$x = $preview->preview([$line], [$partial], 2000);
ok($x['remaining_debt_cents'] === 3000, 'partial payment leaves debt 30');
ok($x['candidate_surplus_cents'] === 0, 'partial payment cannot earn 20 refund');
$second = $lot; $second['uuid_movement'] = $d; $second['uuid_payment'] = $a;
$first = $partial; $first['paid_cents'] = 6000; $second['paid_cents'] = 4000;
$x = $preview->preview([$line], [$first, $second], 2000);
ok($x['candidate_surplus_cents'] === 2000, 'two fractions of same payer');
ok(count($x['line_results']['F1-L1']['payment_uuids']) === 2, 'separate CHARGEs preserved');
$permuted = $preview->preview([$line], [$second, $first], 2000);
ok($x['preview_input_fingerprint'] === $permuted['preview_input_fingerprint'], 'stable replay for reversed lot order');
$second['payer_party_key'] = 'CLIENT-2';
$x = $preview->preview([$line], [$first, $second], 2000);
ok($x['status'] === 'SHARED_LINE_PAYER_ALLOCATION_REVIEW', 'no synthetic split between payers');
ok($x['unallocated_shared_surplus_cents'] === 2000, 'surplus remains unassigned');
ok($x['by_payer'] === [], 'neither payer receives inferred surplus');
$refunded = $lot; $refunded['refunded_cents'] = 1000;
$x = $preview->preview([$line], [$refunded], 2000);
ok($x['candidate_surplus_cents'] === 1000, 'already refunded ten accounted');
$credited = $lot; $credited['credited_cents'] = 2000;
$x = $preview->preview([$line], [$credited], 2000);
ok($x['candidate_surplus_cents'] === 0, 'already issued credit cannot be repeated');
$reversed = $lot; $reversed['reversed_cents'] = 1000;
$x = $preview->preview([$line], [$reversed], 2000);
ok($x['candidate_surplus_cents'] === 1000, 'reversed funds not counted as paid');
$otherLine=['line_ref'=>'F2-L1','id_insc'=>42,'invoice_uuid'=>$d,
    'net_before_cents'=>5000,'net_after_cents'=>5000];
$otherLot=$lot; $otherLot['uuid_movement']=$a; $otherLot['uuid_payment']=$d;
$otherLot['line_ref']='F2-L1'; $otherLot['paid_cents']=3000;
$x = $preview->preview([$line,$otherLine], [$lot,$otherLot],2000);
ok($x['candidate_surplus_cents'] === 2000 && $x['remaining_debt_cents'] === 2000, 'no netting debt in other invoice');
ok($x['by_payer']['COMPANY-1']['status'] === 'MIXED_DEBT_AND_SURPLUS_REVIEW', 'mixed state escalates');
ok(count($x['by_payer']['COMPANY-1']['invoices']) === 2, 'two invoices retained');
$x = $preview->preview([$line], [],2000);
ok($x['remaining_debt_cents'] === 8000 && $x['candidate_surplus_cents'] === 0, 'no funds is debt only');
rejects(fn()=>$preview->preview([$line],[$lot],1999), 'discount must match frozen lines');
rejects(fn()=>$preview->preview([$line,$line],[$lot],2000), 'duplicate line');
rejects(fn()=>$preview->preview([$line],[$lot,$lot],2000), 'duplicate movement');
$foreign=$lot; $foreign['line_ref']='UNKNOWN';
rejects(fn()=>$preview->preview([$line],[$foreign],2000), 'foreign line source');
$bad=$lot; $bad['paid_cents']=10000.0;
rejects(fn()=>$preview->preview([$line],[$bad],2000), 'float must never be rounded');
$bad=$lot; $bad['refunded_cents']=10001;
rejects(fn()=>$preview->preview([$line],[$bad],2000), 'over-refund denied');
$bad=$lot; $bad['reversed_cents']=1000; $bad['refunded_cents']=1000;
rejects(fn()=>$preview->preview([$line],[$bad],2000), 'reversal+refund on same lot requires review');
$bad=$lot; $bad['paid_cents']=10001;
rejects(fn()=>$preview->preview([$line],[$bad],2000), 'overpaid beyond frozen line rejected');
$bad=$lot; $bad['uuid_movement']='not-a-uuid';
rejects(fn()=>$preview->preview([$line],[$bad],2000), 'invalid movement UUID');
$conflict=$lot; $conflict['uuid_movement']=$d; $conflict['payer_party_key']='CLIENT-2';
rejects(fn()=>$preview->preview([$line],[$lot,$conflict],2000), 'one payment cannot claim two payers');
rejects(fn()=>$preview->preview([],[$lot],2000), 'missing frozen scope');
rejects(fn()=>$preview->preview([$line],[$lot],0), 'zero approved discount');
rejects(fn()=>$preview->preview([$line],[$lot],2000.0), 'approved discount must be int');

$planner = (new ReflectionClass(\Prisma\Sif\Service\LateDiscountUseCasePlanner::class))
    ->newInstanceWithoutConstructor();
$fromPlanner = $planner->afterPaymentWithFundLots([$line], [$lot], 2000);
ok($fromPlanner['candidate_surplus_cents'] === 2000
    && $fromPlanner['financial_effect_authorized'] === false, 'UC090 planner uses safe N:M preview');

echo "$count PASS / 0 FAIL\n";
