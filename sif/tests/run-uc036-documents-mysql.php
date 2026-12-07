<?php

declare(strict_types=1);

// Existing integration tests, restricted to a dedicated local synthetic schema.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Support\TestDatabase;

$lockDb = TestDatabase::connect();
$database = (string) $lockDb->query('SELECT DATABASE()')->fetchColumn();
if (preg_match('/^sif_test_uc036(?:_[a-z0-9_]+)?$/D', $database) !== 1) {
    throw new RuntimeException('Requires exclusive local sif_test_uc036* fixture database');
}
$lock = $lockDb->prepare('SELECT GET_LOCK(?, 0)');
$lock->execute(['sif_tests:' . $database]);
if ((int) $lock->fetchColumn() !== 1) {
    throw new RuntimeException('Test database is in use');
}
$classes = [
    'InvoiceDocumentAccessServiceTest',
    'FiscalDocumentJobProcessorTest',
    'PrivateDocumentWriterTest',
    'FiscalInvoiceDocumentModelBuilderTest',
    'InvoiceBeforePaymentDocumentQueueServiceTest',
    'HistoricalInvoiceDocumentCustodyServiceTest',
    'HistoricalInvoicePrivateDocumentAccessTest',
];
$passed = 0;
$failed = 0;
foreach ($classes as $short) {
    $class = 'Prisma\\Sif\\Tests\\Integration\\' . $short;
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->name, 'test')) continue;
        try {
            $method->invoke($test);
            echo "[PASS] {$short}::{$method->name}\n";
            ++$passed;
        } catch (Throwable $exception) {
            echo "[FAIL] {$short}::{$method->name}: " . $exception->getMessage() . PHP_EOL;
            ++$failed;
        }
    }
}
echo "$passed passed, $failed failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
