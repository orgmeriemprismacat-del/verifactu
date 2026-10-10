<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Unit/Uc010MigrationSafetyGuardTest.php';

use Prisma\Sif\Tests\Unit\Uc010MigrationSafetyGuardTest;

// Intentionally no DB connection or TestDatabase::fresh(): this runner
// verifies read-only guard decisions with scripted PDO doubles.
$instance = new Uc010MigrationSafetyGuardTest();
$passed = 0;
$failed = 0;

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

echo "UC-010 isolated migration guard: {$passed} passed, {$failed} failed", PHP_EOL;
exit($failed > 0 || $passed === 0 ? 1 : 0);
