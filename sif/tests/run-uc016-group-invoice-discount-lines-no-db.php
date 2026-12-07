<?php

declare(strict_types=1);

// UC-016 fiscal regression; no MySQL, TPV, SMTP, PDF or AEAT side effects.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupInvoiceDiscountLineSplitter;
use Prisma\Sif\Service\InvoicePayloadValidator;

$uuid = static fn (int $n): string => sprintf('00000000-0000-4000-8000-%012d', $n);
$make = static function (array $prices) use ($uuid): array {
    $cents = static function (string $value): int {
        [$whole, $fraction] = explode('.', $value, 2);
        return (int) $whole * 100 + (int) $fraction;
    };
    $lines = [];
    $gross = $discount = $net = 0;
    foreach ($prices as $n => [$base, $rebate, $total]) {
        $gross += $cents($base);
        $discount += $cents($rebate);
        $net += $cents($total);
        $lines[] = [
            'concept' => 'Grup Curs sintetic - Participant ' . ($n + 1),
            'detail' => 'Matrícula de prova',
            'quantity' => '1.00',
            'unit_price' => $base,
            'base' => $base,
            'import_base' => $base,
            'discount_amount' => $rebate,
            'discount_origin' => 'GRUP',
            'discount_text' => 'Descompte de grup - Participant ' . ($n + 1),
            'taxable_base' => $total,
            'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'total' => $total,
            'source_type' => 'INSCRIPCIO',
            'source_id' => $n + 101,
            'uuid_operation_line' => $uuid($n + 1),
        ];
    }
    $money = static fn (int $cents): string =>
        intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);

    return [
        'source_type' => 'GRUP',
        'uuid_operation' => $uuid(999),
        'totals' => [
            'import_base' => $money($gross),
            'discount' => $money($discount),
            'taxable_base' => $money($net),
            'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'total' => $money($net),
        ],
        'lines' => $lines,
    ];
};
$tests = 0;
$eq = static function (mixed $want, mixed $have): void {
    if ($want !== $have) {
        throw new RuntimeException('Expected ' . var_export($want, true)
            . '; received ' . var_export($have, true));
    }
};
$check = static function (string $label, callable $test) use (&$tests): void {
    $test();
    ++$tests;
    echo "PASS {$label}\n";
};
$reject = static function (callable $call): void {
    try {
        $call();
    } catch (SifException) {
        return;
    }
    throw new RuntimeException('Invalid GRUP fiscal rows were accepted');
};
$splitter = new GroupInvoiceDiscountLineSplitter();

// The original invoice's 3x177 EUR is factual. The original list price
// below is a synthetic test fixture, not a claim about that real invoice.
$group = $make(array_fill(0, 3, ['210.00', '33.00', '177.00']));
$check('3 gross course rows and 3 negative discounts; total remains 531 EUR',
    static function () use ($group, $splitter, $eq): void {
        $out = $splitter->split($group);
        $eq('630.00', $out['totals']['import_base']);
        $eq('99.00', $out['totals']['discount']);
        $eq('531.00', $out['totals']['total']);
        $eq(6, count($out['lines']));
        foreach ([0, 2, 4] as $index) {
            $eq('210.00', $out['lines'][$index]['total']);
            $eq('0.00', $out['lines'][$index]['discount_amount']);
            $eq('-33.00', $out['lines'][$index + 1]['total']);
            $eq('33.00', $out['lines'][$index + 1]['discount_amount']);
            $eq(false, isset($out['lines'][$index + 1]['source_id']));
            $eq(false, isset($out['lines'][$index + 1]['uuid_operation_line']));
        }
        $eq([0 => '177.00', 2 => '177.00', 4 => '177.00'],
            $splitter->linkedNetByProductIndex($out));
    }
);
$check('only member NET is linked, never gross or whole group total',
    static function () use ($make, $splitter, $eq): void {
        $rows = $make([
            ['200.00', '20.00', '180.00'],
            ['100.00', '0.00', '100.00'],
            ['180.00', '25.00', '155.00'],
        ]);
        $out = $splitter->split($rows);
        $eq([0 => '180.00', 2 => '100.00', 3 => '155.00'],
            $splitter->linkedNetByProductIndex($out));
        $eq('435.00', $out['totals']['total']);
    }
);
$check('duplicate enrollment is rejected', static function () use ($group, $splitter, $reject): void {
    $bad = $group;
    $bad['lines'][1]['source_id'] = $bad['lines'][0]['source_id'];
    $reject(static fn () => $splitter->split($bad));
});
$check('group gross/discount/NET divergence is rejected',
    static function () use ($group, $splitter, $reject): void {
        $bad = $group;
        $bad['lines'][0]['discount_amount'] = '32.99';
        $reject(static fn () => $splitter->split($bad));
    }
);
$check('missing operation-line identity is rejected',
    static function () use ($group, $splitter, $reject): void {
        $bad = $group;
        unset($bad['lines'][2]['uuid_operation_line']);
        $reject(static fn () => $splitter->split($bad));
    }
);
$check('the negative discount may not masquerade as another enrollment',
    static function () use ($group, $splitter, $reject): void {
        $out = $splitter->split($group);
        $out['lines'][1]['source_id'] = 999;
        $reject(static fn () => $splitter->linkedNetByProductIndex($out));
    }
);
$check('tampered negative total and header are rejected',
    static function () use ($group, $splitter, $reject): void {
        $out = $splitter->split($group);
        $out['lines'][1]['total'] = '-33.01';
        $reject(static fn () => $splitter->linkedNetByProductIndex($out));
        $out = $splitter->split($group);
        $out['totals']['total'] = '530.99';
        $reject(static fn () => $splitter->linkedNetByProductIndex($out));
    }
);
$check('a second negative discount for the same participant is rejected',
    static function () use ($group, $splitter, $reject): void {
        $out = $splitter->split($group);
        array_splice($out['lines'], 2, 0, [$out['lines'][1]]);
        $reject(static fn () => $splitter->linkedNetByProductIndex($out));
    }
);
echo "UC016 GROUP FISCAL DISCOUNT LINES: {$tests} PASS\n";
