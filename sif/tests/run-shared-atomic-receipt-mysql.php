<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Integration\SharedReceiptAtomicSettlementTest;

$passed = 0;
$failed = 0;
foreach ((new ReflectionClass(SharedReceiptAtomicSettlementTest::class))
    ->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke(new SharedReceiptAtomicSettlementTest());
        echo '[PASS] ' . $method->getName() . PHP_EOL;
        ++$passed;
    } catch (Throwable $e) {
        echo '[FAIL] ' . $method->getName() . ': ' . $e->getMessage() . PHP_EOL;
        ++$failed;
    }
}
echo "Shared atomic receipt: {$passed} PASS / {$failed} FAIL" . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
