<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\SharedReceiptCommercialParticipantPolicyTest::class,
    \Prisma\Sif\Tests\Unit\SharedReceiptSifRoutePreflightTest::class,
];
$passed = $failed = 0;
foreach ($classes as $class) {
    $test = new $class();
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
}
echo "Shared commercial participant scope: $passed PASS / $failed FAIL" . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
