<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Unit/Uc010MigrationSafetyGuardTest.php';
require __DIR__ . '/Unit/Uc010MigrationReadinessInspectorTest.php';

use Prisma\Sif\Tests\Unit\Uc010MigrationSafetyGuardTest;
use Prisma\Sif\Tests\Unit\Uc010MigrationReadinessInspectorTest;

// Intentionally no DB connection or TestDatabase::fresh(): this runner
// verifies read-only guard decisions with scripted PDO doubles.
$instances = [new Uc010MigrationSafetyGuardTest(), new Uc010MigrationReadinessInspectorTest()];
$passed = 0;
$failed = 0;

foreach ($instances as $instance) {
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

echo "UC-010 isolated migration checks: {$passed} passed, {$failed} failed", PHP_EOL;
exit($failed > 0 || $passed === 0 ? 1 : 0);
