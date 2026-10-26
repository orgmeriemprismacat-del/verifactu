<?php

declare(strict_types=1);

// Full production reconciliation service and mocked PDO from the unit fixture.
// Covers payment origin and identity; no SQLite, MySQL or HTTP required.
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/TpvReconciliationContractTest.php';

$test = new \Prisma\Sif\Tests\Unit\TpvReconciliationContractTest();
$cases = [
    'testAllocationCoverageCannotProduceFalseMatched',
    'testPaymentIdpagMustMatchValidatedNotification',
    'testNonRedsysPaymentCannotBecomeMatchedByOrderAmountAndIdpag',
];
$passed = 0;
foreach ($cases as $method) {
    try {
        $test->{$method}();
        ++$passed;
        echo "[PASS] {$method}\n";
    } catch (\Throwable $error) {
        fwrite(STDERR, "[FAIL] {$method}: " . $error->getMessage() . PHP_EOL);
        exit(1);
    }
}
echo "UC025 payment origin: {$passed} PASS / 0 FAIL (no DB)\n";
