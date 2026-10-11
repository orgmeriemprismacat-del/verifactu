<?php

require __DIR__ . '/bootstrap.php';

$names = ['IssueInvoiceTest', 'InvoiceDocumentConnectorTest', 'InvoiceBeforePaymentServiceTest',
    'InvoiceBeforePaymentDocumentQueueServiceTest', 'InvoiceQueryServiceTest',
    'FiscalDocumentJobProcessorTest', 'RectificationCommandServiceTest',
    'CommercialCourseInstallmentInvoiceCoverageTest', 'RedsysCourseInvoiceServiceTest',
    'RedsysPackInvoiceServiceTest', 'RedsysGroupInvoiceServiceTest',
    'RedsysGiftInvoiceServiceTest', 'RedsysUsocInvoiceServiceTest'];
$db = \Prisma\Sif\Tests\Support\TestDatabase::connect();
$lock = $db->prepare('SELECT GET_LOCK(?, 0)');
$lock->execute(['sif_tests:' . $db->query('SELECT DATABASE()')->fetchColumn()]);
if ((int) $lock->fetchColumn() !== 1) {
    throw new RuntimeException('Another suite is using this test database');
}
$passed = $failed = 0;
foreach ($names as $name) {
    require_once __DIR__ . '/Integration/' . $name . '.php';
}
foreach ($names as $name) {
    $class = 'Prisma\\Sif\\Tests\\Integration\\' . $name;
    $test = new $class();
    foreach (get_class_methods($test) as $method) {
        if (!str_starts_with($method, 'test')) { continue; }
        try {
            $test->$method();
            $passed++;
            echo "PASS $name::$method\n";
        } catch (Throwable $error) {
            $failed++;
            echo "FAIL $name::$method: {$error->getMessage()}\n";
        }
    }
}
echo "$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
