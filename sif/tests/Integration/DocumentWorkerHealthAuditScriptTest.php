<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class DocumentWorkerHealthAuditScriptTest
{
    public function testWorkerHealthAuditIsReadOnlyAndDoesNotClaimSchedulerEvidence(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/audit-document-worker-health.php'
        );

        if ($source === false) {
            Assert::fail('Could not read document worker health audit');
        }

        foreach ([
            'DOCUMENT_WORKER_HEALTH_READ_ONLY',
            'pending_over_grace',
            'retry_due_over_grace',
            'processing_stale',
            'terminal_error',
            'latest_completed_at',
            'ATTENTION_REQUIRED',
            'HEALTHY_OR_IDLE',
            'scheduler_verified',
            'false',
            'SIF_DOCUMENT_WORKER_HEALTH_GRACE_SECONDS',
            'SIF_DOCUMENT_WORKER_LEASE_SECONDS',
            'exit($attention ? 2 : 0)',
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        foreach ([
            'INSERT INTO',
            'UPDATE ',
            'DELETE FROM',
            'REPLACE INTO',
            'processNext(',
            'run-document-worker.php',
        ] as $forbidden) {
            if (str_contains($source, $forbidden)) {
                Assert::fail('Worker health audit must remain read-only: ' . $forbidden);
            }
        }
    }
}
