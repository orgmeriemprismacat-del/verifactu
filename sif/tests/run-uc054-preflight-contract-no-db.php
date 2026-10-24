<?php

// Source-contract regression for UC-054; no DB, SOAP, API requests or credentials.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Integration\AeatOperationsPreflightContractTest;
use Prisma\Sif\Tests\Integration\AeatWorkerPreflightScriptTest;

$cases = [
    [new AeatWorkerPreflightScriptTest(), 'testPreflightReportsReadinessMetricsAndAlertsWithoutSending'],
    [new AeatWorkerPreflightScriptTest(), 'testWorkerSeparatesApplicationEnvironmentFromAeatMode'],
    [new AeatOperationsPreflightContractTest(), 'testOperationsPreflightCannotReportReadyWithMissingSchemaOrOutOfScopeF3'],
    [new AeatOperationsPreflightContractTest(), 'testOperationsQueuePreflightUsesReadOnlyFailClosedQueuePolicy'],
    [new AeatOperationsPreflightContractTest(), 'testHeadSnapshotIsReadOnlyAndMatchesSerialWorkerOrdering'],
    [new AeatOperationsPreflightContractTest(), 'testMysqlTimezoneRegressionRestoresPhpTimezoneInExecutableCode'],
    [new AeatOperationsPreflightContractTest(), 'testOperationalPolicyRejectsBlockedHeadAndDurableFlowHold'],
    [new AeatOperationsPreflightContractTest(), 'testOperationalThresholdsRejectExplicitOverridesAcrossCliAndApi'],
    [new AeatOperationsPreflightContractTest(), 'testAttemptBudgetMatchesWorkerAndBlocksExhaustedHead'],
    [new AeatOperationsPreflightContractTest(), 'testUnexpectedInternalFailuresDoNotLeakDatabaseOrReleaseSecrets'],
];

$failures = 0;
foreach ($cases as [$test, $method]) {
    try {
        $test->{$method}();
        echo "[PASS] UC054 source contract: {$method}\n";
    } catch (\Throwable $exception) {
        fwrite(STDERR, "[FAIL] UC054 source contract: {$method}: {$exception->getMessage()}\n");
        $failures++;
    }
}

exit($failures === 0 ? 0 : 1);
