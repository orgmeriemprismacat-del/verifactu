<?php

declare(strict_types=1);

/**
 * No MySQL, no AEAT, no payment and no production side effects.
 * PHP CLI: php sif/tests/run-uc013-permissions-no-db.php
 */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/UsocCancellationExecutionScopeGuardTest.php';

$test = new \Prisma\Sif\Tests\Unit\UsocCancellationExecutionScopeGuardTest();
$passed = 0;
$failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo '[PASS] ', $method->getName(), PHP_EOL;
        ++$passed;
    } catch (Throwable $exception) {
        echo '[FAIL] ', $method->getName(), ': ', $exception->getMessage(), PHP_EOL;
        ++$failed;
    }
}
echo "UC-013 cancellation/refund authorization: {$passed} passed, {$failed} failed", PHP_EOL;
exit($passed > 0 && $failed === 0 ? 0 : 1);
