<?php

declare(strict_types=1);

// Uses TestDatabase guards and fresh(): dedicated, disposable localhost sif_test* only.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Support\TestDatabase;

try {
    $db = TestDatabase::connect();
    $lockName = 'sif_tests:' . $db->query('SELECT DATABASE()')->fetchColumn();
    $statement = $db->prepare('SELECT GET_LOCK(?, 0)');
    $statement->execute([$lockName]);
    if ((int) $statement->fetchColumn() !== 1) {
        throw new RuntimeException('Another test suite is using this database');
    }
    TestDatabase::applyCoreSchema($db);
    require_once __DIR__ . '/Integration/IssueInvoiceTest.php';
    $passed = $failed = 0;
    foreach (['IssueInvoiceTest', 'PaymentActionReconciliationTest', 'ClaimPaymentAuditFlowTest', 'RedsysCallbackTest', 'ManualPaymentServiceTest', 'StudentEconomicReadServiceTest', 'PaymentAuditHttpTest', 'PaymentWorkerAuditTest', 'PaymentSecondaryAuditTest',
        'RedsysCoursePreproductionScriptTest', 'RedsysPackPreproductionScriptTest',
        'RedsysGiftPreproductionScriptTest', 'RedsysGroupPreproductionScriptTest',
        'RedsysUsocPreproductionScriptTest', 'UsocEntityPaymentPreproductionScriptTest',
        'ManualInstallmentPaymentEvidenceScriptTest', 'UsocEntityPaymentServiceTest', 'PaymentAdjustmentCliAuditTest',
        'CreditBalancePreproductionScriptTest', 'CreditCompensationPreproductionScriptTest',
        'EnrollmentFundTransferPreproductionScriptTest', 'EnrollmentFundTransferReversalPreproductionScriptTest',
        'ManualRefundPreproductionScriptTest', 'Uc002CompositionGuardRegressionTest',
        'UsocPaymentAuditHttpTest', 'UsocInternalApiContractTest', 'UsocCaseReconcilerTest',
        'PaymentRegistrationHttpAuditTest', 'Uc002PaymentApiBoundaryTest', 'BankReceiptPaymentContractTest',
        'CompositePaymentAuditTest', 'CourseChangeCommandServiceTest', 'EnrollmentCancellationPreviewServiceTest',
        'UsocCancellationAuditTest', 'UsocCancellationExecutionServiceTest', 'PaymentClosureAuditTest', 'InternalInstallmentPaymentGatewayTest', 'UsocCourseChangeAuditTest', 'UsocCourseChangeExecutionServiceTest'] as $name) {
        require_once __DIR__ . '/Integration/' . $name . '.php';
        $class = 'Prisma\\Sif\\Tests\\Integration\\' . $name;
        $test = new $class();
        foreach (get_class_methods($test) as $method) {
            if (!str_starts_with($method, 'test')) { continue; }
            try {
                $test->$method();
                echo "[PASS] {$name}::{$method}\n";
                $passed++;
            } catch (Throwable $exception) {
                echo "[FAIL] {$name}::{$method}: {$exception->getMessage()}\n";
                $failed++;
            }
        }
    }
    echo "\n{$passed} passed, {$failed} failed\n";
    exit($failed > 0 || $passed === 0 ? 1 : 0);
} catch (Throwable $exception) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
