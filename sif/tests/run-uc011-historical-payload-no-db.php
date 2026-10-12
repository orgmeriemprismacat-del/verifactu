<?php

declare(strict_types=1);

// Regressions UC-011 without MySQL, external services or GitHub Actions.
// Run: php sif/tests/run-uc011-historical-payload-no-db.php
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Unit\HistoricalInvoicePayloadBuilderTest;
use Prisma\Sif\Tests\Unit\HistoricalInvoiceLegacyPayloadAdapterTest;
use Prisma\Sif\Tests\Unit\HistoricalInvoiceLegacyBatchIndexTest;

$passed = 0;
$failed = 0;

foreach ([
    HistoricalInvoicePayloadBuilderTest::class,
    HistoricalInvoiceLegacyPayloadAdapterTest::class,
    HistoricalInvoiceLegacyBatchIndexTest::class,
] as $testClass) {
    $reflection = new ReflectionClass($testClass);
    $test = $reflection->newInstance();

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
}

echo "{$passed} passed, {$failed} failed\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
