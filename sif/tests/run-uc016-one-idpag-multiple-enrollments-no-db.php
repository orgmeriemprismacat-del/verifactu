<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupPaymentAllocationPayloadAdapter;
use Prisma\Sif\Service\GroupPaymentAllocationPlanner;

/**
 * UC-016 ordinary GRUP: one commercial IDPAG can contain several inscriptions.
 * This test only checks the pure incremental distribution over ONE legitimate
 * pre-issued group invoice. It does NOT create IDPAG, DS_ORDER, F1 or CHARGE,
 * and does not authorize the multi-recipient UC-088 route.
 */
$idpag = 1500;
$invoice = '00000000-0000-4000-8000-000000001500';
$lines = [
    ['id_insc' => 703, 'amount' => '100.00'],
    ['id_insc' => 701, 'amount' => '100.00'],
    ['id_insc' => 702, 'amount' => '100.00'],
];
$planner = new GroupPaymentAllocationPlanner();
$adapter = new GroupPaymentAllocationPayloadAdapter();

function uc016Same(mixed $expected, mixed $actual): void
{
    if ($actual !== $expected) {
        throw new \RuntimeException('Expected ' . json_encode($expected) . ', got ' . json_encode($actual));
    }
}

function uc016Reject(int $code, callable $action): void
{
    try {
        $action();
    } catch (SifException $error) {
        uc016Same($code, $error->getCode());
        return;
    }
    throw new \RuntimeException("Expected SifException {$code}");
}

$tests = [
    'one IDPAG / three inscriptions / complete 300 EUR' => static function () use ($idpag, $invoice, $lines, $planner, $adapter): void {
        uc016Same(1500, $idpag);
        $plan = $planner->plan($lines, '0.00', '300.00');
        uc016Same('300.00', $plan['invoice_total']);
        uc016Same('300.00', $plan['payment_amount']);
        uc016Same([
            ['uuid_factura' => $invoice, 'id_insc' => 701, 'amount' => '100.00', 'order' => 1],
            ['uuid_factura' => $invoice, 'id_insc' => 702, 'amount' => '100.00', 'order' => 2],
            ['uuid_factura' => $invoice, 'id_insc' => 703, 'amount' => '100.00', 'order' => 3],
        ], $adapter->adapt($invoice, $plan));
    },
    'same IDPAG / three successive receipts / no fictitious extra invoice' => static function () use ($invoice, $lines, $planner, $adapter): void {
        $intervals = [['0.00', '80.00'], ['80.00', '200.00'], ['200.00', '300.00']];
        $expected = [
            [[701, '80.00']],
            [[701, '20.00'], [702, '100.00']],
            [[703, '100.00']],
        ];
        $paidByMember = [701 => 0, 702 => 0, 703 => 0];
        $amounts = [];
        foreach ($intervals as $index => [$before, $after]) {
            $plan = $planner->plan($lines, $before, $after);
            $rows = $adapter->adapt($invoice, $plan);
            uc016Same($expected[$index], array_map(
                static fn (array $r): array => [$r['id_insc'], $r['amount']], $rows
            ));
            foreach ($rows as $row) {
                uc016Same($invoice, $row['uuid_factura']);
                $paidByMember[$row['id_insc']] += (int) str_replace('.', '', $row['amount']);
            }
            $amounts[] = $plan['payment_amount'];
        }
        uc016Same(['80.00', '120.00', '100.00'], $amounts);
        uc016Same([701 => 10000, 702 => 10000, 703 => 10000], $paidByMember);
    },
    'one invoice / two 150 EUR receipts preserve all three member totals' => static function () use ($invoice, $lines, $planner, $adapter): void {
        $first = $adapter->adapt($invoice, $planner->plan($lines, '0.00', '150.00'));
        $second = $adapter->adapt($invoice, $planner->plan($lines, '150.00', '300.00'));
        uc016Same([[701, '100.00'], [702, '50.00']], array_map(
            static fn (array $r): array => [$r['id_insc'], $r['amount']], $first
        ));
        uc016Same([[702, '50.00'], [703, '100.00']], array_map(
            static fn (array $r): array => [$r['id_insc'], $r['amount']], $second
        ));
    },
    'reverse membership presentation does not change fiscal allocation' => static function () use ($lines, $planner): void {
        uc016Same(
            $planner->plan($lines, '80.00', '200.00'),
            $planner->plan(array_reverse($lines), '80.00', '200.00')
        );
    },
    'pure retry returns identical assignment, not an instruction to charge' => static function () use ($invoice, $lines, $planner, $adapter): void {
        $a = $adapter->adapt($invoice, $planner->plan($lines, '80.00', '200.00'));
        $b = $adapter->adapt($invoice, $planner->plan($lines, '80.00', '200.00'));
        uc016Same($a, $b);
    },
    'zero delta is not a new receipt to allocate' => static function () use ($invoice, $lines, $planner, $adapter): void {
        $plan = $planner->plan($lines, '80.00', '80.00');
        uc016Same([], $plan['allocations']);
        uc016Reject(409, static fn () => $adapter->adapt($invoice, $plan));
    },
    'overpayment by one cent and duplicate inscription rejected' => static function () use ($lines, $planner): void {
        uc016Reject(409, static fn () => $planner->plan($lines, '0.00', '300.01'));
        uc016Reject(409, static fn () => $planner->plan([
            ['id_insc' => 701, 'amount' => '100.00'],
            ['id_insc' => 701, 'amount' => '100.00'],
        ], '0.00', '10.00'));
    },
    'noncanonical money and missing participant are not normalized' => static function () use ($lines, $planner): void {
        uc016Reject(422, static fn () => $planner->plan($lines, '0.00', '1e2'));
        uc016Reject(422, static fn () => $planner->plan([
            ['id_insc' => 703, 'amount' => '10.005']
        ], '0.00', '10.00'));
        uc016Reject(422, static fn () => $planner->plan([
            ['id_insc' => 0, 'amount' => '100.00']
        ], '0.00', '10.00'));
    },
];

$pass = 0;
$fail = 0;
foreach ($tests as $name => $run) {
    try {
        $run();
        echo "[PASS] {$name}\n";
        ++$pass;
    } catch (\Throwable $error) {
        echo "[FAIL] {$name}: {$error->getMessage()}\n";
        ++$fail;
    }
}
echo "{$pass} PASS / {$fail} FAIL (UC-016 pure allocation; no DB, bank or fiscal issuance)\n";
exit($fail === 0 ? 0 : 1);
