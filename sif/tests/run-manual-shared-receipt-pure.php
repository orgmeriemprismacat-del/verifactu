<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\ManualSharedExistingInvoicePaymentServiceTest::class,
    \Prisma\Sif\Tests\Unit\SharedManualPaymentAttributionGuardTest::class,
    \Prisma\Sif\Tests\Unit\ManualSharedIntranetReceiptAdapterTest::class,
    \Prisma\Sif\Tests\Unit\ManualSharedReceiptPreviewServiceTest::class,
    \Prisma\Sif\Tests\Unit\ManualSharedGlobalInvoiceScopeTest::class,
];
$passed = 0;
$failed = 0;
foreach ($classes as $class) {
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo '[PASS] ' . $method->getName() . PHP_EOL;
        ++$passed;
    } catch (Throwable $error) {
        echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL;
        ++$failed;
    }
    }
}
echo "Manual shared receipt gate: {$passed} PASS / {$failed} FAIL" . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
