<?php
declare(strict_types=1);
// Actual SIF policy, proportional discount allocator and fiscal line splitter.
// The product-line fixture isolates the splitter boundary; this does NOT
// execute LegacyCourseInvoicePayloadBuilder, InvoiceService or any SQL/AEAT.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseSnapshotPolicy.php';
require_once dirname(__DIR__, 2) . '/src/Service/CourseInstallmentDiscountAllocator.php';
require_once dirname(__DIR__, 2) . '/src/Service/InvoiceDiscountLineSplitter.php';
require_once dirname(__DIR__, 3) . '/web/inc/CourseTemporalPromotionProof.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\TemporalCourseSnapshotPolicy;
use Prisma\Sif\Service\CourseInstallmentDiscountAllocator;
use Prisma\Sif\Service\InvoiceDiscountLineSplitter;

$n = 0;
$ok = static function (bool $value, string $label) use (&$n): void {
    if (!$value) throw new LogicException('UC020c splitter ' . $label);
    ++$n;
};
$reject = static function (callable $fn, int $code, string $label) use (&$n): void {
    try { $fn(); }
    catch (SifException $e) {
        if ($e->getCode() !== $code) throw new LogicException('UC020c splitter wrong code ' . $label);
        ++$n; return;
    }
    throw new LogicException('UC020c splitter unexpectedly accepted ' . $label);
};
$cents = static function (string $value): int {
    if (!preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value)) {
        throw new LogicException('Invalid canonical money in test');
    }
    [$whole, $fraction] = explode('.', $value);
    return ((int) $whole * 100) + (int) $fraction;
};
$proof = CourseTemporalPromotionProof::fromSelectedRow([
    'ID'=>'33','ID_PREU'=>'4','TIPUS'=>'20','CURS'=>'ABC','MES'=>'OCT',
    'PERCENTATGE'=>'20','PREU'=>'80.00','START_EPOCH'=>'100','END_EPOCH'=>'300',
], 4, 'ABC', '30', 'OCT', '100.00', 200);
$row = [
    'IDPAG'=>'8123','ID_PREU'=>'4','TIPUS'=>'20','DESCOMPTE_ID'=>'33',
    'CURS_SCOPE'=>'ABC','MES_SCOPE'=>'OCT','ENROLLMENT_COURSE_CODE'=>'ABC',
    'ENROLLMENT_HOURS'=>'30','ENROLLMENT_EDITION'=>'OCT',
    'RULE_VALID_FROM_EPOCH'=>'100','RULE_VALID_TO_EPOCH'=>'300',
    'RULE_EVALUATED_AT_EPOCH'=>'200','PERCENTATGE'=>'20',
    'BASE_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00',
    'RULE_FINGERPRINT'=>$proof['rule_fingerprint'],
];
$discount = TemporalCourseSnapshotPolicy::fromRow($row, [
    'CURS'=>'ABC','MES'=>'OCT','TIPUS_DESC'=>20,'A_PAGAR'=>'80.00',
], [], 8123);
$allocator = new CourseInstallmentDiscountAllocator();
$splitter = new InvoiceDiscountLineSplitter();
$sumBase = $sumDiscount = $sumNet = 0;
foreach ([['0.00','33.33'],['33.33','33.33'],['66.66','13.34']] as [$covered, $receipt]) {
    $fraction = $allocator->allocate($discount['base'], $discount['amount'],
        '80.00', $covered, $receipt);
    $payload = [
        'totals' => ['import_base'=>$fraction['import_base'],
            'discount'=>$fraction['discount_amount'], 'total'=>$receipt],
        'lines' => [[
            'source_type'=>'INSCRIPCIO','source_id'=>91,
            'concept'=>'Curs exemple','import_base'=>$fraction['import_base'],
            'base'=>$fraction['import_base'],
            'discount_amount'=>$fraction['discount_amount'],
            'taxable_base'=>$receipt,'total'=>$receipt,
            'discount_origin'=>$discount['origin'],
            'discount_mode'=>$discount['mode'],
            'discount_id'=>$discount['id'],
            'discount_pct'=>$discount['pct'],
            'discount_text'=>$discount['text'],
            'iva_regim'=>'EXEMPT','exemption_reason'=>'E1',
            'iva_pct'=>'0.00','iva_import'=>'0.00',
        ]],
    ];
    $result = $splitter->split($payload);
    $ok(count($result['lines']) === 2, 'gross course + one discount line');
    $ok($result['lines'][0]['total'] === $fraction['import_base'], 'gross course line');
    $ok($result['lines'][1]['total'] === '-' . $fraction['discount_amount'],
        'negative discount line');
    $ok($result['lines'][1]['discount_origin'] === 'PROMOCIO_TEMPORAL',
        'immutable commercial source on invoice discount');
    $ok(($result['lines'][0]['source_id'] ?? null) === 91
        && !isset($result['lines'][1]['source_id']), 'no duplicate enrollment attribution');
    $ok($result['totals']['total'] === $receipt, 'header net matches receipt');
    $sumBase += $cents($result['lines'][0]['total']);
    $sumDiscount += $cents(substr($result['lines'][1]['total'], 1));
    $sumNet += $cents($result['totals']['total']);
    if ($covered === '0.00') {
        $invalid = $payload;
        $invalid['totals']['discount'] = '0.01';
        $reject(static fn() => $splitter->split($invalid),409,'mismatching fiscal header');
        $reject(static fn() => $splitter->split($payload,[[
            'origin'=>'PROMOCIO_TEMPORAL', 'amount'=>'99.00', 'text'=>'Descompte',
        ]]),409,'component bigger than approved reduction');
        $reject(static fn() => $splitter->split(['lines'=>[],'totals'=>[]]),422,
            'empty fiscal product lines');
    }
}
$ok($sumBase === 10000, 'original gross 100.00 across three invoices');
$ok($sumDiscount === 2000, 'one 20.00 discount over three invoices');
$ok($sumNet === 8000, 'net receipts 80.00 across three invoices');
echo "UC-020c frozen discount fiscal line splitting: {$n} PASS (offline, no invoice issue)\n";
