<?php

declare(strict_types=1);

// Targeted UC-025 pure regression runner. No SQL or network connections.
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/TpvReconciliationContractTest.php';

if (!extension_loaded('mbstring')) {
    fwrite(STDERR, "[NO EXECUTAT] UC-025: missing mbstring PHP extension\n");
    exit(2);
}

$test = new \Prisma\Sif\Tests\Unit\TpvReconciliationContractTest();
$reflection = new ReflectionClass($test);
$passed = 0;
$failed = 0;

foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo '[PASS] ', $method->getName(), PHP_EOL;
        ++$passed;
    } catch (Throwable $exception) {
        echo '[FAIL] ', $method->getName(), ': ', $exception->getMessage(), PHP_EOL;
        ++$failed;
    }
}
echo "UC-025: {$passed} PASS, {$failed} FAIL", PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
