<?php

declare(strict_types=1);

// UC-013 pure unit gate, independent of the MySQL-only sif/tests/run-tests.php.
// This does NOT execute UsocCaseReconcilerTest or certify DB persistence.
require __DIR__ . '/bootstrap.php';

$test = new \Prisma\Sif\Tests\Unit\DecimalAmountTest();
$passed = 0;
$failed = 0;

foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }

    try {
        $method->invoke($test);
        echo '[PASS] ' . $method->getName() . PHP_EOL;
        ++$passed;
    } catch (Throwable $exception) {
        echo '[FAIL] ' . $method->getName() . ': ' . $exception->getMessage() . PHP_EOL;
        ++$failed;
    }
}

echo "UC-013 DecimalAmount no-DB: {$passed} passed, {$failed} failed" . PHP_EOL;
exit($passed > 0 && $failed === 0 ? 0 : 1);
