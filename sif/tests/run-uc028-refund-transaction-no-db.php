<?php

declare(strict_types=1);

/**
 * UC-028 transaction/savepoint regressions with real services and repositories.
 * PDO/statement and the audit event persistence interface are simulated.
 * No database, migration, bank or network.
 * Usage: php sif/tests/run-uc028-refund-transaction-no-db.php
 */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/ManualRefundTransactionBoundaryTest.php';
require_once __DIR__ . '/Unit/ManualRefundPayloadBuilderTest.php';
require_once __DIR__ . '/Unit/TransactionRunnerFailureTest.php';

$classes = [
    \Prisma\Sif\Tests\Unit\ManualRefundTransactionBoundaryTest::class,
    \Prisma\Sif\Tests\Unit\ManualRefundPayloadBuilderTest::class,
    \Prisma\Sif\Tests\Unit\TransactionRunnerFailureTest::class,
];
$passed = 0;
$failed = 0;
foreach ($classes as $class) {
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) continue;
        try {
            $method->invoke($test);
            echo '[PASS] ', $class, '::', $method->getName(), PHP_EOL;
            ++$passed;
        } catch (Throwable $exception) {
            echo '[FAIL] ', $class, '::', $method->getName(), ': ', $exception->getMessage(), PHP_EOL;
            ++$failed;
        }
    }
}
echo "UC-028 refund transaction boundary: {$passed} passed, {$failed} failed", PHP_EOL;
exit($passed > 0 && $failed === 0 ? 0 : 1);
