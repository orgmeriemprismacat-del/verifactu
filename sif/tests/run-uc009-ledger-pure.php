<?php

declare(strict_types=1);

/**
 * PHP-only UC-009 ledger/transport checks: no MySQL, no network, no AEAT.
 *
 * Run: php sif/tests/run-uc009-ledger-pure.php
 * Does not replace php sif/tests/run-uc009-tests.php (MySQL integration).
 */
require __DIR__ . '/bootstrap.php';

$cases = [
    [\Prisma\Sif\Tests\Unit\AeatSubmissionLedgerContextTest::class, 'testTestTransportIsOnlyCompatibleWithPreproductionLedger'],
    [\Prisma\Sif\Tests\Unit\AeatSubmissionLedgerContextTest::class, 'testProductionSoapRejectsMissingOrDifferentLedgerRelease'],
    [\Prisma\Sif\Tests\Unit\AeatSubmissionLedgerContextTest::class, 'testInjectedTransportsMustAlsoHaveValidLedgerContext'],
    [\Prisma\Sif\Tests\Unit\AeatIntegrityTest::class, 'testSubmissionAttemptEnvironmentFailsClosedOutsideAeatTargets'],
    [\Prisma\Sif\Tests\Unit\AeatReleaseMigrationDeclarationTest::class, 'testReleaseMigrationIsAdditiveAndPreservesExistingAttempts'],
    [\Prisma\Sif\Tests\Unit\AeatReleaseMigrationDeclarationTest::class, 'testMigrationRunnerProjectsExactlyOneReleaseIdColumn'],
];
$passed = 0;
$failed = 0;

foreach ($cases as [$class, $method]) {
    try {
        (new $class())->$method();
        echo "[PASS] {$class}::{$method}" . PHP_EOL;
        $passed++;
    } catch (\Throwable $exception) {
        fwrite(STDERR, "[FAIL] {$class}::{$method}: {$exception->getMessage()}" . PHP_EOL);
        $failed++;
    }
}

echo "UC-009 pure ledger checks: {$passed} passed, {$failed} failed" . PHP_EOL;
exit($failed > 0 || $passed === 0 ? 1 : 0);
