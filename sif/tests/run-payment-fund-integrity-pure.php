<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$test = new \Prisma\Sif\Tests\Unit\PaymentFundAttributionIntegrityGuardTest();
$passed = 0;
$failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo '[PASS] ' . $method->getName() . PHP_EOL;
        $passed++;
    } catch (Throwable $error) {
        echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL;
        $failed++;
    }
}
echo "Shared payment attribution checks: {$passed} pass / {$failed} fail" . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
