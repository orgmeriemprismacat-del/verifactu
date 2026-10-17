<?php

declare(strict_types=1);

// Standalone, read-only policy gate. No MySQL, HMAC, HTTP or mbstring needed.
// This is NOT a replacement for run-uc023-unit-no-db.php or integration E2E.
require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\InstallmentInvoiceEligibilityPolicyTest::class,
    \Prisma\Sif\Tests\Unit\ManualInstallmentReceiptIdentityPolicyTest::class,
    \Prisma\Sif\Tests\Unit\ManualUncoveredInstallmentPreflightTest::class,
];

$passed = 0;
$failed = 0;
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
printf("UC-023 isolated policies: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 && $passed >= 6 ? 0 : 1);
