<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\EconomicPaymentDistributionPlannerTest::class,
    \Prisma\Sif\Tests\Unit\GroupedInstallmentDiscountAllocationPlannerTest::class,
    \Prisma\Sif\Tests\Unit\GroupedInstallmentFiscalRoutingContractTest::class,
    \Prisma\Sif\Tests\Unit\RedsysFullInvoiceAmountGuardTest::class,
];
$passed = 0;
$failed = 0;

foreach ($classes as $class) {
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        $name = $class . '::' . $method->getName();
        try {
            $method->invoke($test);
            echo "[PASS] {$name}\n";
            ++$passed;
        } catch (Throwable $exception) {
            fwrite(STDERR, "[FAIL] {$name}: {$exception->getMessage()}\n");
            ++$failed;
        }
    }
}

echo "PACK/GRUP fiscal fractions (no DB): {$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
