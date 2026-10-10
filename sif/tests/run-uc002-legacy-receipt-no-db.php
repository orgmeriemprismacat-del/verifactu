<?php

declare(strict_types=1);

/**
 * Run focused real PaymentRepository query-path tests without pdo_mysql.
 *
 * php sif/tests/run-uc002-legacy-receipt-no-db.php
 */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/Uc002LegacyReceiptClaimNoDbTest.php';

$class = \Prisma\Sif\Tests\Unit\Uc002LegacyReceiptClaimNoDbTest::class;
$instance = new $class();
$passed = 0;
$failed = 0;
foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($instance);
        echo '[PASS] ' . $method->getName() . PHP_EOL;
        ++$passed;
    } catch (\Throwable $exception) {
        echo '[FAIL] ' . $method->getName() . ': ' . $exception->getMessage() . PHP_EOL;
        ++$failed;
    }
}
echo "UC-002 legacy receipt no-DB tests: {$passed} passed, {$failed} failed" . PHP_EOL;
exit($failed > 0 || $passed === 0 ? 1 : 0);
