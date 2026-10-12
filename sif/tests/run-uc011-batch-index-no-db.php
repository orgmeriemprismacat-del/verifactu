<?php

declare(strict_types=1);

// Isolated, no-MySQL UC-011 historical source-index regressions.
// Run: php sif/tests/run-uc011-batch-index-no-db.php
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Unit\HistoricalInvoiceLegacyBatchIndexTest;

$testClass = HistoricalInvoiceLegacyBatchIndexTest::class;
$reflection = new ReflectionClass($testClass);
$test = $reflection->newInstance();
$passed = 0;
$failed = 0;

foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }

    try {
        $method->invoke($test);
        echo "[PASS] {$testClass}::{$method->getName()}\n";
        $passed++;
    } catch (Throwable $error) {
        echo "[FAIL] {$testClass}::{$method->getName()}: {$error->getMessage()}\n";
        $failed++;
    }
}

echo "{$passed} passed, {$failed} failed\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
