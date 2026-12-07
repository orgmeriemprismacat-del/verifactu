<?php

declare(strict_types=1);

// Offline subset only. Does not load runtime configuration, connect to a
// database or call AEAT. The flow-control tests inject PDO/transport doubles.
require __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;
foreach ([
    Prisma\Sif\Tests\Unit\AeatReleaseGateTest::class,
    Prisma\Sif\Tests\Unit\FlowControlledTransportFailClosedTest::class,
    Prisma\Sif\Tests\Unit\AeatRuntimeTemplatesTest::class,
    Prisma\Sif\Tests\Integration\AeatIntranetUiContractTest::class,
    Prisma\Sif\Tests\Integration\AeatWorkerGateContractTest::class,
    Prisma\Sif\Tests\Integration\AeatOperationsPreflightContractTest::class,
] as $class) {
    $test = new $class();
    foreach (get_class_methods($test) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }
        try {
            $test->$method();
            echo "[PASS] {$class}::{$method}\n";
            ++$passed;
        } catch (Throwable $error) {
            echo "[FAIL] {$class}::{$method}: {$error->getMessage()}\n";
            ++$failed;
        }
    }
}

echo "UC-009 offline release/flow controls: {$passed} PASS / {$failed} FAIL\n";
if (PHP_OS_FAMILY === 'Windows') {
    echo "POSIX permission-revocation scenario not executed on Windows.\n";
}
exit($failed === 0 && $passed > 0 ? 0 : 1);
