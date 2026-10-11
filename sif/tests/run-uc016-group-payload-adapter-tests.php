<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupPaymentAllocationPayloadAdapter;

$adapter = new GroupPaymentAllocationPayloadAdapter();
$full = [
    'invoice_total' => '200.00',
    'paid_before' => '80.00',
    'paid_after' => '200.00',
    'payment_amount' => '120.00',
    'allocations' => [
        ['id_insc' => 801, 'amount' => '20.00', 'attributed_before' => '80.00', 'attributed_after' => '100.00'],
        ['id_insc' => 802, 'amount' => '100.00', 'attributed_before' => '0.00', 'attributed_after' => '100.00'],
    ],
];
$first = [
    'invoice_total' => '200.00',
    'paid_before' => '0.00',
    'paid_after' => '80.00',
    'payment_amount' => '80.00',
    'allocations' => [
        ['id_insc' => 801, 'amount' => '80.00', 'attributed_before' => '0.00', 'attributed_after' => '80.00'],
    ],
];

$tests = [
    'first 80 maps to one UC-002 enrollment allocation' => static function () use ($adapter, $first): void {
        same([['uuid_factura'=>'00000000-0000-4000-8000-000000000200', 'id_insc'=>801, 'amount'=>'80.00', 'order'=>1]],
            $adapter->adapt('00000000-0000-4000-8000-000000000200', $first));
    },
    'second 120 maps to two UC-002 enrollment allocations' => static function () use ($adapter, $full): void {
        same([
            ['uuid_factura'=>'00000000-0000-4000-8000-000000000200', 'id_insc'=>801, 'amount'=>'20.00', 'order'=>1],
            ['uuid_factura'=>'00000000-0000-4000-8000-000000000200', 'id_insc'=>802, 'amount'=>'100.00', 'order'=>2],
        ], $adapter->adapt('00000000-0000-4000-8000-000000000200', $full));
    },
    'pure replay produces equal payload' => static function () use ($adapter, $full): void {
        same($adapter->adapt('00000000-0000-4000-8000-000000000200', $full), $adapter->adapt('00000000-0000-4000-8000-000000000200', $full));
    },
    'reject wrong aggregate payment amount' => static function () use ($adapter, $full): void {
        $x = $full; $x['payment_amount'] = '119.00';
        reject(409, static fn () => $adapter->adapt('00000000-0000-4000-8000-000000000200', $x));
    },
    'reject missing movement amount' => static function () use ($adapter, $full): void {
        $x = $full; unset($x['allocations'][1]['amount']);
        reject(422, static fn () => $adapter->adapt('00000000-0000-4000-8000-000000000200', $x));
    },
    'reject non-monotone accumulated interval' => static function () use ($adapter, $full): void {
        $x = $full; $x['paid_after'] = '79.00';
        reject(409, static fn () => $adapter->adapt('00000000-0000-4000-8000-000000000200', $x));
    },
    'reject zero amount replay as new charge' => static function () use ($adapter, $full): void {
        $x = $full; $x['paid_after'] = '80.00'; $x['payment_amount'] = '0.00'; $x['allocations'] = [];
        reject(409, static fn () => $adapter->adapt('00000000-0000-4000-8000-000000000200', $x));
    },
    'reject participant delta mismatch' => static function () use ($adapter, $full): void {
        $x = $full; $x['allocations'][0]['attributed_after'] = '99.00';
        reject(409, static fn () => $adapter->adapt('00000000-0000-4000-8000-000000000200', $x));
    },
    'reject duplicate destination' => static function () use ($adapter, $full): void {
        $x = $full; $x['allocations'][1]['id_insc'] = 801;
        reject(409, static fn () => $adapter->adapt('00000000-0000-4000-8000-000000000200', $x));
    },
    'reject unordered destinations' => static function () use ($adapter, $full): void {
        $x = $full; $x['allocations'] = array_reverse($x['allocations']);
        reject(409, static fn () => $adapter->adapt('00000000-0000-4000-8000-000000000200', $x));
    },
    'reject noncanonical money and floats' => static function () use ($adapter, $full): void {
        $x = $full; $x['allocations'][0]['amount'] = 20.0;
        reject(422, static fn () => $adapter->adapt('00000000-0000-4000-8000-000000000200', $x));
        $x = $full; $x['paid_after'] = '200.000';
        reject(422, static fn () => $adapter->adapt('00000000-0000-4000-8000-000000000200', $x));
    },
    'reject invalid inscription ID' => static function () use ($adapter, $full): void {
        $x = $full; $x['allocations'][0]['id_insc'] = 0;
        reject(422, static fn () => $adapter->adapt('00000000-0000-4000-8000-000000000200', $x));
    },
    'reject malformed invoice UUID before touching ledger' => static function () use ($adapter, $full): void {
        reject(422, static fn () => $adapter->adapt('F-200', $full));
        reject(422, static fn () => $adapter->adapt('00000000000040008000000000000200', $full));
        reject(422, static fn () => $adapter->adapt('not-a-uuid', $full));
    },
    'reject absent or padded invoice UUID' => static function () use ($adapter, $full): void {
        reject(422, static fn () => $adapter->adapt('', $full));
        reject(422, static fn () => $adapter->adapt(' 00000000-0000-4000-8000-000000000200 ', $full));
    },
    'reject allocations that do not sum to the payment' => static function () use ($adapter, $full): void {
        $x = $full;
        $x['allocations'][1]['amount'] = '90.00';
        $x['allocations'][1]['attributed_after'] = '90.00';
        reject(409, static fn () => $adapter->adapt('00000000-0000-4000-8000-000000000200', $x));
    },
];

function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . json_encode($expected) . ', got ' . json_encode($actual));
    }
}

function reject(int $code, callable $fn): void
{
    try {
        $fn();
    } catch (SifException $e) {
        same($code, $e->getCode());
        return;
    }
    throw new RuntimeException('Expected SifException ' . $code);
}

$passed = 0;
$failed = 0;
foreach ($tests as $name => $fn) {
    try {
        $fn();
        echo "[PASS] {$name}\n";
        $passed++;
    } catch (Throwable $e) {
        echo "[FAIL] {$name}: {$e->getMessage()}\n";
        $failed++;
    }
}
echo "{$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
