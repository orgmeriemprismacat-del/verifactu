<?php

declare(strict_types=1);

// UC-088 exact per-payment fiscal scope from already SIF-locked commercial lines.
// No bank order, MySQL connection, writes, fiscal issuance or AEAT.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedPaymentFiscalRecipientScopePolicy as Scope;

$n = 0;
$check = static function (bool $value, string $label) use (&$n): void {
    if (!$value) throw new RuntimeException("UC-088 payment-scope FAIL: {$label}");
    ++$n;
};
$deny = static function (callable $action, int $code, string $label) use ($check): void {
    try {
        $action();
    } catch (SifException $e) {
        $check($e->getCode() === $code, $label . ' code');
        return;
    }
    throw new RuntimeException("UC-088 payment-scope FAIL: accepted {$label}");
};
$a = 'NIF:A11111111';
$b = 'NIF:B22222222';
$u1 = '11111111-1111-4111-8111-111111111111';
$u2 = '22222222-2222-4222-8222-222222222222';
$u3 = '33333333-3333-4333-8333-333333333333';
$all = [
    ['id_insc' => 11, 'uuid_line' => $u1, 'recipient_key' => $a, 'pending_amount' => '100.00'],
    ['id_insc' => 12, 'uuid_line' => $u2, 'recipient_key' => $b, 'pending_amount' => '100.00'],
    ['id_insc' => 13, 'uuid_line' => $u3, 'recipient_key' => $a, 'pending_amount' => '50.00'],
];
$first = Scope::plan(71, $a, '100.00', [11], $all);
$check($first['idpag'] === 71 && $first['recipient_key'] === $a
    && $first['selected_inscription_ids'] === [11]
    && $first['receipt_amount'] === '100.00', 'first payment preserves same IDPAG and chosen recipient');
$check($first['available_amount'] === '100.00' && $first['remaining_selected_after'] === '0.00'
    && $first['selected_line_uuids'] === [$u1], 'first payment covers only its fiscal line');
$second = Scope::plan(71, $b, '100.00', [12], $all);
$check($second['idpag'] === $first['idpag'] && $second['recipient_key'] !== $first['recipient_key']
    && $second['selected_line_uuids'] === [$u2], 'second payment can use another receptor under same IDPAG');
$partial = Scope::plan(71, $a, '25.01', [13], $all);
$check($partial['available_amount'] === '50.00'
    && $partial['remaining_selected_after'] === '24.99'
    && $partial['receipt_amount'] === '25.01', 'exact partial cents remain scoped to selected recipient');
$twoSame = Scope::plan(71, $a, '120.00', [13, 11], $all);
$check($twoSame['selected_inscription_ids'] === [11, 13]
    && $twoSame['selected_line_uuids'] === [$u1, $u3]
    && $twoSame['available_amount'] === '150.00'
    && $twoSame['remaining_selected_after'] === '30.00',
    'same recipient may cover several purchases without changing IDPAG');
$check($twoSame['line_allocations'] === [
    ['uuid_line' => $u1, 'id_insc' => 11, 'amount' => '100.00'],
    ['uuid_line' => $u3, 'id_insc' => 13, 'amount' => '20.00'],
], 'one shared recipient fraction routes exactly 100+20 without rounding');
$check($partial['line_allocations'] === [
    ['uuid_line' => $u3, 'id_insc' => 13, 'amount' => '25.01'],
], 'partial fraction creates exact per-line allocation');
$check(Scope::plan(71, $a, '120.00', [11, 13], array_reverse($all)) === $twoSame,
    'stable result independent of source row order');
$partlyInvoiced = $all;
$partlyInvoiced[] = [
    'id_insc' => 11, 'uuid_line' => '44444444-4444-4444-8444-444444444444',
    'recipient_key' => $a, 'pending_amount' => '0.00',
];
$zeroPast = Scope::plan(71, $a, '25.00', [11], $partlyInvoiced);
$check($zeroPast['selected_line_uuids'] === [$u1]
    && $zeroPast['available_amount'] === '100.00',
    'already fully covered line must never become a new payment allocation');
$deny(fn () => Scope::plan(71, $a, '200.00', [11, 12], $all), 409, 'one CHARGE spanning receptors A and B');
$deny(fn () => Scope::plan(71, $b, '100.00', [11], $all), 409, 'confirmed billing different from selected fiscal owner');
$deny(fn () => Scope::plan(71, $a, '100.01', [11], $all), 409, 'selected balance exceeded');
$deny(fn () => Scope::plan(71, $a, '100.00', [14], $all), 409, 'unknown enrollment');
$deny(fn () => Scope::plan(71, $a, '1.00', [11, 11], $all), 422, 'duplicate selected enrollment');
$deny(fn () => Scope::plan(71, $a, '1.00', ['11'], $all), 422, 'string enrollment id');
$deny(fn () => Scope::plan(0, $a, '1.00', [11], $all), 422, 'invalid IDPAG');
$deny(fn () => Scope::plan(71, 'NIF:a11111111', '1.00', [11], $all), 422, 'noncanonical recipient');
$deny(fn () => Scope::plan(71, $a, 1.0, [11], $all), 422, 'float money');
$deny(fn () => Scope::plan(71, $a, '1.001', [11], $all), 422, 'subcent money');
$deny(fn () => Scope::plan(71, $a, '0.00', [11], $all), 422, 'zero payment');
$bad = $all; $bad[1]['uuid_line'] = strtoupper($u1);
$deny(fn () => Scope::plan(71, $a, '100.00', [11], $bad), 409, 'duplicated locked UUID case-insensitive');
$bad = $all; $bad[2]['id_insc'] = 12;
$deny(fn () => Scope::plan(71, $a, '100.00', [11], $bad), 409, 'one inscription has conflicting fiscal recipients');
$bad = $all; $bad[0]['pending_amount'] = '1e2';
$deny(fn () => Scope::plan(71, $a, '1.00', [11], $bad), 422, 'scientific SIF pending balance');
$bad = $all; $bad[0]['pending_amount'] = '-1.00';
$deny(fn () => Scope::plan(71, $a, '1.00', [11], $bad), 422, 'negative pending balance');
$bad = $all; $bad[0]['pending_amount'] = '0.00';
$deny(fn () => Scope::plan(71, $a, '1.00', [11], $bad), 409, 'fully paid selection cannot be charged again');
$bad = $all; $bad[2]['uuid_line'] = 'malformed';
$deny(fn () => Scope::plan(71, $a, '1.00', [11], $bad), 422, 'invalid unselected locked evidence');
$onePlan = [
    'required_charge_count' => 1,
    'existing_invoice_allocations' => [['recipient_key' => $a, 'amount' => '30.00']],
    'new_invoice_partitions' => [['recipient_key' => $a, 'amount' => '70.00']],
    'enrollment_allocations' => [
        ['recipient_key' => $a, 'amount' => '50.00'],
        ['recipient_key' => $a, 'amount' => '50.00'],
    ],
];
Scope::assertOneRecipientSettlementPlan($onePlan);
$check(true, 'one payment can reference multiple fiscal documents of the same recipient');
$twoReceivers = $onePlan;
$twoReceivers['enrollment_allocations'][1]['recipient_key'] = $b;
$deny(fn () => Scope::assertOneRecipientSettlementPlan($twoReceivers), 409,
    'legacy partition plan with distinct recipients cannot become one CHARGE');
$missing = $onePlan;
unset($missing['new_invoice_partitions']);
$deny(fn () => Scope::assertOneRecipientSettlementPlan($missing), 422, 'missing invoice partition section');
$badCharge = $onePlan;
$badCharge['required_charge_count'] = 2;
$deny(fn () => Scope::assertOneRecipientSettlementPlan($badCharge), 422, 'unsupported two-charge plan');
echo "UC-088 single fiscal recipient per payment scope: {$n} PASS, 0 FAIL (pure, no DB)\n";
