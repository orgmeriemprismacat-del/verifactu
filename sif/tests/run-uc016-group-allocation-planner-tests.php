<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupPaymentAllocationPlanner;

$planner = new GroupPaymentAllocationPlanner();
$twoLines = [
    ['id_insc' => 802, 'amount' => '100.00'],
    ['id_insc' => 801, 'amount' => '100.00'],
];

$tests = [
    'first 80 of 200 attributed to lowest ID' => static function () use ($planner, $twoLines): void {
        $p = $planner->plan($twoLines, '0.00', '80.00');
        same('200.00', $p['invoice_total']);
        same('80.00', $p['payment_amount']);
        same([['id_insc' => 801, 'amount' => '80.00', 'attributed_before' => '0.00', 'attributed_after' => '80.00']], $p['allocations']);
    },
    'second 120 of 200 splits 20 and 100' => static function () use ($planner, $twoLines): void {
        $p = $planner->plan($twoLines, '80.00', '200.00');
        same('120.00', $p['payment_amount']);
        same([
            ['id_insc' => 801, 'amount' => '20.00', 'attributed_before' => '80.00', 'attributed_after' => '100.00'],
            ['id_insc' => 802, 'amount' => '100.00', 'attributed_before' => '0.00', 'attributed_after' => '100.00'],
        ], $p['allocations']);
    },
    'one full payment assigns 2 lines' => static function () use ($planner, $twoLines): void {
        same(2, count($planner->plan($twoLines, '0.00', '200.00')['allocations']));
    },
    'input order does not affect result' => static function () use ($planner, $twoLines): void {
        same($planner->plan($twoLines, '10.00', '110.00'), $planner->plan(array_reverse($twoLines), '10.00', '110.00'));
    },
    'idempotent pure replay' => static function () use ($planner, $twoLines): void {
        same($planner->plan($twoLines, '80.00', '200.00'), $planner->plan($twoLines, '80.00', '200.00'));
    },
    'zero delta creates no new allocation plan' => static function () use ($planner, $twoLines): void {
        $p = $planner->plan($twoLines, '80.00', '80.00');
        same('0.00', $p['payment_amount']);
        same([], $p['allocations']);
    },
    'reject reverse interval' => static function () use ($planner, $twoLines): void {
        error(409, static fn () => $planner->plan($twoLines, '200.00', '80.00'));
    },
    'reject overpayment' => static function () use ($planner, $twoLines): void {
        error(409, static fn () => $planner->plan($twoLines, '0.00', '200.01'));
    },
    'reject duplicate inscription' => static function () use ($planner): void {
        error(409, static fn () => $planner->plan([['id_insc' => 1, 'amount' => '10.00'], ['id_insc' => 1, 'amount' => '5.00']], '0.00', '5.00'));
    },
    'reject ambiguous non exact decimals' => static function () use ($planner, $twoLines): void {
        error(422, static fn () => $planner->plan($twoLines, '0.000', '1.00'));
        error(422, static fn () => $planner->plan([['id_insc' => 1, 'amount' => 20.50]], '0.00', '1.00'));
        error(422, static fn () => $planner->plan($twoLines, '0,00', '1.00'));
    },
    'reject invalid member or empty lines' => static function () use ($planner): void {
        error(422, static fn () => $planner->plan([], '0.00', '1.00'));
        error(422, static fn () => $planner->plan([['id_insc' => 0, 'amount' => '2.00']], '0.00', '1.00'));
    },
    'one cent exact and stable' => static function () use ($planner): void {
        $p = $planner->plan([['id_insc' => 6, 'amount' => '0.01'], ['id_insc' => 5, 'amount' => '0.02']], '0.01', '0.03');
        same('0.02', $p['payment_amount']);
        same([['id_insc' => 5, 'amount' => '0.01', 'attributed_before' => '0.01', 'attributed_after' => '0.02'], ['id_insc' => 6, 'amount' => '0.01', 'attributed_before' => '0.00', 'attributed_after' => '0.01']], $p['allocations']);
    },
    'reject changed dues that cannot cover amount' => static function () use ($planner): void {
        error(409, static fn () => $planner->plan([['id_insc' => 1, 'amount' => '60.00']], '60.00', '80.00'));
    },
    'three installments maintain target invariants' => static function () use ($planner): void {
        $lines = [['id_insc' => 3, 'amount' => '21.11'], ['id_insc' => 1, 'amount' => '11.02'], ['id_insc' => 2, 'amount' => '10.07']];
        $a = $planner->plan($lines, '0.00', '10.11');
        $b = $planner->plan($lines, '10.11', '40.00');
        $c = $planner->plan($lines, '40.00', '42.20');
        same(['10.11', '29.89', '2.20'], [$a['payment_amount'], $b['payment_amount'], $c['payment_amount']]);
        same('42.20', $c['invoice_total']);
    },
];

function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . json_encode($expected) . ', got ' . json_encode($actual));
    }
}

function error(int $code, callable $fn): void
{
    try {
        $fn();
    } catch (SifException $exception) {
        same($code, $exception->getCode());
        return;
    }
    throw new RuntimeException('Expected SifException ' . $code);
}

$passed = 0;
$failed = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo "[PASS] {$name}\n";
        $passed++;
    } catch (Throwable $exception) {
        echo "[FAIL] {$name}: {$exception->getMessage()}\n";
        $failed++;
    }
}
echo "{$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
