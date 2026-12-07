<?php
declare(strict_types=1);

/**
 * UC-020a: pure POST-pricing gate cases; does not connect to DB or SOAP.
 * Run with: php -n web/tests/uc020a_pricing_off_gate_test.php
 */
require_once dirname(__DIR__) . '/app/inc/CourseRegistrationDevActivation.php';

$checks = 0;
$check = static function (bool $condition, string $description) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $description);
    }
    ++$checks;
};

foreach ([
    [false, '2', true],
    [false, 2, true],
    [false, 2.0, false],
    [false, '02', false],
    [false, '2.00', false],
    [false, '2e0', false],
    [false, '0', false],
    [false, '1', false],
    [false, '3', false],
    [false, '15', false],
    [false, '2spoof', false],
    [false, null, false],
    [false, [], false],
    [true, '0', true],
    [true, '1', true],
    [true, '2', true],
    [true, [], true],
] as [$flag, $claim, $expected]) {
    $check(
        CourseRegistrationDevActivation::mustValidateSubmittedDiscount($flag, $claim) === $expected,
        'pricing flag ' . ($flag ? 'ON' : 'OFF') . ', claimed type ' . var_export($claim, true)
    );
}


foreach ([['0', 0], ['1', 1], ['2', 2], [2, 2], ['15', 15], ['99', 99], ['999', 999]] as [$raw, $expected]) {
    $check(CourseRegistrationDevActivation::parseSubmittedDiscountType($raw) === $expected,
        'canonical discount ' . var_export($raw, true));
}
foreach ([null, [], ['2'], true, false, 2.0, 2.5, '-2', '+2', '02', '2.0',
    '2.00', '2e0', '2spoof', ' 2', '2 ', "2\n", '0x2', '9999', '1.2'] as $raw) {
    $check(CourseRegistrationDevActivation::parseSubmittedDiscountType($raw) === null,
        'malformed discount rejected before POST effects: ' . var_export($raw, true));
}

$check(CourseRegistrationDevActivation::authoritativePricing('development', 'web_dev', false),
    'existing WEB-DEV default ON preserved');
$check(!CourseRegistrationDevActivation::authoritativePricing('development', 'web_dev', '0'),
    'explicit WEB-DEV rollback OFF preserved');
$check(!CourseRegistrationDevActivation::authoritativePricing('production', 'web', false),
    'production default OFF preserved');
$check(CourseRegistrationDevActivation::authoritativePricing('production', 'web', '1'),
    'production explicit ON preserved');

echo "UC-020a POST pricing OFF gate: {$checks} pure checks PASS\n";
