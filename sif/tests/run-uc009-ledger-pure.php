<?php

declare(strict_types=1);

/**
 * PHP-only UC-009 ledger/transport checks: no MySQL, no network, no AEAT.
 *
 * Run: php sif/tests/run-uc009-ledger-pure.php
 * Does not replace php sif/tests/run-uc009-tests.php (MySQL integration).
 */
require __DIR__ . '/bootstrap.php';

$test = new \Prisma\Sif\Tests\Unit\AeatSubmissionLedgerContextTest();
$reflection = new \ReflectionClass($test);
$passed = 0;
$failed = 0;

foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo '[PASS] ' . $method->getName() . PHP_EOL;
        $passed++;
    } catch (\Throwable $exception) {
        fwrite(STDERR, '[FAIL] ' . $method->getName() . ': ' . $exception->getMessage() . PHP_EOL);
        $failed++;
    }
}

echo "UC-009 pure ledger checks: {$passed} passed, {$failed} failed" . PHP_EOL;
exit($failed > 0 || $passed === 0 ? 1 : 0);
