<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\ConfirmedInvoicePaymentBalanceReaderTest::class,
    \Prisma\Sif\Tests\Unit\ManualCliMoneyAmountTest::class,
    \Prisma\Sif\Tests\Unit\EnrollmentFundReconciliationAttributionTest::class,
];
$passed = $failed = 0;
foreach ($classes as $class) {
    $instance = new $class();
    foreach ((new ReflectionClass($instance))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($instance);
            ++$passed;
            echo '[PASS] ' . $class . '::' . $method->getName() . PHP_EOL;
        } catch (Throwable $error) {
            ++$failed;
            echo '[FAIL] ' . $class . '::' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL;
        }
    }
}
echo "UC-023 shared ledger directed tests: $passed passed / $failed failed" . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
