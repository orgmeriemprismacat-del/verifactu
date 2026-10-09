<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Repository\BackupRestoreEvidenceRepository;
use Prisma\Sif\Tests\Support\Assert;

final class BackupRestoreEvidenceRepositoryTest
{
    public function testCompleteEvidenceIsAccepted(): void
    {
        Assert::same(
            true,
            (new BackupRestoreEvidenceRepository())->isAcceptable($this->validEvidence(), 'test')
        );
    }

    public function testAuditSummaryFreezesSensitiveEvidenceByHash(): void
    {
        $repository = new BackupRestoreEvidenceRepository();
        $evidence = $this->validEvidence() + [
            'UUID_EVIDENCE' => '11111111-2222-4333-8444-555555555555',
            'EXECUTED_BY' => 'operator@example.test',
            'EVIDENCE_JSON' => '{"restore_probe":"ok"}',
        ];

        $summary = $repository->auditSummary($evidence);

        Assert::same($evidence['BACKUP_HASH'], $summary['BACKUP_HASH']);
        Assert::same(false, array_key_exists('BACKUP_REFERENCE', $summary));
        Assert::same(false, array_key_exists('SCOPE_JSON', $summary));
        Assert::same(false, array_key_exists('EXECUTED_BY', $summary));
        Assert::same(false, array_key_exists('EVIDENCE_JSON', $summary));
        Assert::same(64, strlen((string) $summary['BACKUP_REFERENCE_HASH']));
        Assert::same(64, strlen((string) $summary['SCOPE_HASH']));
        Assert::same(64, strlen((string) $summary['EXECUTED_BY_HASH']));
        Assert::same(64, strlen((string) $summary['EVIDENCE_HASH']));

        $changed = $evidence;
        $changed['BACKUP_REFERENCE'] = '/private/backups/other.sql';
        Assert::notSame(
            $summary['BACKUP_REFERENCE_HASH'],
            $repository->auditSummary($changed)['BACKUP_REFERENCE_HASH']
        );
    }

    public function testIncompleteOrContradictoryEvidenceFailsClosed(): void
    {
        $repository = new BackupRestoreEvidenceRepository();

        $variants = [];

        $wrongEnvironment = $this->validEvidence();
        $wrongEnvironment['ENVIRONMENT'] = 'production';
        $variants[] = $wrongEnvironment;

        $missingReference = $this->validEvidence();
        $missingReference['BACKUP_REFERENCE'] = '';
        $variants[] = $missingReference;

        $badHash = $this->validEvidence();
        $badHash['BACKUP_HASH'] = 'not-a-sha256';
        $variants[] = $badHash;

        $badScope = $this->validEvidence();
        $badScope['SCOPE_JSON'] = '{}';
        $variants[] = $badScope;

        $missingRpo = $this->validEvidence();
        $missingRpo['RPO_MINUTES'] = null;
        $variants[] = $missingRpo;

        $negativeRto = $this->validEvidence();
        $negativeRto['RTO_MINUTES'] = -1;
        $variants[] = $negativeRto;

        $unfinished = $this->validEvidence();
        $unfinished['FINISHED_AT'] = null;
        $variants[] = $unfinished;

        $timeTravel = $this->validEvidence();
        $timeTravel['FINISHED_AT'] = '2026-10-08 09:59:59';
        $variants[] = $timeTravel;

        $failed = $this->validEvidence();
        $failed['STATUS'] = 'FAILED';
        $variants[] = $failed;

        $badIntegrity = $this->validEvidence();
        $badIntegrity['INTEGRITY_RESULT'] = 'UNKNOWN';
        $variants[] = $badIntegrity;

        foreach ($variants as $evidence) {
            Assert::same(false, $repository->isAcceptable($evidence, 'test'));
        }
    }

    private function validEvidence(): array
    {
        return [
            'OPERATION_TYPE' => 'BACKUP',
            'ENVIRONMENT' => 'test',
            'SCOPE_JSON' => '{"scope":"sif"}',
            'BACKUP_REFERENCE' => '/private/backups/sif.sql',
            'BACKUP_HASH' => str_repeat('b', 64),
            'STATUS' => 'SUCCESS',
            'RPO_MINUTES' => 10,
            'RTO_MINUTES' => 20,
            'INTEGRITY_RESULT' => 'OK',
            'STARTED_AT' => '2026-10-08 10:00:00',
            'FINISHED_AT' => '2026-10-08 10:05:00',
        ];
    }
}
