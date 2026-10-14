<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;
foreach ([
    \Prisma\Sif\Tests\Unit\UsocEntityInvoiceInputBoundaryTest::class,
    \Prisma\Sif\Tests\Unit\UsocFinancingCaseExactReplayTest::class,
    \Prisma\Sif\Tests\Unit\DecimalAmountTest::class,
] as $class) {
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($test);
            echo '[PASS] ' . $class . '::' . $method->getName() . PHP_EOL;
            $passed++;
        } catch (Throwable $exception) {
            fwrite(STDERR, '[FAIL] ' . $class . '::' . $method->getName()
                . ': ' . $exception->getMessage() . PHP_EOL);
            $failed++;
        }
    }
}

echo "{$passed} passed, {$failed} failed" . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
