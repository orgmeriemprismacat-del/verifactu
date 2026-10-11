<?php

declare(strict_types=1);

// Independent UC-015 acceptance decision checks: no DB connection and no mutation.
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/RedsysPackWorkerAcceptanceGateTest.php';

$test = new \Prisma\Sif\Tests\Unit\RedsysPackWorkerAcceptanceGateTest();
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
echo "UC-015 worker gate: $passed passed, $failed failed" . PHP_EOL;
exit($failed !== 0 || $passed === 0 ? 1 : 0);
