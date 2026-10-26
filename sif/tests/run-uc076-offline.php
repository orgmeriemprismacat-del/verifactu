<?php

declare(strict_types=1);

// Explicit allowlist: no TestDatabase, runtime config, worker, HTTP or migration runner.
require __DIR__ . '/bootstrap.php';

$groups = [
    'runtime-no-db' => [
        Prisma\Sif\Tests\Unit\FiscalRecordArgumentsTest::class,
        Prisma\Sif\Tests\Unit\FiscalRecordPayloadBuilderTest::class,
        Prisma\Sif\Tests\Unit\SubsanationContractTest::class,
        Prisma\Sif\Tests\Unit\TransactionRunnerTest::class,
        Prisma\Sif\Tests\Unit\TransactionRunnerFailureTest::class,
        Prisma\Sif\Tests\Unit\AeatCorrectionPolicyTest::class,
        Prisma\Sif\Tests\Unit\AeatProtocolTest::class,
    ],
    'static-source-contract' => [Prisma\Sif\Tests\Integration\FiscalRecordScriptsTest::class],
];
$passed = $failed = 0;
foreach ($groups as $group => $classes) {
    foreach ($classes as $class) {
        $instance = new $class();
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->name, 'test')) {
                continue;
            }
            try {
                $method->invoke($instance);
                echo "[PASS][$group] $class::$method->name\n";
                $passed++;
            } catch (Throwable $error) {
                echo "[FAIL][$group] $class::$method->name: {$error->getMessage()}\n";
                $failed++;
            }
        }
    }
}
echo "$passed PASS, $failed FAIL; MySQL/HTTP/AEAT/hosting NO EXECUTAT\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
