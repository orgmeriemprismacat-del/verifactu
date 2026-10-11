<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Unit/RedsysFullInvoiceAmountGuardTest.php';

use Prisma\Sif\Tests\Unit\RedsysFullInvoiceAmountGuardTest;

$test = new RedsysFullInvoiceAmountGuardTest();
$passed = 0;
$failed = 0;

foreach (get_class_methods($test) as $name) {
    if (!str_starts_with($name, 'test')) {
        continue;
    }
    try {
        $test->$name();
        echo "[PASS] {$name}\n";
        ++$passed;
    } catch (Throwable $exception) {
        fwrite(STDERR, "[FAIL] {$name}: {$exception->getMessage()}\n");
        ++$failed;
    }
}

echo "Redsys fiscal amount guard: {$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
