<?php

declare(strict_types=1);

// PDO fixtures and source-contract checks only: no DB, HTTP or AEAT submission.
require __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;
foreach ([\Prisma\Sif\Tests\Unit\RectificationSourceAeatSendGuardFakePdoTest::class,
    \Prisma\Sif\Tests\Unit\RectificationQueuePreflightContractTest::class] as $class) {
    $instance = new $class();
    foreach ((new ReflectionClass($instance))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($instance);
            echo '[PASS] ', $method->getName(), PHP_EOL;
            $passed++;
        } catch (Throwable $error) {
            echo '[FAIL] ', $method->getName(), ': ', $error->getMessage(), PHP_EOL;
            $failed++;
        }
    }
}
echo "UC-005 source/queue guard: {$passed} passed, {$failed} failed", PHP_EOL;
exit($failed > 0 || $passed === 0 ? 1 : 0);
