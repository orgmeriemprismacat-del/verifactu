<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

/**
 * Non-network regression checks for the executable AEAT worker boundary.
 * The database-backed effects are covered separately by AeatWorkflowTest.
 */
final class AeatWorkerGateContractTest
{
    public function testWorkerChecksMigrationAndDeclaredFiscalScopeBeforeProcessing(): void
    {
        $worker = file_get_contents(dirname(__DIR__, 2) . '/scripts/run-aeat-worker.php');
        if (!is_string($worker)) {
            Assert::fail('Cannot inspect the executable AEAT worker.');
        }

        foreach ([
            'new MigrationRunner(',
            '->inspect($db)',
            'new InvoiceTypeCoverageAuditService()',
            "['f3_absent']",
            'SIF schema is not ready for AEAT worker.',
            'SIF invoice type scope is not ready for AEAT worker.',
            'new SerialWorker(',
        ] as $required) {
            Assert::stringContainsString($required, $worker);
        }

        $schema = strpos($worker, 'new MigrationRunner(');
        $scope = strpos($worker, 'new InvoiceTypeCoverageAuditService()');
        $processor = strpos($worker, 'new SerialWorker(');
        Assert::same(true, $schema !== false && $scope !== false && $processor !== false);
        Assert::same(true, $schema < $scope && $scope < $processor);
    }

    public function testWorkerUsesEnvironmentAndProductionReleaseToCreateAttemptLedger(): void
    {
        $worker = (string) file_get_contents(dirname(__DIR__, 2) . '/scripts/run-aeat-worker.php');
        $serialWorker = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Aeat/SerialWorker.php');
        $attempts = (string) file_get_contents(
            dirname(__DIR__, 2) . '/src/Repository/AeatSubmissionAttemptRepository.php'
        );

        Assert::stringContainsString(
            "\$submissionEnvironment = \$mode === 'production' ? 'production' : 'preproduction';",
            $worker
        );
        Assert::stringContainsString(
            "\$submissionReleaseId = \$mode === 'production'",
            $worker
        );
        Assert::stringContainsString('new AeatSubmissionAttemptRepository(', $serialWorker);
        Assert::stringContainsString('private string $submissionEnvironment', $serialWorker);
        Assert::stringContainsString('private ?string $releaseId', $serialWorker);
        Assert::stringContainsString('RELEASE_ID, REQUEST_HASH, EVIDENCE_ID', $attempts);
        Assert::stringContainsString('$this->environment', $attempts);
        Assert::stringContainsString('$this->releaseId', $attempts);
    }
}
