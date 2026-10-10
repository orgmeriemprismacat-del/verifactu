<?php

declare(strict_types=1);

/**
 * UC-005 first-stage, database-independent fiscal guards.
 *
 * Usage: php sif/tests/run-uc005-fiscal-guards-unit.php
 *
 * This runner does not connect to MySQL, send to AEAT, or change runtime
 * configuration. It MUST NOT be treated as proof of the UC-005 E2E flow.
 */
require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\FiscalRectificationTypeCompatibilityTest::class,
    \Prisma\Sif\Tests\Unit\RectificationFiscalEffectCalculatorTest::class,
    \Prisma\Sif\Tests\Unit\FiscalCorrectionSourceGuardTest::class,
    \Prisma\Sif\Tests\Unit\FiscalCorrectionSourceFingerprintTest::class,
];

$passed = 0;
$failed = 0;

foreach ($classes as $class) {
    $instance = new $class();

    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }

        $name = $class . '::' . $method->getName();

        try {
            $method->invoke($instance);
            echo "[PASS] {$name}\n";
            $passed++;
        } catch (Throwable $exception) {
            echo "[FAIL] {$name}: {$exception->getMessage()}\n";
            $failed++;
        }
    }
}

echo "\nUC-005 fiscal guards: {$passed} passed, {$failed} failed\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
