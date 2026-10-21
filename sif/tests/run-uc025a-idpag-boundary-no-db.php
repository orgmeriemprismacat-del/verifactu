<?php

declare(strict_types=1);

// Full production IdpagInspectionService via SIF autoloader, no DB or network.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\IdpagInspectionService;

$service = (new ReflectionClass(IdpagInspectionService::class))->newInstanceWithoutConstructor();
$parse = new ReflectionMethod(IdpagInspectionService::class, 'idpagIdentifier');
$pass = 0;
$check = static function (bool $condition, string $title) use (&$pass): void {
    if (!$condition) throw new RuntimeException('[FAIL] ' . $title);
    ++$pass;
    echo '[PASS] ', $title, PHP_EOL;
};
foreach ([
    [0, true, 0], ['0', true, 0], ['15', false, 15],
    ['2147483648', false, 2147483648],
    ['9999999999', false, 9999999999],
    ['9007199254740991', false, 9007199254740991],
    ['9007199254740992', false, '9007199254740992'],
    ['9007199254740993', false, '9007199254740993'],
    ['9223372036854775807', false, '9223372036854775807'],
    ['9223372036854775808', false, '9223372036854775808'],
    ['18446744073709551615', false, '18446744073709551615'],
] as [$value, $zero, $expected]) {
    $check($parse->invoke($service, $value, $zero) === $expected, 'exact unsigned ' . (string) $value);
}
foreach ([
    ['0', false], [-1, false], [true, false], [null, false], [[], false],
    ['01', false], ['+1', false], [' 1', false], ['1 ', false],
    ['1.0', false], ['1e4', false], ['18446744073709551616', false],
    [1.25, false], ['', false], ['-0', true],
] as [$value, $zero]) {
    try {
        $parse->invoke($service, $value, $zero);
        throw new RuntimeException('[FAIL] malformed IDPAG accepted');
    } catch (SifException $error) {
        $check($error->getCode() === 422, 'invalid IDPAG refused');
    }
}
echo "UC-025a BIGINT: {$pass} PASS / 0 FAIL (no DB)\n";
