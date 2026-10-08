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
