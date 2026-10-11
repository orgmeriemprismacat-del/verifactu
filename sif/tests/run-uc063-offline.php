<?php

declare(strict_types=1);

/**
 * Targeted UC-063 unit test runner. No MySQL connection or schema changes.
 * This is not a substitute for sif/tests/run-tests.php on sif_test*.
 */
require __DIR__ . '/../src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/RedsysPaymentIntentRecoveryUnitTest.php';

$test = new \Prisma\Sif\Tests\Unit\RedsysPaymentIntentRecoveryUnitTest();
$passed = 0;
$failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo '[PASS] ' . $method->getName() . PHP_EOL;
        $passed++;
    } catch (Throwable $error) {
        echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL;
        $failed++;
    }
}
echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
