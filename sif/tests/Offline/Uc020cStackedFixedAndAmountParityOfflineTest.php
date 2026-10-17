<?php
declare(strict_types=1);

// UC-020c supplementary parity for coupon modes 1 (amount) and 2 (final fixed price).
// Real WEB and PAY/SIF pure classes, synthetic rows; no DB, claim, fiscal issue or I/O.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseSnapshotPolicy.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseStackedSnapshotPolicy.php';
require_once dirname(__DIR__, 3) . '/web/inc/CourseTemporalPromotionProof.php';
require_once dirname(__DIR__, 3) . '/web/inc/CoursePromotionSequentialQuote.php';
require_once dirname(__DIR__, 3) . '/web/inc/CourseTemporalStackedEvidence.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\TemporalCourseStackedSnapshotPolicy;

$checks = 0;
$assert = static function (bool $valid, string $name) use (&$checks): void {
    if (!$valid) {
        throw new LogicException('UC020c mode parity FAIL: ' . $name);
    }
    ++$checks;
};
$rejectWeb = static function (callable $fn, string $name) use (&$checks): void {
    try {
        $fn();
    } catch (RuntimeException $e) {
        ++$checks;
        return;
    }
    throw new LogicException('UC020c WEB unexpectedly accepted ' . $name);
};
$rejectSif = static function (callable $fn, string $name) use (&$checks): void {
    try {
        $fn();
    } catch (SifException $e) {
        if ($e->getCode() !== 409) {
            throw new LogicException('UC020c wrong status: ' . $name, 0, $e);
        }
        ++$checks;
        return;
    }
    throw new LogicException('UC020c SIF unexpectedly accepted ' . $name);
};

$rule = [
    'ID' => '33', 'ID_PREU' => '4', 'TIPUS' => '20', 'CURS' => 'ABC',
    'MES' => 'OCT', 'PERCENTATGE' => '20', 'PREU' => '80.00',
    'START_EPOCH' => '100', 'END_EPOCH' => '300',
];
$original = CourseTemporalPromotionProof::fromSelectedRow(
    $rule, 4, 'ABC', '30', 'OCT', '100.00', 200
);
$temporal = [
    'IDPAG' => '8123', 'ID_PREU' => '4', 'TIPUS' => '20',
    'DESCOMPTE_ID' => '33', 'CURS_SCOPE' => 'ABC', 'MES_SCOPE' => 'OCT',
    'ENROLLMENT_COURSE_CODE' => 'ABC', 'ENROLLMENT_HOURS' => '30',
    'ENROLLMENT_EDITION' => 'OCT', 'RULE_VALID_FROM_EPOCH' => '100',
    'RULE_VALID_TO_EPOCH' => '300', 'RULE_EVALUATED_AT_EPOCH' => '200',
    'PERCENTATGE' => '20', 'BASE_AMOUNT' => '100.00',
    'DISCOUNT_AMOUNT' => '20.00', 'NET_AMOUNT' => '80.00',
    'RULE_FINGERPRINT' => $original['rule_fingerprint'],
];
$coupon = [
    'ID' => '42', 'CODI_DESCOMPTE' => 'AUTUMN5', 'ACUM' => '1',
    'TIPUS_CALC' => '1', 'PERCENTATGE' => '0', 'PREU' => '5.00',
    'PREU_FIX' => '0.00', 'USED' => '0', 'VALID_NOW' => '1',
];
$read = static fn(array $row, string $net): array =>
    TemporalCourseStackedSnapshotPolicy::fromRows(
        $row, $temporal,
        ['ID' => 91, 'CURS' => 'ABC', 'MES' => 'OCT',
         'TIPUS_DESC' => 20, 'A_PAGAR' => $net], [], 8123
    );

foreach ([
    ['mode' => 1, 'code' => 'AUTUMN5', 'net' => '75.00',
     'discount' => '5.00', 'total' => '25.00', 'kind' => 'AMOUNT'],
    ['mode' => 2, 'code' => 'AUTUMN70', 'net' => '70.00',
     'discount' => '10.00', 'total' => '30.00', 'kind' => 'FIXED'],
] as $case) {
    $codeRow = array_replace($coupon, [
        'TIPUS_CALC' => (string) $case['mode'],
        'CODI_DESCOMPTE' => $case['code'],
        'PREU_FIX' => '70.00',
    ]);
    $quote = CoursePromotionSequentialQuote::calculate(10000, 8000, $codeRow);
    $frozen = CourseTemporalStackedEvidence::freeze(
        $original, $quote, str_repeat('a', 64), 91, 8123
    );
    CourseTemporalStackedEvidence::assertMatches($frozen, $original, 91, 8123);
    $verified = $read($frozen, $case['net']);
    $assert($frozen['TEMPORAL_DISCOUNT_AMOUNT'] === '20.00'
        && $frozen['COUPON_BASIS_AMOUNT'] === '80.00',
        'the original reduction and selected basis are preserved: ' . $case['kind']);
    $assert($frozen['COUPON_DISCOUNT_AMOUNT'] === $case['discount']
        && $frozen['TOTAL_DISCOUNT_AMOUNT'] === $case['total']
        && $frozen['FINAL_NET_AMOUNT'] === $case['net'],
        'the distinct reductions reconcile: ' . $case['kind']);
    $assert($verified['base'] === '100.00'
        && $verified['amount'] === $case['total'],
        'SIF receives a gross amount and the complete reduction: ' . $case['kind']);
    $assert(count($verified['components']) === 2
        && $verified['components'][0]['amount'] === '20.00'
        && $verified['components'][1]['amount'] === $case['discount']
        && $verified['components'][1]['mode'] === $case['kind']
        && $verified['components'][1]['pct'] === null,
        'SIF itemizes two commercial origins: ' . $case['kind']);
    $assert($verified['stacked_composite_fingerprint'] === $frozen['COMPOSITE_FINGERPRINT'],
        'SIF preserves the full frozen evidence fingerprint: ' . $case['kind']);
    $rejectSif(static fn() => $read(
        array_replace($frozen, ['COUPON_DISCOUNT_AMOUNT' => '6.00']), $case['net']
    ), 'tampered reduction: ' . $case['kind']);
    $rejectSif(static fn() => $read($frozen, '80.00'),
        'unreconciled enrollment price: ' . $case['kind']);
    $rejectWeb(static fn() => CourseTemporalStackedEvidence::assertMatches(
        array_replace($frozen, ['COUPON_ROW_FINGERPRINT' => str_repeat('b', 64)]),
        $original, 91, 8123
    ), 'tampered row proof: ' . $case['kind']);
}

$rejectWeb(static fn() => CoursePromotionSequentialQuote::calculate(
    10000, 8000, array_replace($coupon, [
        'TIPUS_CALC' => '2', 'PREU_FIX' => '90.00',
    ])
), 'a fixed final price that raises the 80 EUR current net');
$replace = CoursePromotionSequentialQuote::calculate(
    10000, 8000, array_replace($coupon, [
        'ACUM' => '0', 'TIPUS_CALC' => '2', 'PREU_FIX' => '90.00',
    ])
);
$assert($replace['replaces_existing_discount'] === true
    && $replace['raises_price_against_current'] === true
    && $replace['final_net_cents'] === 9000,
    'ACUM=0 fixed price replaces prior reduction and requires reconfirmation');
$rejectWeb(static fn() => CourseTemporalStackedEvidence::freeze(
    $original, $replace, str_repeat('a', 64), 91, 8123
), 'ACUM=0 cannot forge dual components');
echo "UC-020c modes 1/2 WEB-SIF parity: {$checks} PASS (offline synthetic only)\n";
