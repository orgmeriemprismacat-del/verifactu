<?php

declare(strict_types=1);

// UC-020: compare the server-side AP V2 policy with the legacy SQL conditions
// GENERAT=1 and UPPER(`INSC CURS`)!='D' AND !='M'. No database is opened.
require_once __DIR__ . '/../src/Domain/PrismaStudentDiscountPolicy.php';

use Prisma\Sif\Domain\PrismaStudentDiscountPolicy;

$base = [
    'ID' => 41,
    'A_PAGAR' => '120.00',
    'PAGAMENT' => '0.00',
    'GENERAT' => 0,
    'OBSERVACIONS' => '',
    'INSC_CURS' => '1',
];
$cases = [
    'paid_positive' => [['PAGAMENT' => '120.00'], true, 'POSITIVE_PAYMENT'],
    'paid_partial' => [['PAGAMENT' => '5.00'], true, 'POSITIVE_PAYMENT'],
    'gift' => [['A_PAGAR' => '0.00', 'OBSERVACIONS' => 'Ha fet un CURS REGAL', 'GIFT_RECONCILED' => 1], true, 'GIFT_COURSE'],
    'generated_integer_one' => [['GENERAT' => 1], true, 'GENERATED'],
    'generated_string_one' => [['GENERAT' => '1'], true, 'GENERATED'],
    'generated_decimal_one' => [['GENERAT' => '1.0'], true, 'GENERATED'],
    'generated_boolean_true' => [['GENERAT' => true], true, 'GENERATED'],
    'generated_integer_two_denied' => [['GENERAT' => 2], false, 'NO_ELIGIBLE_HISTORY'],
    'generated_negative_denied' => [['GENERAT' => -1], false, 'NO_ELIGIBLE_HISTORY'],
    'generated_text_no_denied' => [['GENERAT' => 'no'], false, 'NO_ELIGIBLE_HISTORY'],
    'generated_text_false_denied' => [['GENERAT' => 'false'], false, 'NO_ELIGIBLE_HISTORY'],
    'generated_text_one_suffix_denied' => [['GENERAT' => '1abc'], false, 'NO_ELIGIBLE_HISTORY'],
    'generated_zero_denied' => [['GENERAT' => '0'], false, 'NO_ELIGIBLE_HISTORY'],
    'generated_empty_denied' => [['GENERAT' => ''], false, 'NO_ELIGIBLE_HISTORY'],
    'status_d_denied' => [['PAGAMENT' => '50.00', 'INSC_CURS' => 'D'], false, 'NO_ELIGIBLE_HISTORY'],
    'status_m_denied' => [['PAGAMENT' => '50.00', 'INSC_CURS' => 'M'], false, 'NO_ELIGIBLE_HISTORY'],
    'status_d_lower_denied' => [['PAGAMENT' => '50.00', 'INSC_CURS' => 'd'], false, 'NO_ELIGIBLE_HISTORY'],
    'status_null_with_payment_denied' => [['PAGAMENT' => '50.00', 'INSC_CURS' => null], false, 'NO_ELIGIBLE_HISTORY'],
    'status_null_generated_denied' => [['GENERAT' => 1, 'INSC_CURS' => null], false, 'NO_ELIGIBLE_HISTORY'],
    'status_blank_with_payment_allowed' => [['PAGAMENT' => '50.00', 'INSC_CURS' => ''], true, 'POSITIVE_PAYMENT'],
    'invoice_only_does_not_count' => [['FACTURA_RELACIONADA' => 901], false, 'NO_ELIGIBLE_HISTORY'],
    'generated_text_but_paid_eligible' => [['GENERAT' => 'no', 'PAGAMENT' => '20.00'], true, 'POSITIVE_PAYMENT'],
    'zero_due_without_gift_denied' => [['A_PAGAR' => '0.00', 'PAGAMENT' => '0.00'], false, 'NO_ELIGIBLE_HISTORY'],
    'zero_due_gift_allowed' => [['A_PAGAR' => '0.00', 'OBSERVACIONS' => 'curs regal', 'GIFT_RECONCILED' => 1], true, 'GIFT_COURSE'],
    'gift_r_pending_generated' => [['INSC_CURS' => 'R', 'A_PAGAR' => 0, 'GENERAT' => 1], false, 'NO_ELIGIBLE_HISTORY'],
    'gift_r_reconciled' => [['INSC_CURS' => 'R', 'A_PAGAR' => 0, 'GIFT_RECONCILED' => '1'], true, 'GIFT_COURSE'],
    'gift_legacy_pending_generated' => [['OBSERVACIONS' => 'CURS REGAL', 'A_PAGAR' => 0, 'GENERAT' => 1], false, 'NO_ELIGIBLE_HISTORY'],
    'gift_type_r_pending_paid' => [['TIPUS_INSC' => 'R', 'PAGAMENT' => 120], false, 'NO_ELIGIBLE_HISTORY'],
    'generated_but_status_d_denied' => [['GENERAT' => 1, 'INSC_CURS' => 'D'], false, 'NO_ELIGIBLE_HISTORY'],
];

$passed = 0;
$failed = 0;
$policy = new PrismaStudentDiscountPolicy();
foreach ($cases as $name => [$changes, $eligible, $reason]) {
    $actual = $policy->evaluate([array_replace($base, $changes)]);
    if ($actual['eligible'] === $eligible
        && $actual['reason'] === $reason
        && $actual['rule_version'] === PrismaStudentDiscountPolicy::RULE_VERSION) {
        echo "PASS $name\n";
        $passed++;
    } else {
        echo "FAIL $name: expected " . json_encode([$eligible, $reason])
            . ' obtained ' . json_encode([$actual['eligible'], $actual['reason']]) . "\n";
        $failed++;
    }
}

// Missing alias or nullable SQL column cannot grant a history row.
foreach ([
    'missing_status' => ['PAGAMENT' => '50.00'],
    'null_alias_over_legacy_key' => ['PAGAMENT' => '50.00', 'INSC_CURS' => null, 'INSC CURS' => '1'],
] as $name => $changes) {
    $row = $name === 'missing_status' ? array_diff_key($base, ['INSC_CURS' => 1]) : $base;
    $actual = $policy->evaluate([array_replace($row, $changes)]);
    if (($actual['eligible'] ?? null) === false) {
        echo "PASS $name\n";
        $passed++;
    } else {
        echo "FAIL $name: nullable or missing SQL status erroneously grants AP\n";
        $failed++;
    }
}

// The two supported result-key shapes remain accepted, and excluded rows do
// not conceal a later valid record. This proves compatibility with the caller.
$legacyKey = $base;
unset($legacyKey['INSC_CURS']);
$legacyKey['INSC CURS'] = '1';
$legacyKey['PAGAMENT'] = '12.00';
$actual = $policy->evaluate([$legacyKey]);
if ($actual['eligible'] === true && $actual['reason'] === 'POSITIVE_PAYMENT') {
    echo "PASS legacy_key_shape\n";
    $passed++;
} else {
    echo "FAIL legacy_key_shape\n";
    $failed++;
}
$excluded = array_replace($base, ['ID' => 40, 'PAGAMENT' => '30.00', 'INSC_CURS' => 'M']);
$valid = array_replace($base, ['ID' => 41, 'PAGAMENT' => '20.00']);
$actual = $policy->evaluate([$excluded, $valid]);
if ($actual['eligible'] === true && $actual['evidence']['source_id'] === 41) {
    echo "PASS excluded_then_valid\n";
    $passed++;
} else {
    echo "FAIL excluded_then_valid\n";
    $failed++;
}

echo "UC-020 AP V2 SQL parity: $passed PASS / $failed FAIL\n";
exit($failed === 0 ? 0 : 1);
