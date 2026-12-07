<?php

declare(strict_types=1);

// Uses native mbstring, the repository's assertions and a recording PDO.
// No credential/config load, connection, DDL or SQL execution.
require __DIR__ . '/bootstrap.php';
if (!extension_loaded('mbstring')) {
    fwrite(STDERR, "[INFRASTRUCTURE] UC-023 unit suite requires native mbstring\n");
    exit(2);
}

$classes = [
    \Prisma\Sif\Tests\Unit\ManualInstallmentPaymentPayloadBuilderTest::class,
    \Prisma\Sif\Tests\Unit\InstallmentAllocationOwnershipCaseTest::class,
    \Prisma\Sif\Tests\Unit\InstallmentInvoiceEligibilityPolicyTest::class,
    \Prisma\Sif\Tests\Unit\ManualInstallmentReceiptIdentityPolicyTest::class,
    \Prisma\Sif\Tests\Unit\ManualUncoveredInstallmentPreflightTest::class,
    \Prisma\Sif\Tests\Unit\InstallmentPaymentAuditTrailTest::class,
    \Prisma\Sif\Tests\Unit\InternalInstallmentPaymentGatewayBoundaryTest::class,
    \Prisma\Sif\Tests\Unit\InstallmentReceiptSemanticsTest::class,
    \Prisma\Sif\Tests\Unit\WorkspaceInstallmentPayloadTest::class,
];
$passed = $failed = 0;
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new \ErrorException($message, 0, $severity, $file, $line);
});
foreach ($classes as $class) {
    $test = new $class();
    foreach (get_class_methods($test) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }
        try {
            $test->$method();
            ++$passed;
            echo "[PASS] {$class}::{$method}\n";
        } catch (\Throwable $error) {
            ++$failed;
            fwrite(STDERR, "[FAIL] {$class}::{$method}: {$error->getMessage()}\n");
        }
    }
}
restore_error_handler();
printf("UC-023 unit no-DB: %d PASS, %d FAIL\n", $passed, $failed);
exit($failed === 0 && $passed > 0 ? 0 : 1);
