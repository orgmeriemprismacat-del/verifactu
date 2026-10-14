<?php

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Support\TestDatabase;

try {
    foreach (['pdo_mysql', 'openssl', 'mbstring'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException("Missing PHP extension: {$extension}");
        }
    }
    $testLock = TestDatabase::connect();
    $lock = $testLock->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute(['sif_tests:' . $testLock->query('SELECT DATABASE()')->fetchColumn()]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Another test suite is using this database.');
    }
} catch (Throwable $exception) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}

$classes = [
    Prisma\Sif\Tests\Integration\RedsysCallbackTest::class,
    Prisma\Sif\Tests\Integration\RedsysSignedCallbackEvidenceTest::class,
    Prisma\Sif\Tests\Integration\RedsysIngressRecoveryTest::class,
    Prisma\Sif\Tests\Integration\RedsysPaymentIntentTest::class,
    Prisma\Sif\Tests\Integration\RedsysCallbackWorkerTest::class,
];
$passed = $failed = 0;
foreach ($classes as $class) {
    $instance = new $class();
    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($instance);
            echo '[PASS] ' . $class . '::' . $method->getName() . PHP_EOL;
            $passed++;
        } catch (Throwable $exception) {
            echo '[FAIL] ' . $class . '::' . $method->getName() . ': ' . $exception->getMessage() . PHP_EOL;
            $failed++;
        }
    }
}
echo "Redsys callback review regression: {$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
