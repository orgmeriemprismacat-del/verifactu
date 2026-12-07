<?php

declare(strict_types=1);

/** Fixed allowlist: pure tests and source contracts. Never loads run-tests.php. */
require __DIR__ . '/bootstrap.php';

if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc075-cancellation-no-db.php\n");
    exit(2);
}
foreach (['dom', 'mbstring'] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "Missing extension: {$extension}\n");
        exit(2);
    }
}

$classes = [
    Prisma\Sif\Tests\Unit\FiscalRecordCancellationTest::class,
    Prisma\Sif\Tests\Unit\AeatProtocolTest::class,
    Prisma\Sif\Tests\Unit\AeatCorrectionPolicyTest::class,
    Prisma\Sif\Tests\Unit\FiscalRecordArgumentsTest::class,
    Prisma\Sif\Tests\Integration\FiscalRecordScriptsTest::class,
];
$passed = $failed = 0;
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
echo "{$passed} PASS / {$failed} FAIL; no DB/HTTP, no environment certification\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
