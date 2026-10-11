<?php

declare(strict_types=1);

/**
 * Execute focused UC-002 receipt identity and duplicate-key tests without MySQL.
 * Database/concurrency tests remain essential before merging the payment service.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require __DIR__ . '/bootstrap.php';

$tests = [
    \Prisma\Sif\Tests\Unit\PaymentActionGatewayTransactionTest::class
        => __DIR__ . '/Unit/PaymentActionGatewayTransactionTest.php',
    \Prisma\Sif\Tests\Unit\PaymentRegistrationReceiptGuardTest::class
        => __DIR__ . '/Unit/PaymentRegistrationReceiptGuardTest.php',
    \Prisma\Sif\Tests\Unit\PaymentAuditFieldLimitsTest::class
        => __DIR__ . '/Unit/PaymentAuditFieldLimitsTest.php',
    \Prisma\Sif\Tests\Unit\PaymentReceiptIdentityTest::class
        => __DIR__ . '/Unit/PaymentReceiptIdentityTest.php',
    \Prisma\Sif\Tests\Unit\PaymentDuplicateKeyClassificationTest::class
        => __DIR__ . '/Unit/PaymentDuplicateKeyClassificationTest.php',
    \Prisma\Sif\Tests\Unit\PaymentExternalReceiptLookupTest::class
        => __DIR__ . '/Unit/PaymentExternalReceiptLookupTest.php',
    \Prisma\Sif\Tests\Unit\PaymentExternalReceiptClaimTransactionTest::class
        => __DIR__ . '/Unit/PaymentExternalReceiptClaimTransactionTest.php',
];

$passed = 0;
$failed = 0;
foreach ($tests as $testClass => $file) {
    require_once $file;
    $reflection = new \ReflectionClass($testClass);
    $instance = $reflection->newInstance();

    foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        $name = $testClass . '::' . $method->getName();
        try {
            $method->invoke($instance);
            echo '[PASS] ' . $name . PHP_EOL;
            ++$passed;
        } catch (\Throwable $exception) {
            echo '[FAIL] ' . $name . ': ' . $exception->getMessage() . PHP_EOL;
            ++$failed;
        }
    }
}

echo "UC-002 receipt units: {$passed} passed, {$failed} failed" . PHP_EOL;
exit($failed !== 0 || $passed === 0 ? 1 : 0);
