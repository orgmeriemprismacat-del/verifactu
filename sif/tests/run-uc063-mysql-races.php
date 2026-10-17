<?php

declare(strict_types=1);

/**
 * Focused destructive MySQL integration checks for UC-063.
 * ONLY run on localhost sif_test* with an explicit reset opt-in.
 * TestDatabase::fresh() truncates data; never point this at production.
 */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Integration\RedsysPaymentIntentTest;
use Prisma\Sif\Tests\Integration\RedsysPackPaymentIntentServiceTest;
use Prisma\Sif\Tests\Integration\RedsysCoursePaymentStatusServiceTest;
use Prisma\Sif\Tests\Support\TestDatabase;

if (getenv('SIF_ENV') !== 'test' || getenv('SIF_UC063_ALLOW_RESET') !== '1') {
    fwrite(STDERR, '[REFUSED] Set SIF_ENV=test and SIF_UC063_ALLOW_RESET=1 on an isolated sif_test* database.' . PHP_EOL);
    exit(2);
}
if (!extension_loaded('pdo_mysql')) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] PHP extension pdo_mysql is required.' . PHP_EOL);
    exit(2);
}

try {
    $lockDb = TestDatabase::connect(); // Validates environment, hostname and DB name.
    $database = (string) $lockDb->query('SELECT DATABASE()')->fetchColumn();
    $lockName = 'sif_tests:' . $database;
    $lock = $lockDb->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Another SIF test suite already owns this database.');
    }
} catch (Throwable $error) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $error->getMessage() . PHP_EOL);
    exit(2);
}

$methods = [
    'testEquivalentIntentReusesExistingDsOrder',
    'testDifferentIntentForSameDsOrderConflicts',
    'testConcurrentEquivalentDsOrderRecoversFromStaleRepeatableRead',
    'testConcurrentDivergentDsOrderReturnsTypedConflict',
    'testCaseInsensitiveDsOrderIndexMustNotReuseDifferentCase',
    'testConcurrentCaseInsensitiveDsOrderCollisionIsConflict',
];

// PACK has intentionally different source-level replay semantics:
// if a checkout generated a different DS_ORDER while the canonical
// commercial purchase is still PENDING, it must reuse the original order.
// This cross-channel regression prevents incorrectly applying the generic
// DS_ORDER strict-match policy to the PACK staging service.
$packMethods = [
    'testRetryReusesCanonicalPackIntentEvenWhenCheckoutGeneratedAnotherOrder',
];

$statusMethods = [
    'testUnsignedHistoricalNotificationCannotConfirm',
    'testContradictoryNotificationIdpagCannotConfirm',
    'testProcessedQueueFromDifferentIntentCannotConfirm',
    'testStoredSignedAmountDifferentFromFrozenIntentCannotConfirm',
    'testSignedBankDeclineWithWrongCurrencyRequiresReview',
    'testProcessedResultJsonWithWrongPaymentCannotConfirm',
    'testUnknownSignedNotificationStatusIsReview',
    'testUnknownQueueStatusIsReviewNotProcessing',
];

$passed = 0;
$failed = 0;
try {
    $suite = new RedsysPaymentIntentTest();
    foreach ($methods as $method) {
        try {
            $suite->{$method}();
            echo '[PASS] ' . $method . PHP_EOL;
            $passed++;
        } catch (Throwable $error) {
            fwrite(STDERR, '[FAIL] ' . $method . ': ' . $error->getMessage() . PHP_EOL);
            $failed++;
        }
    }

    $statusSuite = new RedsysCoursePaymentStatusServiceTest();
    foreach ($statusMethods as $method) {
        try {
            $statusSuite->{$method}();
            echo '[PASS] CURS_STATUS ' . $method . PHP_EOL;
            $passed++;
        } catch (Throwable $error) {
            fwrite(STDERR, '[FAIL] CURS_STATUS ' . $method . ': ' . $error->getMessage() . PHP_EOL);
            $failed++;
        }
    }

    $packSuite = new RedsysPackPaymentIntentServiceTest();
    foreach ($packMethods as $method) {
        try {
            $packSuite->{$method}();
            echo '[PASS] PACK ' . $method . PHP_EOL;
            $passed++;
        } catch (Throwable $error) {
            fwrite(STDERR, '[FAIL] PACK ' . $method . ': ' . $error->getMessage() . PHP_EOL);
            $failed++;
        }
    }
} finally {
    try {
        $release = $lockDb->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lockName]);
    } catch (Throwable $ignored) {
        fwrite(STDERR, '[WARN] Could not release named MySQL lock; connection close will release it.' . PHP_EOL);
    }
}

echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 && $passed === count($methods) + count($packMethods) + count($statusMethods) ? 0 : 1);
