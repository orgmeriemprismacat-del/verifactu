<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseInstallmentDiscountAllocator;
use Prisma\Sif\Service\CourseIntentSnapshotValidator;
use Prisma\Sif\Service\LegacyCourseInvoicePayloadBuilder;

$tests = 0;
$check = static function (string $name, callable $callback) use (&$tests): void {
    $callback();
    ++$tests;
    echo "PASS {$name}\n";
};
$eq = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', received ' . var_export($actual, true));
    }
};
$reject = static function (callable $run): void {
    try {
        $run();
    } catch (SifException) {
        return;
    }
    throw new RuntimeException('Invalid installment accepted');
};

$allocator = new CourseInstallmentDiscountAllocator();
$check('50+40 discounts add exactly to approved 60 on gross 150', static function () use ($allocator, $eq): void {
    $first = $allocator->allocate('150.00', '60.00', '90.00', '0.00', '50.00');
    $second = $allocator->allocate('150.00', '60.00', '90.00', '50.00', '40.00');
    $eq('83.33', $first['import_base']);
    $eq('33.33', $first['discount_amount']);
    $eq('50.00', $first['total']);
    $eq('66.67', $second['import_base']);
    $eq('26.67', $second['discount_amount']);
    $eq('40.00', $second['total']);
    $eq(15000, 8333 + 6667);
    $eq(6000, 3333 + 2667);
});
$check('last cent absorbs cumulative rounding exactly', static function () use ($allocator, $eq): void {
    $one = $allocator->allocate('0.05', '0.02', '0.03', '0.00', '0.01');
    $two = $allocator->allocate('0.05', '0.02', '0.03', '0.01', '0.01');
    $three = $allocator->allocate('0.05', '0.02', '0.03', '0.02', '0.01');
    $eq('0.02', $one['import_base']);
    $eq('0.01', $one['discount_amount']);
    $eq('0.01', $two['import_base']);
    $eq('0.00', $two['discount_amount']);
    $eq('0.02', $three['import_base']);
    $eq('0.01', $three['discount_amount']);
});
$check('large DECIMAL(12,2) values never overflow intermediate multiplication', static function () use ($allocator, $eq): void {
    $last = $allocator->allocate('9999999999.99', '4999999999.99', '5000000000.00', '4999999999.99', '0.01');
    $eq('0.01', $last['total']);
    $eq('0.02', $last['import_base']);
    $eq('0.01', $last['discount_amount']);
});
$check('reject invalid contract or overpaid installment', static function () use ($allocator, $reject): void {
    $reject(static fn() => $allocator->allocate('150.00', '60.00', '90.01', '0.00', '50.00'));
    $reject(static fn() => $allocator->allocate('150.00', '60.00', '90.00', '80.00', '10.01'));
    $reject(static fn() => $allocator->allocate('150.00', '60.00', '90.00', '0.00', '50.001'));
});

$snapshot = [
    'inscription' => [
        'ID' => 801, 'IDPAG' => 777, 'ANY' => 2026, 'MES' => '10',
        'CURS' => 'ABC', 'NOM' => 'Persona', 'COGNOMS' => 'Test',
        'DNI' => '00000000T', 'A_PAGAR' => '90.00', 'FRACCIONAT' => 1,
    ],
    'course' => ['NOM_CURS' => 'Curs de prova'],
    'discount' => [
        'origin' => 'ALUMNE_PRISMA', 'mode' => 'FIXED_PRICE',
        'base' => '150.00', 'amount' => '60.00',
        'text' => 'Descompte Alumne PrisMa',
    ],
    'payment' => ['idpag' => 777, 'contract_total' => '90.00',
        'paid_before' => '0.00', 'amount' => '50.00'],
];
$check('signed first installment snapshot validates total discount independently of receipt', static function () use ($snapshot): void {
    (new CourseIntentSnapshotValidator())->validate($snapshot, 777, '801', '50.00');
});
$check('first installment fiscal payload totals only current receipt', static function () use ($snapshot, $eq): void {
    $out = (new LegacyCourseInvoicePayloadBuilder())->build($snapshot);
    $eq('50.00', $out['totals']['total']);
    $eq('83.33', $out['totals']['import_base']);
    $eq('33.33', $out['totals']['discount']);
    $eq(2, count($out['lines']));
    $eq('83.33', $out['lines'][0]['total']);
    $eq('0.00', $out['lines'][0]['discount_amount']);
    $eq('-33.33', $out['lines'][1]['total']);
    $eq('-33.33', $out['lines'][1]['unit_price']);
    $eq('33.33', $out['lines'][1]['discount_amount']);
    $eq('ALUMNE_PRISMA', $out['lines'][1]['discount_origin']);
    $eq(false, isset($out['lines'][1]['source_id']));
});
$check('second installment uses remaining discount but never repeats first invoice amounts', static function () use ($snapshot, $eq): void {
    $second = $snapshot;
    $second['payment']['paid_before'] = '50.00';
    $second['payment']['amount'] = '40.00';
    (new CourseIntentSnapshotValidator())->validate($second, 777, '801', '40.00');
    $out = (new LegacyCourseInvoicePayloadBuilder())->build($second);
    $eq('40.00', $out['totals']['total']);
    $eq('66.67', $out['totals']['import_base']);
    $eq('26.67', $out['totals']['discount']);
    $eq('66.67', $out['lines'][0]['total']);
    $eq('-26.67', $out['lines'][1]['total']);
});
$check('approved stacked discounts keep separate invoice lines over two receipts', static function () use ($snapshot, $eq): void {
    $staged = $snapshot;
    $staged['discount']['components'] = [
        ['amount' => '35.00', 'origin' => 'AFILIACIO_USOC', 'text' => 'Descompte afiliacio USOC'],
        ['amount' => '25.00', 'origin' => 'CODI_PROMO', 'text' => 'Codi promocional acumulatiu', 'code' => 'USOCPLUS'],
    ];
    $first = (new LegacyCourseInvoicePayloadBuilder())->build($staged);
    $eq(3, count($first['lines']));
    $eq('-19.44', $first['lines'][1]['total']);
    $eq('-13.89', $first['lines'][2]['total']);
    $eq('USOCPLUS', $first['lines'][2]['discount_code']);

    $staged['payment']['paid_before'] = '50.00';
    $staged['payment']['amount'] = '40.00';
    $second = (new LegacyCourseInvoicePayloadBuilder())->build($staged);
    $eq(3, count($second['lines']));
    $eq('-15.56', $second['lines'][1]['total']);
    $eq('-11.11', $second['lines'][2]['total']);
    $eq('40.00', $second['totals']['total']);
});
$check('stacked discounts with unapproved contract totals fail closed', static function () use ($snapshot, $reject): void {
    $broken = $snapshot;
    $broken['discount']['components'] = [
        ['amount' => '35.00', 'origin' => 'AFILIACIO_USOC', 'text' => 'Afiliacio'],
        ['amount' => '20.00', 'origin' => 'CODI_PROMO', 'text' => 'Codi'],
    ];
    $reject(static fn () => (new LegacyCourseInvoicePayloadBuilder())->build($broken));
});

$check('frozen discount cannot be applied twice or to a different contract', static function () use ($snapshot, $reject): void {
    $invalid = $snapshot;
    $invalid['discount']['amount'] = '120.00';
    $reject(static fn() => (new CourseIntentSnapshotValidator())->validate($invalid, 777, '801', '50.00'));
    $invalid = $snapshot;
    $invalid['payment']['amount'] = '95.00';
    $reject(static fn() => (new CourseIntentSnapshotValidator())->validate($invalid, 777, '801', '95.00'));
});

$check('course invoice payload must never silently round a third decimal', static function () use ($snapshot, $reject): void {
    $fraction = $snapshot;
    $fraction['payment']['amount'] = '50.005';
    $reject(static fn () => (new LegacyCourseInvoicePayloadBuilder())->build($fraction));
});

echo "UC023 discount installments: {$tests} PASS\n";

