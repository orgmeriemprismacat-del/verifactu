<?php

declare(strict_types=1);
// Offline SQL boundary + money parser: no MySQL and no financial writes.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/StrictMoneyCentsTest.php';
require __DIR__ . '/Unit/ConfirmedPaymentBalanceContractTest.php';

$suites = [
    new \Prisma\Sif\Tests\Unit\StrictMoneyCentsTest(),
    new \Prisma\Sif\Tests\Unit\ConfirmedPaymentBalanceContractTest(),
];
$passed = $failed = 0;
foreach ($suites as $suite) {
    foreach ((new ReflectionClass($suite))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) continue;
        try { $method->invoke($suite); ++$passed; }
        catch (Throwable $error) { ++$failed; echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL; }
    }
}
echo "Confirmed payment balance: $passed passed, $failed failed" . PHP_EOL;
exit($passed === 9 && $failed === 0 ? 0 : 1);
