<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Support\TestDatabase;

// SAFETY: this runner resets SIF business tables. TestDatabase enforces
// SIF_ENV=test and an explicit local sif_test* database before any DDL/DML.
try {
    foreach (['pdo_mysql', 'openssl', 'mbstring'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException("Missing PHP extension: {$extension}");
        }
    }
    $testLock = TestDatabase::connect();
    $lockName = 'sif_tests:' . $testLock->query('SELECT DATABASE()')->fetchColumn();
    $lock = $testLock->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Another test suite is using this database.');
    }

    TestDatabase::fresh();
} catch (Throwable $exception) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}

$relativeFiles = [
    'Unit/HistoricalInvoicePayloadBuilderTest.php',
    'Integration/HistoricalInvoiceLegacyIdentityTest.php',
    'Integration/HistoricalInvoiceMigrationServiceTest.php',
    'Integration/HistoricalInvoiceMigrationGovernanceTest.php',
    'Integration/HistoricalInvoiceInventoryServiceTest.php',
    'Integration/HistoricalInvoiceDocumentCustodyServiceTest.php',
    'Integration/HistoricalInvoiceLegacyCutoverGuardTest.php',
    'Integration/HistoricalInvoicePrivateDocumentAccessTest.php',
    'Integration/HistoricalInvoiceMigrationPreviewScriptTest.php',
    'Integration/HistoricalInvoiceMigrationPreproductionScriptTest.php',
    'Integration/HistoricalInvoicePreflightScriptTest.php',
];
$before = get_declared_classes();
foreach ($relativeFiles as $relativeFile) {
    $path = __DIR__ . '/' . $relativeFile;
    if (!is_file($path)) {
        fwrite(STDERR, "[MISSING TEST FILE] {$relativeFile}" . PHP_EOL);
        exit(1);
    }
    require_once $path;
}

$classes = array_values(array_filter(
    array_diff(get_declared_classes(), $before),
    static fn (string $class): bool => str_starts_with($class, 'Prisma\\Sif\\Tests\\')
        && str_ends_with($class, 'Test')
));

$passed = 0;
$failed = 0;
foreach ($classes as $class) {
    $reflection = new ReflectionClass($class);
    if ($reflection->isAbstract()) {
        continue;
    }
    $instance = $reflection->newInstance();
    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        $name = $class . '::' . $method->getName();
        try {
            $method->invoke($instance);
            echo "[PASS] {$name}\n";
            $passed++;
        } catch (Throwable $exception) {
            echo "[FAIL] {$name}: {$exception->getMessage()}\n";
            $failed++;
        }
    }
}
echo "\nUC-011 selective suite: {$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
