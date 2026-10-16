<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Integration\SharedReceiptAtomicSettlementTest;
use Prisma\Sif\Tests\Integration\RedsysPackPaymentIntentServiceTest;
use Prisma\Sif\Tests\Integration\RedsysGroupPaymentIntentServiceTest;
use Prisma\Sif\Tests\Integration\RedsysIngressRecoveryTest;

/**
 * Focused MySQL integration gate for the opt-in PACK/GRUP settlement.
 *
 * Run on a disposable sif_test* database with all migrations applied.
 * A failure is a NO-GO and must not be treated as a skipped test.
 */
$cases = [
    [SharedReceiptAtomicSettlementTest::class, null],
    [RedsysPackPaymentIntentServiceTest::class, [
        'testOptInFractionalPackReusesPendingOrderThenAdvancesAfterSifCharge',
        'testSharedPackInvoiceWorkerSettlesTwoFractionsAndReplays',
        'testAtomicPackOutboxIdempotencyConflictRollsBackFiscalAndEconomicWrites',
    ]],
    [RedsysIngressRecoveryTest::class, [
        'testSharedReviewEvidenceBlocksProcessorBeforeAnyFiscalOrEconomicWrite',
        'testSharedRevokedIntentBlocksProcessorBeforeAnyFiscalOrEconomicWrite',
    ]],
    [RedsysGroupPaymentIntentServiceTest::class, [
        'testRetrySameGroupPaymentStateReusesCanonicalIntent',
        'testDevOptInFirstGroupFractionUsesSifBalanceAndReusesPendingOrder',
        'testDifferentAmountCannotReuseSamePendingGroupState',
        'testValidatedCallbackBlocksRetryUntilLegacyPaidStateAdvances',
        'testBeforePaymentGroupInvoiceIsReusedForFirstRedsysCharge',
        'testSignedGroupPreinvoiceUsesLockedSifCoverageBeforePayment',
        'testLinkedBeforePaymentInvoiceRequiresLegacyAndSifPaidProjectionToMatch',
    ]],
];

$passed = 0;
$failed = 0;
foreach ($cases as [$class, $selected]) {
    $methods = (new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC);
    foreach ($methods as $method) {
        $name = $method->getName();
        if (!str_starts_with($name, 'test')
            || ($selected !== null && !in_array($name, $selected, true))) {
            continue;
        }
        try {
            $method->invoke(new $class());
            echo '[PASS] ' . $class . '::' . $name . PHP_EOL;
            ++$passed;
        } catch (Throwable $error) {
            echo '[FAIL] ' . $class . '::' . $name
                . ': ' . $error->getMessage() . PHP_EOL;
            ++$failed;
        }
    }
}

echo "PACK/GRUP atomic MySQL: {$passed} PASS / {$failed} FAIL" . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
