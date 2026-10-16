<?php

declare(strict_types=1);

/**
 * Targeted UC-063 tests, including its immediate callback identity boundary.
 * No MySQL connection or schema changes. PDO doubles do not prove InnoDB
 * concurrency; this is not a substitute for run-uc063-mysql-races.php or E2E.
 */
require __DIR__ . '/../src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/RedsysPaymentIntentRecoveryUnitTest.php';
require __DIR__ . '/Unit/RedsysCallbackIntentIdentityUnitTest.php';

$tests = [
    new \Prisma\Sif\Tests\Unit\RedsysPaymentIntentRecoveryUnitTest(),
    new \Prisma\Sif\Tests\Unit\RedsysCallbackIntentIdentityUnitTest(),
];
$passed = 0;
$failed = 0;
foreach ($tests as $test) {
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
}
echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
