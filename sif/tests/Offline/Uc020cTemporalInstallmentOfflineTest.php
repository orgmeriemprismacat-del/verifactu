<?php
declare(strict_types=1);
// Exercises the real WEB proof + PAY/SIF frozen policy + production installment
// allocator. No MySQL, Redsys, SMTP, AEAT, fiscal writes or synthetic invoices.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseSnapshotPolicy.php';
require_once dirname(__DIR__, 2) . '/src/Service/CourseInstallmentDiscountAllocator.php';
require_once dirname(__DIR__, 3) . '/web/inc/CourseTemporalPromotionProof.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\TemporalCourseSnapshotPolicy;
use Prisma\Sif\Service\CourseInstallmentDiscountAllocator;

$checks = 0;
$assert = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) {
        throw new LogicException('UC020c installment: ' . $message);
    }
    ++$checks;
};
$reject = static function (callable $fn, int $expectedCode, string $message) use (&$checks): void {
    try { $fn(); }
    catch (SifException $e) {
        if ($e->getCode() !== $expectedCode) {
            throw new LogicException('UC020c installment wrong status: ' . $message);
        }
        ++$checks;
        return;
    }
    throw new LogicException('UC020c installment allowed invalid: ' . $message);
};
$cents = static function (string $decimal): int {
    if (!preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $decimal)) {
        throw new LogicException('Noncanonical test money');
    }
    [$euros, $fraction] = explode('.', $decimal, 2);
    return ((int) $euros * 100) + (int) $fraction;
};

$row = [
    'ID' => '33', 'ID_PREU' => '4', 'TIPUS' => '20', 'CURS' => 'ABC',
    'MES' => 'OCT', 'START_EPOCH' => '100', 'END_EPOCH' => '300',
    'PERCENTATGE' => '20', 'PREU' => '80.00',
];
$proof = CourseTemporalPromotionProof::fromSelectedRow(
    $row, 4, 'ABC', '30', 'OCT', '100.00', 200
);
$frozen = [
    'IDPAG' => '8123', 'ID_PREU' => '4', 'TIPUS' => '20',
    'DESCOMPTE_ID' => (string) $proof['discount_id'],
    'CURS_SCOPE' => $proof['course_scope'],
    'MES_SCOPE' => $proof['edition_scope'],
    'ENROLLMENT_COURSE_CODE' => $proof['enrollment_course_code'],
    'ENROLLMENT_HOURS' => $proof['enrollment_hours'],
    'ENROLLMENT_EDITION' => $proof['enrollment_edition'],
    'RULE_VALID_FROM_EPOCH' => (string) $proof['valid_from_epoch'],
    'RULE_VALID_TO_EPOCH' => (string) $proof['valid_to_epoch'],
    'RULE_EVALUATED_AT_EPOCH' => (string) $proof['evaluated_at_epoch'],
    'PERCENTATGE' => '20', 'BASE_AMOUNT' => '100.00',
    'DISCOUNT_AMOUNT' => '20.00', 'NET_AMOUNT' => '80.00',
    'RULE_FINGERPRINT' => $proof['rule_fingerprint'],
];
$inscription = [
    'ID' => 91, 'IDPAG' => 8123, 'TIPUS_DESC' => 20,
    'CURS' => 'ABC', 'MES' => 'OCT', 'A_PAGAR' => '80.00',
];
$discount = TemporalCourseSnapshotPolicy::fromRow($frozen, $inscription, [], 8123);
$assert($discount['origin'] === 'PROMOCIO_TEMPORAL', 'frozen temporal origin');
$assert($discount['base'] === '100.00', 'gross contract is retained');
$assert($discount['amount'] === '20.00', 'one frozen contract discount');
$allocator = new CourseInstallmentDiscountAllocator();

$segments = [
    ['0.00', '33.33'], ['33.33', '33.33'], ['66.66', '13.34'],
];
$totalGross = $totalDiscount = $totalNet = 0;
foreach ($segments as [$coveredBefore, $receipt]) {
    $invoice = $allocator->allocate(
        $discount['base'], $discount['amount'],
        $inscription['A_PAGAR'], $coveredBefore, $receipt
    );
    $assert($invoice['total'] === $receipt, 'receipt amount unchanged');
    $assert($cents($invoice['import_base']) - $cents($invoice['discount_amount'])
        === $cents($receipt), 'each fraction balances to cents');
    $assert($invoice['contract_gross'] === '100.00'
        && $invoice['contract_discount'] === '20.00', 'snapshot reused without reapplying 20 EUR');
    $totalGross += $cents($invoice['import_base']);
    $totalDiscount += $cents($invoice['discount_amount']);
    $totalNet += $cents($invoice['total']);
}
$assert($totalGross === 10000, 'sum fractional gross equals original course price');
$assert($totalDiscount === 2000, 'discount issued only once over all fractions');
$assert($totalNet === 8000, 'sum of receipts equals frozen net contract');

$again = $allocator->allocate('100.00', '20.00', '80.00', '33.33', '33.33');
$assert($again['discount_amount'] === $allocator->allocate(
    '100.00', '20.00', '80.00', '33.33', '33.33'
)['discount_amount'], 'deterministic retry allocation; issuer handles idempotency');

$reject(static fn() => $allocator->allocate('100.00', '20.00', '80.00', '70.00', '20.00'),
    409, 'cannot overpay discounted contract');
$reject(static fn() => $allocator->allocate('100.00', '19.99', '80.00', '0.00', '40.00'),
    409, 'altered gross/discount/net triple');
$reject(static fn() => $allocator->allocate('100.00', '20.00', '80.00', '80.00', '1.00'),
    409, 'cannot bill beyond already fully covered contract');
$reject(static fn() => $allocator->allocate('100.00', '20.00', '80.00', '0.00', '0.00'),
    409, 'no synthetic zero-euro payment invoice');

echo "UC-020c frozen contract installment allocation: {$checks} PASS (no DB / no fiscal write)\n";
