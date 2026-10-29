<?php

// No database, network or real merchant credentials required.
require __DIR__ . '/bootstrap.php';
$passed = $failed = 0;
$files = [
    'Unit/CourseBillingConfirmationPolicyTest.php',
    'Unit/GroupBillingConfirmationPolicyTest.php',
    'Unit/PackBillingConfirmationPolicyTest.php',
    'Unit/PackMoneyExactnessTest.php',
    'Unit/GiftBillingConfirmationPolicyTest.php',
    'Unit/GiftSourceBoundaryTest.php',
    'Unit/PayWebRouterTest.php', 'Unit/PrismaPayUrlsTest.php',
    'Unit/PayCheckoutIncludeAuditTest.php',
    'Unit/PayCheckoutRemoteScriptAuditTest.php',
    'Unit/PayPackEditionSummaryTest.php',
    'Unit/TastetConfirmationTokenTest.php',
    'Unit/RedsysSignatureValidatorTest.php',
    'Integration/RedsysCourseCutoverBoundaryTest.php',
    'Integration/RedsysCourseReturnBoundaryTest.php',
    'Integration/PublicWebMutationAuthorizationTest.php',
];
if (in_array('--mysql', $argv, true)) {
    $testLock = \Prisma\Sif\Tests\Support\TestDatabase::connect();
    $lock = $testLock->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute(['sif_tests:' . $testLock->query('SELECT DATABASE()')->fetchColumn()]);
    if ((int) $lock->fetchColumn() !== 1) throw new \RuntimeException('Another suite is using this test database');
    $files = array_merge($files, [
        'Integration/RedsysCallbackTest.php',
        'Integration/RedsysCallbackWorkerTest.php',
        'Integration/RedsysIngressRecoveryTest.php',
        'Integration/RedsysSignedCallbackEvidenceTest.php',
        'Integration/RedsysCourseEndToEndSimulatedTest.php',
        'Integration/RedsysPackInvoiceServiceTest.php',
        'Integration/RedsysGroupInvoiceServiceTest.php',
        'Integration/RedsysGiftInvoiceServiceTest.php',
        'Integration/RedsysPaymentIntentTest.php',
    ]);
}
foreach ($files as $file) {
    require_once __DIR__ . '/' . $file;
    $class = 'Prisma\\Sif\\Tests\\' . str_replace('/', '\\', substr($file, 0, -4));
    $instance = new $class();
    foreach (get_class_methods($instance) as $method) {
        if (!str_starts_with($method, 'test')) continue;
        try {
            $instance->$method();
            ++$passed;
        } catch (\Throwable $e) {
            ++$failed;
            echo "[FAIL] $class::$method: " . $e->getMessage() . "\n";
        }
    }
}
echo "$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
