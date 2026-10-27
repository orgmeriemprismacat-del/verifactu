<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/EnrollmentCancellationExecutionReplayTest.php';
require_once __DIR__ . '/Unit/EnrollmentCancellationDecisionValidatorTest.php';

$passed = 0;
$failed = 0;
foreach ([
    Prisma\Sif\Tests\Unit\EnrollmentCancellationExecutionReplayTest::class,
    Prisma\Sif\Tests\Unit\EnrollmentCancellationDecisionValidatorTest::class,
] as $class) {
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) { continue; }
        try {
            $method->invoke($test);
            echo '[PASS] ', $class, '::', $method->getName(), PHP_EOL;
            ++$passed;
        } catch (Throwable $error) {
            echo '[FAIL] ', $class, '::', $method->getName(), ': ', $error->getMessage(), PHP_EOL;
            ++$failed;
        }
    }
}
echo "UC006 cancellation replay/transaction: {$passed} PASS / {$failed} FAIL\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
