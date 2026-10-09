<?php

declare(strict_types=1);

/**
 * Isolated UC-074 human fiscal classification scope tests; no database.
 * Usage: php sif/tests/run-uc074-scope-unit.php
 */
require __DIR__ . '/bootstrap.php';

$test = new \Prisma\Sif\Tests\Unit\InternalFiscalCorrectionScopeResolverTest();
$reflection = new ReflectionClass($test);
$passed = 0;
$failed = 0;

foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }

    try {
        $method->invoke($test);
        echo "[PASS] {$method->getName()}\n";
        ++$passed;
    } catch (Throwable $error) {
        echo "[FAIL] {$method->getName()}: {$error->getMessage()}\n";
        ++$failed;
    }
}

echo "\nUC-074 fiscal scope: {$passed} passed, {$failed} failed\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
