<?php

declare(strict_types=1);

/**
 * Execute the UC-002 receipt identity tests without touching MySQL.
 * The integration suite remains required to certify repository/transaction behavior.
 */
require __DIR__ . '/bootstrap.php';

$testClass = \Prisma\Sif\Tests\Unit\PaymentReceiptIdentityTest::class;
require_once __DIR__ . '/Unit/PaymentReceiptIdentityTest.php';

$reflection = new \ReflectionClass($testClass);
$instance = $reflection->newInstance();
$passed = 0;
$failed = 0;

foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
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

echo "UC-002 receipt identity: {$passed} passed, {$failed} failed" . PHP_EOL;
exit($failed !== 0 || $passed === 0 ? 1 : 0);
