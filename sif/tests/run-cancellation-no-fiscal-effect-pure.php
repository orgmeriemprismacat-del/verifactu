<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\CancellationNoFiscalEffectEvidenceGuardTest::class,
    \Prisma\Sif\Tests\Unit\CancellationRectificationEvidenceGuardTest::class,
    \Prisma\Sif\Tests\Unit\EnrollmentCancellationDecisionValidatorTest::class,
];
$passed = 0;
$failed = 0;

foreach ($classes as $class) {
    $test = new $class();
    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($test);
            echo '[PASS] ' . $class . '::' . $method->getName() . PHP_EOL;
            ++$passed;
        } catch (Throwable $error) {
            echo '[FAIL] ' . $class . '::' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL;
            ++$failed;
        }
    }
}

echo "UC-027 fiscal evidence guards: {$passed} pass, {$failed} fail" . PHP_EOL;
exit($failed > 0 || $passed === 0 ? 1 : 0);
