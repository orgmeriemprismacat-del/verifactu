<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$test = new \Prisma\Sif\Tests\Unit\SharedReceiptCommercialParticipantPolicyTest();
$passed = $failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        ++$passed;
        echo '[PASS] ' . $method->getName() . PHP_EOL;
    } catch (\Throwable $error) {
        ++$failed;
        echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL;
    }
}
echo "Shared commercial participant scope: $passed PASS / $failed FAIL" . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
