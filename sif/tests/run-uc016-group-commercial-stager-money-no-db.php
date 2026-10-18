<?php

declare(strict_types=1);

/**
 * UC-016: execute the real private commercial-stager money boundary without
 * starting a PDO transaction, issuing an invoice or calling external services.
 * This test requires the canonical SIF autoloader and PHP CLI only.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupInvoiceCommercialStager;

$ref = new ReflectionClass(GroupInvoiceCommercialStager::class);
$service = $ref->newInstanceWithoutConstructor();
$money = $ref->getMethod('money');
$positive = $ref->getMethod('positiveMoney');
$equals = $ref->getMethod('moneyEquals');
$positiveId = $ref->getMethod('positiveInt');
foreach ([1, '1', 2026, '2026'] as $id) {
    $expected = (int) $id;
    if ($positiveId->invoke($service, $id, 'group source ID') !== $expected) {
        throw new RuntimeException('Canonical group source ID was changed');
    }
    ++$pass;
}
foreach ([
    0, '0', '-1', '01', ' 1 ', '+1', '1e2',
    true, false, 1.0, [], null,
    '9223372036854775808', '9999999999999999999999'
] as $invalid) {
    try {
        $positiveId->invoke($service, $invalid, 'group source ID');
        throw new RuntimeException('Noncanonical group source ID accepted');
    } catch (SifException $error) {
        if ($error->getCode() !== 422) {
            throw new RuntimeException('Wrong source-ID rejection code');
        }
        ++$pass;
    }
}

$pass = 0;
$check = static function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) throw new RuntimeException('UC016_STAGER_MONEY_FAIL: ' . $label);
    ++$pass;
};
$reject = static function (callable $callback, string $label) use ($check): void {
    try {
        $callback();
    } catch (SifException $error) {
        $check($error->getCode() === 422, $label . ' rejected with validation/422');
        return;
    }
    throw new RuntimeException('UC016_STAGER_MONEY_UNSAFE: ' . $label);
};

foreach ([
    ['0.00', '0.00'], ['0', '0.00'], ['0.01', '0.01'],
    ['1', '1.00'], ['1.0', '1.00'], ['80.00', '80.00'],
    ['1000000000.25', '1000000000.25'], [1, '1.00'],
] as [$value, $expected]) {
    $check($money->invoke($service, $value, 'group amount') === $expected,
        'exact nonnegative normalisation ' . var_export($value, true));
}

foreach ([
    ['-0.01', 'negative'], ['1.005', 'subcent'],
    ['1e2', 'scientific notation'], [1.005, 'float'],
    [true, 'boolean'], [[], 'array'], [null, 'missing'],
    ['10000000000.00', 'excessive size'],
    ['NaN', 'not a number'],
] as [$value, $label]) {
    $reject(static fn () => $money->invoke($service, $value, 'group amount'), $label);
}

foreach ([
    ['0.01', '0.01'], ['1', '1.00'], [1, '1.00'],
] as [$value, $expected]) {
    $check($positive->invoke($service, $value, 'group amount') === $expected,
        'positive commercial cents ' . var_export($value, true));
}
foreach (['0.00', '0', 0, '-0.01', '1.005', 1.005, true, null] as $value) {
    $reject(static fn () => $positive->invoke($service, $value, 'group amount'),
        'invalid positive amount ' . var_export($value, true));
}
foreach ([
    ['1.00', '1', true],
    ['1.00', '01.00', true],
    ['0.00', 0, true],
    ['100.00', '1e2', false],
    ['1.01', '1.005', false],
    ['1.00', 1.0, false],
    ['1.00', true, false],
    ['1.00', '1.01', false],
    [null, '1.00', false],
] as [$left, $right, $expected]) {
    $check($equals->invoke($service, $left, $right) === $expected,
        'no float-rounded equivalence ' . var_export([$left, $right], true));
}

echo "UC016 commercial stager exact-money: $pass PASS / 0 FAIL, no DB/network" . PHP_EOL;
