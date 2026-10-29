<?php

declare(strict_types=1);

// Focused subset of run-shared-receipt-distribution-pure.php.
// No database, network, runtime flags or production bootstrap are required.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Unit\SharedAtomicIntentConfirmationGateTest;
use Prisma\Sif\Tests\Unit\SharedReceiptCheckoutPayerResolverTest;

$passed = 0;
$failed = 0;
foreach ([new SharedAtomicIntentConfirmationGateTest(), new SharedReceiptCheckoutPayerResolverTest()] as $test) {
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        $name = (new ReflectionClass($test))->getShortName() . '::' . $method->getName();
        try {
            $method->invoke($test);
            echo '[PASS] ' . $name . PHP_EOL;
            ++$passed;
        } catch (Throwable $e) {
            echo '[FAIL] ' . $name . ': ' . $e->getMessage() . PHP_EOL;
            ++$failed;
        }
    }
}
echo "Shared payer precharge (pure only): {$passed} PASS / {$failed} FAIL" . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
