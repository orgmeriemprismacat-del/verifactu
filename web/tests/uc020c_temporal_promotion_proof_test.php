<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/inc/CourseTemporalPromotionProof.php';

// Native pure test only; never opens a DB, charges, sends emails or creates a fiscal document.
$count = 0;
$eq = static function (mixed $actual, mixed $expected, string $label) use (&$count): void {
    if ($actual !== $expected) {
        throw new LogicException($label . ' expected ' . var_export($expected, true)
            . ' got ' . var_export($actual, true));
    }
    ++$count;
};
$reject = static function (array $row, string $reason, array $context = []) use (&$count): void {
    try {
        CourseTemporalPromotionProof::fromSelectedRow(
            $row, $context['idPrice'] ?? 4, $context['course'] ?? 'ABC',
            $context['hours'] ?? '30', $context['edition'] ?? 'OCT',
            $context['base'] ?? '100.00', $context['at'] ?? 200
        );
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== $reason) {
            throw new LogicException('Wrong failure: ' . $error->getMessage() . '; expected ' . $reason);
        }
        ++$count;
        return;
    }
    throw new LogicException('Expected rejection ' . $reason);
};
$row = [
    'ID' => '33', 'ID_PREU' => '4', 'TIPUS' => '20', 'CURS' => 'ABC',
    'MES' => 'OCT', 'START_EPOCH' => '100', 'END_EPOCH' => '300',
    'PERCENTATGE' => '20', 'PREU' => '80.00',
];
$proof = CourseTemporalPromotionProof::fromSelectedRow($row, 4, 'ABC', '30', 'OCT', '100.00', 200);
foreach ([
    'origin' => 'PROMOCIO_TEMPORAL', 'source_table' => 'descomptes',
    'discount_id' => 33, 'discount_type' => 20, 'price_id' => 4,
    'valid_from_epoch' => 100, 'valid_to_epoch' => 300,
    'evaluated_at_epoch' => 200, 'base_amount' => '100.00',
    'net_amount' => '80.00', 'discount_amount' => '20.00',
    'discount_pct' => 20, 'mode' => 'PERCENT',
] as $key => $value) {
    $eq($proof[$key], $value, $key);
}
$eq(strlen($proof['rule_fingerprint']), 64, 'stable fingerprint length');
$eq(isset($proof['DNI']), false, 'PII absent');
$eq(CourseTemporalPromotionProof::fromSelectedRow($row, 4, 'ABC', '30', 'OCT', '100.00', 200)['rule_fingerprint'],
    $proof['rule_fingerprint'], 'stable same-row fingerprint');
foreach ([100, 300] as $at) {
    $eq(CourseTemporalPromotionProof::fromSelectedRow($row, 4, 'ABC', '30', 'OCT', '100.00', $at)['net_amount'],
        '80.00', 'inclusive timestamp boundary');
}
$amount = array_replace($row, ['PERCENTATGE' => 25, 'PREU' => '75.00', 'CURS' => 'TOTS', 'MES' => 'TOTS', 'END_EPOCH' => null]);
$amountProof = CourseTemporalPromotionProof::fromSelectedRow($amount, 4, 'ABC', '30', 'OCT', '100.00', 999999);
$eq($amountProof['discount_amount'], '25.00', '25 percent of the original 100 EUR tariff');
$eq($amountProof['discount_pct'], 25, 'frozen approved percentage');
$eq($amountProof['mode'], 'PERCENT', 'no implicit fixed-amount mode');
$eq($amountProof['valid_to_epoch'], null, 'open-ended period');
$eq($amountProof['enrollment_course_code'], 'ABC', 'freeze selected course code');
$eq($amountProof['enrollment_hours'], '30', 'freeze selected course hours');
$eq($amountProof['enrollment_edition'], 'OCT', 'freeze selected edition');
$altContextProof = CourseTemporalPromotionProof::fromSelectedRow(
    $amount, 4, 'DEF', '30', 'NOV', '100.00', 999999
);
$eq($amountProof['rule_fingerprint'] !== $altContextProof['rule_fingerprint'],
    true, 'same catalogue row with different enrollment context has different fingerprint');

$eq(CourseTemporalPromotionProof::fromSelectedRow(array_replace($row, ['CURS' => '30']), 4, 'ABC', '30', 'OCT', '100.00', 200)['discount_id'], 33, 'hours scope');
$eq(CourseTemporalPromotionProof::fromSelectedRow(array_replace($row, ['TIPUS' => 15]), 4, 'ABC', '30', 'OCT', '100.00', 200)['discount_type'], 15,
    'type 15 is not silently removed; compatibility belongs to caller');
$eq(CourseTemporalPromotionProof::fromSelectedRow(array_replace($row, ['PREU' => '0.04', 'PERCENTATGE' => '25']), 4, 'ABC', '30', 'OCT', '0.06', 200)['discount_amount'],
    '0.02', 'percent rounding half-up in cents');
$eq($proof['rule_fingerprint'] !== CourseTemporalPromotionProof::fromSelectedRow(array_replace($row, ['END_EPOCH' => '301']), 4, 'ABC', '30', 'OCT', '100.00', 200)['rule_fingerprint'],
    true, 'expiry update changes fingerprint');
$eq($proof['rule_fingerprint'] !== CourseTemporalPromotionProof::fromSelectedRow(array_replace($row, ['PREU' => '75.00', 'PERCENTATGE' => 25]), 4, 'ABC', '30', 'OCT', '100.00', 200)['rule_fingerprint'],
    true, 'net price update changes fingerprint');
$reject($row, 'COURSE_TEMPORAL_NOT_CURRENT', ['at' => 99]);
$reject($row, 'COURSE_TEMPORAL_NOT_CURRENT', ['at' => 301]);
$reject(array_replace($row, ['END_EPOCH' => '99']), 'COURSE_TEMPORAL_NOT_CURRENT');
$reject(array_replace($row, ['START_EPOCH' => 'n/a']), 'COURSE_TEMPORAL_WINDOW_INVALID');
$reject(array_replace($row, ['CURS' => 'OTHER']), 'COURSE_TEMPORAL_SCOPE_INVALID');
$reject(array_replace($row, ['MES' => 'NOV']), 'COURSE_TEMPORAL_SCOPE_INVALID');
$reject(array_replace($row, ['ID_PREU' => 5]), 'COURSE_TEMPORAL_RULE_NOT_APPLICABLE');
$reject(array_replace($row, ['ID' => 0]), 'COURSE_TEMPORAL_RULE_NOT_APPLICABLE');
$reject(array_replace($row, ['TIPUS' => 10]), 'COURSE_TEMPORAL_RULE_NOT_APPLICABLE');
$reject(array_replace($row, ['TIPUS' => 100]), 'COURSE_TEMPORAL_RULE_NOT_APPLICABLE');
$reject(array_replace($row, ['PREU' => '80.01']), 'COURSE_TEMPORAL_PERCENT_MISMATCH');
$reject(array_replace($row, ['PERCENTATGE' => '101']), 'COURSE_TEMPORAL_PERCENT_INVALID');
$reject(array_replace($row, ['PERCENTATGE' => '0']), 'COURSE_TEMPORAL_PERCENT_INVALID');
$reject(array_replace($row, ['PERCENTATGE' => '100']), 'COURSE_TEMPORAL_PERCENT_INVALID');
$reject(array_replace($row, ['PERCENTATGE' => '2a']), 'COURSE_TEMPORAL_PERCENT_INVALID');
$reject(array_replace($row, ['PREU' => '100.00']), 'COURSE_TEMPORAL_PRICE_INVALID');
$reject(array_replace($row, ['PREU' => '101.00']), 'COURSE_TEMPORAL_PRICE_INVALID');
$reject(array_replace($row, ['PREU' => '0.00', 'PERCENTATGE' => '100']), 'COURSE_TEMPORAL_PRICE_INVALID');
$reject(array_replace($row, ['PREU' => -1]), 'COURSE_TEMPORAL_MONEY_INVALID');
$reject(array_replace($row, ['PREU' => 80.0]), 'COURSE_TEMPORAL_MONEY_INVALID');
$reject($row, 'COURSE_TEMPORAL_CONTEXT_INVALID', ['base' => '100.00', 'course' => '']);
$reject($row, 'COURSE_TEMPORAL_MONEY_INVALID', ['base' => '1e2']);
echo "UC-020c pure proof: {$count} checks PASS (no DB / no write / no E2E)\n";
