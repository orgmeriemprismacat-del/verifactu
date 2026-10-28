<?php
declare(strict_types=1);

// Synthetic SQLite memory + XML/XSD only. No runtime config, network or DDL on an environment.
foreach (['pdo_sqlite', 'dom', 'mbstring'] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "[NO EXECUTAT] Missing extension: {$extension}\n");
        exit(2);
    }
}
require __DIR__ . '/bootstrap.php';

$passed = $failed = 0;
foreach ([
    Prisma\Sif\Tests\Unit\FiscalSubsanationWorkflowTest::class,
    Prisma\Sif\Tests\Unit\SubsanationContractTest::class,
    Prisma\Sif\Tests\Unit\AeatCorrectionPolicyTest::class,
] as $class) {
    $instance = new $class();
    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->name, 'test')) continue;
        try {
            $method->invoke($instance);
            echo "[PASS] {$class}::{$method->name}\n";
            $passed++;
        } catch (Throwable $error) {
            echo "[FAIL] {$class}::{$method->name}: {$error->getMessage()}\n";
            $failed++;
        }
    }
}
echo "{$passed} PASS, {$failed} FAIL; MySQL locks/concurrency, real AEAT, HTTP and hosting NO EXECUTAT\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
