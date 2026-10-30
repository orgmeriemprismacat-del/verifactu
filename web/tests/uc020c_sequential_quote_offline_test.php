<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/inc/CoursePromotionSequentialQuote.php';

// Real pure pricing production code, synthetic server-row inputs; no mysqli,
// no claim, no enrollment, no Redsys, no fiscal invoice.
$count = 0;
$baseRow = [
    'ID' => '42', 'CODI_DESCOMPTE' => 'AUTUMN10',
    'ACUM' => '1', 'TIPUS_CALC' => '0',
    'PERCENTATGE' => '10', 'PREU' => '0.00', 'PREU_FIX' => '0.00',
    'USED' => '0', 'VALID_NOW' => '1',
];
$assert = static function (bool $pass, string $why) use (&$count): void {
    if (!$pass) throw new LogicException('Sequential quote regression: ' . $why);
    ++$count;
};
$reject = static function (array $row, string $expected, int $previous = 8000,
    int $base = 10000) use (&$count): void {
    try {
        CoursePromotionSequentialQuote::calculate($base, $previous, $row);
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== $expected) {
            throw new LogicException(
                'Expected ' . $expected . ', got ' . $error->getMessage()
            );
        }
        ++$count;
        return;
    }
    throw new LogicException('Invalid quote was accepted: ' . $expected);
};
$stack = CoursePromotionSequentialQuote::calculate(10000, 8000, $baseRow);
$assert($stack['acum'] === 1 && $stack['promotion_basis_cents'] === 8000,
    'ACUM1 applies coupon to discounted net');
$assert($stack['final_net_cents'] === 7200,
    '100 euros less 20 pct then 10 pct = 72 euros');
$assert($stack['components_cents'] === ['existing' => 2000, 'promotion' => 800],
    'separate 20 and 8 euro components');
$assert($stack['total_reduction_cents'] === 2800,
    'fiscal gross minus two reductions equals net');
$alone = CoursePromotionSequentialQuote::calculate(
    10000, 8000, array_replace($baseRow, ['ACUM' => '0'])
);
$assert($alone['acum'] === 0 && $alone['promotion_basis_cents'] === 10000,
    'ACUM0 uses original base not discounted net');
$assert($alone['final_net_cents'] === 9000,
    '100 euros less standalone 10 pct = 90 euros');
$assert($alone['components_cents'] === ['existing' => 0, 'promotion' => 1000],
    'ACUM0 replaces earlier discount, does not double-apply');
$assert($alone['quote_fingerprint'] !== $stack['quote_fingerprint'],
    'ACUM change changes quote fingerprint');
$assert($alone['replaces_existing_discount'] === true
    && $alone['raises_price_against_current'] === true,
    '90 EUR replaces earlier 80 EUR only with explicit price reconfirmation');
$assert($stack['replaces_existing_discount'] === false
    && $stack['raises_price_against_current'] === false,
    'ACUM1 preserves earlier discount and cannot raise the current net');
$percentStandalone = CoursePromotionSequentialQuote::calculate(
    10000, 10000, $baseRow
);
$assert($percentStandalone['final_net_cents'] === 9000
    && $percentStandalone['existing_reduction_cents'] === 0,
    'ACUM1 without earlier discount uses original base');
$fiveEuro = array_replace($baseRow, [
    'TIPUS_CALC' => '1', 'PREU' => '5.00'
]);
$fiveStack = CoursePromotionSequentialQuote::calculate(10000, 8000, $fiveEuro);
$fiveAlone = CoursePromotionSequentialQuote::calculate(
    10000, 8000, array_replace($fiveEuro, ['ACUM' => '0'])
);
$assert($fiveStack['final_net_cents'] === 7500
    && $fiveStack['components_cents'] === ['existing' => 2000, 'promotion' => 500],
    'flat reduction of 5 EUR after existing discount');
$assert($fiveAlone['final_net_cents'] === 9500
    && $fiveAlone['components_cents']['existing'] === 0,
    'flat reduction of 5 EUR from base when ACUM0');
$fixed = array_replace($baseRow, [
    'TIPUS_CALC' => '2', 'PREU_FIX' => '70.00'
]);
$fixedStack = CoursePromotionSequentialQuote::calculate(10000, 8000, $fixed);
$fixedAlone = CoursePromotionSequentialQuote::calculate(
    10000, 8000, array_replace($fixed, ['ACUM' => '0'])
);
$assert($fixedStack['final_net_cents'] === 7000
    && $fixedStack['promotion_reduction_cents'] === 1000,
    'fixed final price only reduces current discounted net');
$assert($fixedAlone['final_net_cents'] === 7000
    && $fixedAlone['promotion_reduction_cents'] === 3000,
    'fixed final price from original base, without stacking first discount');
$reject(array_replace($fixed, ['PREU_FIX' => '85.00']),
    'COURSE_PROMOTION_NET_NOT_PAYABLE'); // would raise the 80 EUR net
$reject(array_replace($fiveEuro, ['PREU' => '80.00']),
    'COURSE_PROMOTION_NET_NOT_PAYABLE');
$reject(array_replace($baseRow, ['ACUM' => '2']),
    'COURSE_PROMOTION_ACUM_INVALID');
$reject(array_replace($baseRow, ['ACUM' => null]),
    'COURSE_PROMOTION_ACUM_INVALID');
$reject(array_replace($baseRow, ['ACUM' => true]),
    'COURSE_PROMOTION_ACUM_INVALID');
$reject(array_replace($baseRow, ['TIPUS_CALC' => '3']),
    'COURSE_PROMOTION_MODE_INVALID');
$reject(array_replace($baseRow, ['TIPUS_CALC' => 0.0]),
    'COURSE_PROMOTION_MODE_INVALID');
$reject(array_replace($baseRow, ['PERCENTATGE' => '0']),
    'COURSE_PROMOTION_PERCENT_INVALID');
$reject(array_replace($baseRow, ['PERCENTATGE' => '100']),
    'COURSE_PROMOTION_PERCENT_INVALID');
$reject(array_replace($baseRow, ['PERCENTATGE' => '10.5']),
    'COURSE_PROMOTION_PERCENT_INVALID');
$reject(array_replace($baseRow, ['PREU_FIX' => '69.001', 'TIPUS_CALC' => '2']),
    'COURSE_PROMOTION_FIXED_INVALID');
$reject(array_replace($baseRow, ['PREU' => 5.25, 'TIPUS_CALC' => '1']),
    'COURSE_PROMOTION_AMOUNT_INVALID');
$reject(array_replace($baseRow, ['USED' => '1']),
    'COURSE_PROMOTION_ALREADY_CLAIMED');
$reject(array_replace($baseRow, ['VALID_NOW' => '0']),
    'COURSE_PROMOTION_SOURCE_NOT_CURRENT');
$reject(array_replace($baseRow, ['CODI_DESCOMPTE' => 'not a code']),
    'COURSE_PROMOTION_CODE_INVALID');
$reject(array_replace($baseRow, ['ID' => 0]),
    'COURSE_PROMOTION_ROW_ID_INVALID');
$reject($baseRow, 'COURSE_PROMOTION_BASE_INVALID', 0);
$reject($baseRow, 'COURSE_PROMOTION_BASE_INVALID', 10001);
$reject($baseRow, 'COURSE_PROMOTION_NET_NOT_PAYABLE', 1, 1);
for ($base = 25; $base <= 1025; $base += 10) {
    $previous = intdiv($base * 4, 5);
    if ($previous < 1) continue;
    foreach ([5, 10, 20, 37, 50, 75, 99] as $pct) {
        foreach ([0, 1] as $acum) {
            $row = array_replace($baseRow, [
                'ACUM' => (string) $acum,
                'PERCENTATGE' => (string) $pct,
            ]);
            $basis = $acum === 1 ? $previous : $base;
            $cut = intdiv($basis * $pct + 50, 100);
            if ($cut <= 0 || $cut >= $basis) continue;
            $quote = CoursePromotionSequentialQuote::calculate(
                $base, $previous, $row
            );
            $assert($quote['final_net_cents'] === $basis - $cut,
                'property net based on approved accumulation');
            $assert($quote['total_reduction_cents'] + $quote['final_net_cents'] === $base,
                'property gross equals net plus all fiscal reductions');
            $assert(array_sum($quote['components_cents'])
                === $quote['total_reduction_cents'],
                'property each component exactly reconciles');
        }
    }
}
echo "UC-020c sequential coupon pricing ACUM=1/0: {$count} PASS (pure, no DB)\n";
