<?php
declare(strict_types=1);

// Synthetic QUOTE -> PURE SIF lines, NOT an authorized invoice source.
// No DB, Redsys, AEAT, signature, fiscal issue or side effects.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Service/CourseInstallmentDiscountAllocator.php';
require_once dirname(__DIR__, 2) . '/src/Service/CourseInstallmentDiscountComponentsAllocator.php';
require_once dirname(__DIR__, 2) . '/src/Service/InvoiceDiscountLineSplitter.php';
require_once dirname(__DIR__, 3) . '/web/app/inc/CoursePromotionSequentialQuote.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseInstallmentDiscountAllocator;
use Prisma\Sif\Service\CourseInstallmentDiscountComponentsAllocator;
use Prisma\Sif\Service\InvoiceDiscountLineSplitter;

$assertions = 0;
$check = static function (bool $ok, string $label) use (&$assertions): void {
    if (!$ok) throw new LogicException('UC020c fiscal projection: ' . $label);
    ++$assertions;
};
$money = static function (int $cents): string {
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
};
$cents = static function (string $amount): int {
    if (preg_match('/^(0|[1-9][0-9]{0,10})\\.([0-9]{2})$/D', $amount, $m) !== 1) {
        throw new LogicException('Invalid exact cents in synthetic receipt');
    }
    return (int) $m[1] * 100 + (int) $m[2];
};
$fixture = [
    'ID' => '42', 'CODI_DESCOMPTE' => 'AUTUMN10',
    'ACUM' => '1', 'TIPUS_CALC' => '0', 'PERCENTATGE' => '10',
    'PREU' => '0.00', 'PREU_FIX' => '0.00', 'USED' => '0', 'VALID_NOW' => '1',
];
$payload = static function (string $gross, string $discount, string $net): array {
    return [
        'totals' => [
            'import_base' => $gross, 'discount' => $discount, 'total' => $net,
        ],
        'lines' => [[
            'concept' => 'Synthetic course', 'quantity' => '1.00',
            'unit_price' => $gross, 'import_base' => $gross,
            'base' => $gross, 'discount_amount' => $discount,
            'taxable_base' => $net, 'total' => $net,
            'source_type' => 'INSCRIPCIO', 'source_id' => 91,
            'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1',
            'iva_pct' => '0.00', 'iva_import' => '0.00',
        ]],
    ];
};
$makeComponents = static function (array $quote) use ($money): array {
    $parts = [];
    if ($quote['existing_reduction_cents'] > 0) {
        $parts[] = [
            'origin' => 'PROMOCIO_TEMPORAL', 'text' => 'Promoció temporal',
            'amount' => $money($quote['existing_reduction_cents']),
            'mode' => 'PERCENT', 'pct' => 20, 'id' => 33,
        ];
    }
    $parts[] = [
        'origin' => 'CODI_PROMO', 'text' => 'Codi acumulable',
        'amount' => $money($quote['promotion_reduction_cents']),
        'mode' => 'PERCENT', 'pct' => 10,
        'id' => $quote['promotion_id'], 'code' => $quote['promotion_code'],
    ];
    return $parts;
};
$splitter = new InvoiceDiscountLineSplitter();
$quote = CoursePromotionSequentialQuote::calculate(10000, 8000, $fixture);
$contractComponents = $makeComponents($quote);
$full = $splitter->split($payload('100.00', '28.00', '72.00'), $contractComponents);
$check(count($full['lines']) === 3, 'one product plus TWO negative discount lines');
$check($full['lines'][0]['total'] === '100.00'
    && $full['lines'][1]['total'] === '-20.00'
    && $full['lines'][2]['total'] === '-8.00',
    '100 minus 20 minus 8 exactly reconciles to 72');
$check($full['lines'][2]['discount_origin'] === 'CODI_PROMO'
    && $full['lines'][2]['discount_code'] === 'AUTUMN10',
    'second fiscal line keeps coupon source distinct');
$check($full['totals']['total'] === '72.00', 'fiscal header remains net');
$check(!isset($full['lines'][1]['source_id']) && !isset($full['lines'][2]['source_id']),
    'discount lines never create second enrollment allocation');

$noStack = CoursePromotionSequentialQuote::calculate(
    10000, 8000, array_replace($fixture, ['ACUM' => '0'])
);
$standalone = $splitter->split(
    $payload('100.00', '10.00', '90.00'), $makeComponents($noStack)
);
$check(count($standalone['lines']) === 2
    && $standalone['lines'][0]['total'] === '100.00'
    && $standalone['lines'][1]['total'] === '-10.00'
    && $standalone['totals']['total'] === '90.00',
    'ACUM0 emits only standalone coupon reduction, no temporal second line');

$installer = new CourseInstallmentDiscountAllocator();
$allocator = new CourseInstallmentDiscountComponentsAllocator();
$grossTotal = 0;
$discountTotal = 0;
$netTotal = 0;
$byOrigin = ['PROMOCIO_TEMPORAL' => 0, 'CODI_PROMO' => 0];
foreach ([['0.00', '36.00'], ['36.00', '36.00']] as [$previousPaid, $receipt]) {
    $allocated = $installer->allocate(
        '100.00', '28.00', '72.00', $previousPaid, $receipt
    );
    $components = $allocator->allocate(
        $contractComponents, '72.00', $previousPaid,
        $receipt, $allocated['discount_amount'], '28.00'
    );
    $sliced = $splitter->split(
        $payload($allocated['import_base'], $allocated['discount_amount'], $receipt),
        $components
    );
    $check(count($sliced['lines']) === 3,
        'installment retains one product and two approved components');
    $grossTotal += $cents($allocated['import_base']);
    $discountTotal += $cents($allocated['discount_amount']);
    $netTotal += $cents($receipt);
    foreach (array_slice($sliced['lines'], 1) as $line) {
        $byOrigin[$line['discount_origin']] += $cents(substr($line['total'], 1));
    }
}
$check($grossTotal === 10000 && $discountTotal === 2800 && $netTotal === 7200,
    'two installments conserve original gross, total discount and cash net');
$check($byOrigin === ['PROMOCIO_TEMPORAL' => 2000, 'CODI_PROMO' => 800],
    'two installments distribute each reduction exactly once');
try {
    $splitter->split($payload('100.00', '28.00', '72.00'), [
        ['origin' => 'CODI_PROMO', 'text' => 'Untrusted incomplete', 'amount' => '8.00'],
    ]);
    throw new LogicException('Incomplete discount components accepted');
} catch (SifException $e) {
    $check($e->getCode() === 409, 'unreconciled discount component fails closed');
}
echo "UC-020c sequential quote -> SIF line projections: {$assertions} PASS (no real invoice)\n";
