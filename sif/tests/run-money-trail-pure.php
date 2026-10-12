<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\MoneyTrailCoveragePolicyTest::class,
    \Prisma\Sif\Tests\Unit\MoneyTrailGraphPolicyTest::class,
    \Prisma\Sif\Tests\Unit\EnrollmentFundReconciliationAttributionTest::class,
    \Prisma\Sif\Tests\Unit\EnrollmentFundReconciliationTotalsTest::class,
];
$passed = 0;
$failed = 0;

foreach ($classes as $class) {
    $test = new $class();
    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($test);
            echo '[PASS] ' . $class . '::' . $method->getName() . PHP_EOL;
            ++$passed;
        } catch (Throwable $error) {
            echo '[FAIL] ' . $class . '::' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL;
            ++$failed;
        }
    }
}
echo "Money-trail pure checks: {$passed} pass / {$failed} fail" . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
