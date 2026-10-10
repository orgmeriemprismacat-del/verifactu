<?php

declare(strict_types=1);

// No MySQL, migrations or live Redsys credentials are needed for this guard check.
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Unit/RedsysCallbackGuardUnitTest.php';

$instance = new \Prisma\Sif\Tests\Unit\RedsysCallbackGuardUnitTest();
$passed = 0;
$failed = 0;
$reflection = new \ReflectionClass($instance);

foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }

    try {
        $method->invoke($instance);
        echo '[PASS] ' . $method->getName() . PHP_EOL;
        ++$passed;
    } catch (\Throwable $exception) {
        echo '[FAIL] ' . $method->getName() . ': ' . $exception->getMessage() . PHP_EOL;
        ++$failed;
    }
}

echo sprintf('UC-003 guard unit: %d passed, %d failed', $passed, $failed) . PHP_EOL;
exit($failed > 0 || $passed !== 11 ? 1 : 0);
