<?php

declare(strict_types=1);

// Reflect the real production matching policy; no SQL or network.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Service\TpvReconciliationService;

$target = (new ReflectionClass(TpvReconciliationService::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod(TpvReconciliationService::class, 'sameIdpag');
$passes = 0;
$check = static function (bool $condition, string $title) use (&$passes): void {
    if (!$condition) throw new RuntimeException('[FAIL] ' . $title);
    ++$passes;
    echo '[PASS] ', $title, PHP_EOL;
};
foreach ([[15, '15'], ['15', 15],
    ['18446744073709551615', '18446744073709551615'],
    ['2147483648', '2147483648']] as [$a, $b]) {
    $check($method->invoke($target, $a, $b) === true, 'identical canonical IDPAG');
}
foreach ([[15, 16], [15, null], [null, 15], ['015', '15'],
    ['15', '15 '], ['15', '1e1'], [0, 0], [1.5, '15'],
    ['18446744073709551614', '18446744073709551615'],
    ['18446744073709551616', '18446744073709551616']] as [$a, $b]) {
    $check($method->invoke($target, $a, $b) === false, 'unsafe IDPAG refused');
}
echo "UC025 payment identity: {$passes} PASS / 0 FAIL (no DB)\n";
