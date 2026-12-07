<?php
declare(strict_types=1);

/**
 * UC-015 evidence-only money regression. No MySQL, Redsys, SMTP or AEAT.
 * Checks the real verifier's private normalization using reflection; does
 * not change visibility of production methods or issue a payment.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require dirname(__DIR__) . '/src/autoload.php';

$verifier = new \Prisma\Sif\Service\RedsysPackEvidenceVerifier();
$money = new ReflectionMethod($verifier, 'money');
$sum = new ReflectionMethod($verifier, 'sumMoney');
$legacyAmounts = new ReflectionMethod($verifier, 'legacyAmountsMatch');
$checks = 0;
$failed = 0;

$assert = static function (string $label, ?string $expected, ?string $actual) use (&$checks, &$failed): void {
    ++$checks;
    if ($expected !== $actual) {
        ++$failed;
        fwrite(STDERR, '[FAIL] ' . $label . ': expected '
            . var_export($expected, true) . ', got '
            . var_export($actual, true) . PHP_EOL);
    }
};

foreach ([
    ['plain decimal', '12.30', '12.3'],
    ['integer string from DECIMAL COALESCE', '0.00', '0'],
    ['integer from PDO', '5.00', 5],
    ['negative discount', '-0.01', '-0.01'],
    ['high exact decimal', '9999999999.99', '9999999999.99'],
    ['subcent must not round', null, '10.005'],
    ['scientific notation must not normalize', null, '1e2'],
    ['floating point must not be evidence', null, 1.2],
    ['array must not be evidence', null, ['10.00']],
    ['null is no evidence', null, null],
    ['malformed evidence', null, 'abc'],
] as [$label, $expected, $value]) {
    $assert($label, $expected, $money->invoke($verifier, $value));
}

foreach ([
    ['integer cents sum', '0.30', ['0.10', '0.20']],
    ['discount signed sum', '0.25', ['0.10', '0.20', '-0.05']],
    ['sum without float loss', '10000000000.00', ['9999999999.99', '0.01']],
    ['one-cent sum', '0.01', ['0.01']],
    ['empty list is missing evidence', null, []],
    ['subcent poisons sum', null, ['0.01', '1.005']],
    ['scientific poisons sum', null, ['0.01', '1e2']],
    ['float poisons sum', null, ['0.01', 0.2]],
] as [$label, $expected, $values]) {
    $assert($label, $expected, $sum->invoke($verifier, $values));
}

// A pair of absent or invalid amounts must never prove historic settlement.
// This regression invokes the actual private policy method, without a DB.
foreach ([
    ['both legacy amounts absent', false, null, null],
    ['two malformed amounts', false, 'bad', 'bad'],
    ['both subcent amounts', false, '10.005', '10.005'],
    ['due is missing', false, null, '12.00'],
    ['paid is missing', false, '12.00', null],
    ['different exact cents', false, '12.00', '11.99'],
    ['equivalent exact decimal formats', true, '12', '12.00'],
    ['exact high historical settlement', true, '9999999999.99', '9999999999.99'],
] as [$label, $expected, $due, $paid]) {
    ++$checks;
    $actual = $legacyAmounts->invoke($verifier, $due, $paid);
    if ($actual !== $expected) {
        ++$failed;
        fwrite(STDERR, '[FAIL] ' . $label . ': expected '
            . var_export($expected, true) . ', got '
            . var_export($actual, true) . PHP_EOL);
    }
}

echo "UC-015 evidence decimal boundary: " . ($checks - $failed)
    . " PASS, $failed FAIL ($checks checks)" . PHP_EOL;
exit($failed === 0 && $checks === 27 ? 0 : 1);
