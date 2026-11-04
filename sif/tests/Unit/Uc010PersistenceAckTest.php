<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifVersionActivationRepository;
use Prisma\Sif\Repository\SifDeclarationRepository;
use Prisma\Sif\Repository\BackupRestoreEvidenceRepository;
use Prisma\Sif\Repository\SifVersionRepository;
use Prisma\Sif\Tests\Support\Assert;

/** Synthetic PDO connection that never opens a real database. */
final class Uc010AckPdo extends PDO
{
    public array $executed = [];
    public array $options = [];
    public ?array $persisted = null;
    public ?array $versionPersisted = null;
    public ?array $declarationPersisted = null;
    public string $lastPreparedSql = '';
    public bool $transactionOpen = false;
    public int $commits = 0;
    public int $rollbacks = 0;

    public function __construct(array $options = [])
    {
        $this->options = $options;
    }

    public function beginTransaction(): bool
    {
        $this->transactionOpen = true;
        return true;
    }

    public function commit(): bool
    {
        $this->transactionOpen = false;
        $this->commits++;
        return true;
    }

    public function rollBack(): bool
    {
        $this->transactionOpen = false;
        $this->rollbacks++;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->transactionOpen;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->lastPreparedSql = $query;
        $type = match (true) {
            str_contains($query, 'FROM sif_version_activation WHERE IDEMPOTENCY_KEY') => 'lookup_activation',
            str_contains($query, 'FROM sif_version WHERE IDEMPOTENCY_KEY') => 'lookup_version',
            str_contains($query, 'INSERT INTO sif_version (') => 'insert_version',
            str_contains($query, 'FROM backup_restore_evidence WHERE UUID_EVIDENCE') => 'lookup_backup',
            str_contains($query, 'FROM sif_declaration WHERE IDEMPOTENCY_KEY') => 'lookup_declaration',
            str_contains($query, 'FROM sif_declaration WHERE UUID_DECLARATION') => 'find_declaration',
            str_contains($query, 'FROM sif_declaration') => 'latest_declaration',
            str_contains($query, 'INSERT INTO sif_declaration (') => 'insert_declaration',
            str_contains($query, 'INSERT INTO sif_version_activation') => 'insert_activation',
            str_contains($query, 'FROM sif_version WHERE UUID_VERSION =') => 'find_version',
            str_contains($query, "SET STATUS = 'SUPERSEDED'") => 'supersede',
            str_contains($query, "SET STATUS = 'ACTIVE'") => 'activate_version',
            str_contains($query, 'UPDATE sif_version_state') => 'update_state',
            default => throw new \RuntimeException('Unexpected SQL in UC-010 fake: ' . $query),
        };
        if (($this->options['prepare_false'] ?? null) === $type) {
            return false;
        }
        return new Uc010AckStatement($this, $type);
    }
}

final class Uc010AckStatement extends PDOStatement
{
    private int $affected = 0;

    public function __construct(private Uc010AckPdo $db, private string $kind) {}

    public function execute(?array $params = null): bool
    {
        $this->db->executed[] = $this->kind;
        if (($this->db->options['execute_false'] ?? null) === $this->kind) {
            return false;
        }
        $this->affected = match ($this->kind) {
            'supersede' => 0,
            'activate_version', 'update_state', 'insert_activation', 'insert_version', 'insert_declaration' =>
                (int) ($this->db->options['affected_' . $this->kind] ?? 1),
            default => 0,
        };
        if ($this->kind === 'insert_declaration') {
            $this->db->declarationPersisted = [
                'UUID_DECLARATION' => $params[0],
                'UUID_VERSION' => $params[1],
                'DECLARATION_VERSION' => $params[2],
                'DOCUMENT_HASH' => $params[3],
                'STORAGE_KEY' => $params[4],
                'APPROVED_BY' => $params[5],
                'APPROVED_AT' => $params[6],
                'STATUS' => 'APPROVED',
                'IDEMPOTENCY_KEY' => $params[7],
                'IDEMPOTENCY_PAYLOAD_HASH' => $params[8],
            ];
        }
        if ($this->kind === 'insert_version') {
            $this->db->versionPersisted = [
                'UUID_VERSION' => $params[0],
                'VERSION_CODE' => $params[1],
                'GIT_REVISION' => $params[2],
                'ARTIFACT_HASH' => $params[3],
                'CONFIG_HASH' => $params[4],
                'DATABASE_VERSION' => $params[5],
                'STATUS' => 'DRAFT',
                'CREATED_BY' => $params[6],
                'IDEMPOTENCY_KEY' => $params[7],
                'IDEMPOTENCY_PAYLOAD_HASH' => $params[8],
            ];
        }
        if ($this->kind === 'insert_activation') {
            $this->db->persisted = [
                'UUID_ACTIVATION' => (string) ($params[0] ?? ''),
                'IDEMPOTENCY_KEY' => (string) ($params[1] ?? ''),
                'IDEMPOTENCY_PAYLOAD_HASH' => (string) ($params[2] ?? ''),
                'UUID_VERSION' => (string) ($params[3] ?? ''),
                'PREVIOUS_UUID_VERSION' => $params[4] ?? null,
                'UUID_DECLARATION' => $params[5] ?? null,
                'UUID_BACKUP_EVIDENCE' => $params[6] ?? null,
                'ACTOR_ID' => $params[7] ?? null,
                'ACTOR_ROLE' => $params[8] ?? null,
                'REASON_CODE' => $params[9] ?? null,
                'CORRELATION_ID' => $params[10] ?? null,
                'ENVIRONMENT' => $params[11] ?? null,
                'RUNTIME_GIT_REVISION' => $params[12] ?? null,
                'RUNTIME_ARTIFACT_HASH' => $params[13] ?? null,
                'RUNTIME_CONFIG_HASH' => $params[14] ?? null,
                'RUNTIME_DATABASE_VERSION' => $params[15] ?? null,
                'STATUS' => 'ACTIVATED',
            ];
        }
        return true;
    }

    public function rowCount(): int
    {
        return $this->affected;
    }

    public function errorCode(): ?string
    {
        return (($this->db->options['fetch_error_kind'] ?? null) === $this->kind)
            ? (array_key_exists('fetch_error_code', $this->db->options)
                ? $this->db->options['fetch_error_code'] : 'HY000') : '00000';
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        if ($this->kind === 'lookup_backup') {
            if (($this->db->options['fetch_error_kind'] ?? null) === 'lookup_backup') return false;
            return ['UUID_EVIDENCE' => '11111111-1111-4111-8111-111111111111'];
        }
        if ($this->kind === 'find_version') {
            if (($this->db->options['fetch_error_kind'] ?? null) === 'find_version') return false;
            if (($this->db->options['version_readback_missing'] ?? false) === true) return false;
            if ($this->db->versionPersisted !== null) {
                return array_replace($this->db->versionPersisted, $this->db->options['version_readback_change'] ?? []);
            }
            return ['UUID_VERSION' => '11111111-1111-4111-8111-111111111111', 'STATUS' => 'DRAFT'];
        }
        if (in_array($this->kind, ['lookup_declaration', 'find_declaration', 'latest_declaration'], true)) {
            if (($this->db->options['fetch_error_kind'] ?? null) === $this->kind) return false;
            if (($this->db->options['declaration_readback_missing'] ?? false) === true) return false;
            if ($this->db->declarationPersisted === null) return false;
            return array_replace($this->db->declarationPersisted, $this->db->options['declaration_readback_change'] ?? []);
        }
        if ($this->kind === 'lookup_version') {
            if (($this->db->options['fetch_error_kind'] ?? null) === 'lookup_version') return false;
            return $this->db->versionPersisted ?? false;
        }
        if ($this->kind === 'lookup_activation') {
            if (($this->db->options['fetch_error_kind'] ?? null) === 'lookup_activation'
                && $this->db->persisted === null) return false;
            if (($this->db->options['readback_missing'] ?? false) === true) {
                return false;
            }
            $row = $this->db->persisted;
            if (!is_array($row)) {
                return false;
            }
            if (isset($this->db->options['readback_change'])) {
                $row = array_replace($row, $this->db->options['readback_change']);
            }
            return $row;
        }
        return false;
    }
}

final class Uc010PersistenceAckTest
{
    private function versionInput(): array
    {
        return [
            'version_code' => 'test-2026-11',
            'git_revision' => str_repeat('a', 40),
            'artifact_hash' => str_repeat('b', 64),
            'config_hash' => str_repeat('c', 64),
            'database_version' => '2026_10_08_000012_harden_uc010.sql',
            'created_by' => 'synthetic-actor',
            'reason_code' => 'RELEASE_CANDIDATE',
            'idempotency_key' => 'UC010|REGISTER|PERSISTENCE-ACK',
        ];
    }

    private function declarationInput(): array
    {
        return [
            'uuid_version' => '11111111-1111-4111-8111-111111111111',
            'declaration_version' => 'version-1',
            'document_hash' => str_repeat('c', 64),
            'storage_key' => 'private/declaration.pdf',
            'approved_by' => 'synthetic-actor',
            'approved_at' => '2026-10-30 00:00:00.000001',
            'reason_code' => 'DECLARATION_APPROVAL',
            'idempotency_key' => 'UC010|DECLARATION|PERSISTENCE-ACK',
        ];
    }

    private function activationInput(): array
    {
        return [
            'idempotency_key' => 'UC010|ACTIVATE|PERSISTENCE-ACK',
            'uuid_version' => '11111111-1111-4111-8111-111111111111',
            'previous_uuid_version' => null,
            'uuid_declaration' => '22222222-2222-4222-8222-222222222222',
            'uuid_backup_evidence' => null,
            'actor_id' => 'synthetic-actor',
            'actor_role' => 'SIF_ADMIN',
            'reason_code' => 'APPROVED_RELEASE',
            'correlation_id' => 'synthetic-correlation',
            'environment' => 'test',
            'runtime_git_revision' => str_repeat('a', 40),
            'runtime_artifact_hash' => str_repeat('b', 64),
            'runtime_config_hash' => str_repeat('c', 64),
            'runtime_database_version' => '2026_10_08_000012_harden_uc010.sql',
            'runtime_evidence' => ['synthetic' => true],
        ];
    }

    public function testCandidateInsertReadbackMatchesEntireVersionIdentity(): void
    {
        $db = new Uc010AckPdo();
        $out = (new SifVersionRepository())->registerCandidate($db, $this->versionInput());
        Assert::same(false, $out['reused']);
        Assert::same($this->versionInput()['version_code'], $out['version']['VERSION_CODE']);
        Assert::same(['lookup_version', 'insert_version', 'find_version'], $db->executed);
    }

    public function testCandidateSilentInsertIsNeverAccepted(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'insert_version']);
        Assert::throws(SifException::class, fn () =>
            (new SifVersionRepository())->registerCandidate($db, $this->versionInput()), 503);
    }

    public function testCandidateZeroAffectedRowsAreRejected(): void
    {
        $db = new Uc010AckPdo(['affected_insert_version' => 0]);
        Assert::throws(SifException::class, fn () =>
            (new SifVersionRepository())->registerCandidate($db, $this->versionInput()), 503);
    }

    public function testCandidateMissingReadbackIsRejected(): void
    {
        $db = new Uc010AckPdo(['version_readback_missing' => true]);
        Assert::throws(SifException::class, fn () =>
            (new SifVersionRepository())->registerCandidate($db, $this->versionInput()), 503);
    }

    public function testCandidateReadbackCannotChangeAuthoritativeFields(): void
    {
        foreach ([
            'VERSION_CODE' => 'other-version',
            'GIT_REVISION' => str_repeat('d', 40),
            'ARTIFACT_HASH' => str_repeat('d', 64),
            'CONFIG_HASH' => str_repeat('d', 64),
            'DATABASE_VERSION' => 'another-migration.sql',
            'CREATED_BY' => 'other-actor',
            'IDEMPOTENCY_KEY' => 'another-key',
            'IDEMPOTENCY_PAYLOAD_HASH' => str_repeat('0', 64),
            'STATUS' => 'ACTIVE',
        ] as $field => $value) {
            $db = new Uc010AckPdo(['version_readback_change' => [$field => $value]]);
            Assert::throws(SifException::class, fn () =>
                (new SifVersionRepository())->registerCandidate($db, $this->versionInput()), 503);
        }
    }

    public function testCandidateLookupSilentFetchErrorIsRejected(): void
    {
        $db = new Uc010AckPdo(['fetch_error_kind' => 'lookup_version']);
        Assert::throws(SifException::class, fn () =>
            (new SifVersionRepository())->registerCandidate($db, $this->versionInput()), 503);
        Assert::same(['lookup_version'], $db->executed);
    }

    public function testDeclarationInsertReadbackMatchesImmutableEvidence(): void
    {
        $db = new Uc010AckPdo();
        $out = (new SifDeclarationRepository())->appendApproved($db, $this->declarationInput());
        Assert::same(false, $out['reused']);
        Assert::same('APPROVED', $out['declaration']['STATUS']);
        Assert::same(['lookup_declaration', 'insert_declaration', 'find_declaration'], $db->executed);
    }

    public function testDeclarationInsertExecuteFalseIsRejected(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'insert_declaration']);
        Assert::throws(SifException::class, fn () =>
            (new SifDeclarationRepository())->appendApproved($db, $this->declarationInput()), 503);
    }

    public function testDeclarationInsertZeroAffectedIsRejected(): void
    {
        $db = new Uc010AckPdo(['affected_insert_declaration' => 0]);
        Assert::throws(SifException::class, fn () =>
            (new SifDeclarationRepository())->appendApproved($db, $this->declarationInput()), 503);
    }

    public function testDeclarationMissingReadbackIsRejected(): void
    {
        $db = new Uc010AckPdo(['declaration_readback_missing' => true]);
        Assert::throws(SifException::class, fn () =>
            (new SifDeclarationRepository())->appendApproved($db, $this->declarationInput()), 503);
    }

    public function testDeclarationReadbackDriftRejected(): void
    {
        foreach ([
            'UUID_VERSION' => '33333333-3333-4333-8333-333333333333',
            'DECLARATION_VERSION' => 'other',
            'DOCUMENT_HASH' => str_repeat('d', 64),
            'STORAGE_KEY' => 'another.pdf',
            'APPROVED_BY' => 'another-approver',
            'IDEMPOTENCY_KEY' => 'other-key',
            'IDEMPOTENCY_PAYLOAD_HASH' => str_repeat('0', 64),
            'STATUS' => 'REVOKED',
        ] as $field => $value) {
            $db = new Uc010AckPdo(['declaration_readback_change' => [$field => $value]]);
            Assert::throws(SifException::class, fn () =>
                (new SifDeclarationRepository())->appendApproved($db, $this->declarationInput()), 503);
        }
    }

    public function testDeclarationSilentLookupFetchErrorRejected(): void
    {
        $db = new Uc010AckPdo(['fetch_error_kind' => 'lookup_declaration']);
        Assert::throws(SifException::class, fn () =>
            (new SifDeclarationRepository())->appendApproved($db, $this->declarationInput()), 503);
    }

    public function testDeclarationSilentReadbackFetchErrorRejected(): void
    {
        $db = new Uc010AckPdo(['fetch_error_kind' => 'find_declaration']);
        Assert::throws(SifException::class, fn () =>
            (new SifDeclarationRepository())->appendApproved($db, $this->declarationInput()), 503);
    }


    public function testEmptyOrNullSqlstateIsNotMistakenForAbsentVersion(): void
    {
        foreach (['', null] as $code) {
            $db = new Uc010AckPdo([
                'fetch_error_kind' => 'lookup_version',
                'fetch_error_code' => $code,
            ]);
            Assert::throws(SifException::class, fn () =>
                (new SifVersionRepository())->registerCandidate($db, $this->versionInput()), 503);
        }
    }

    public function testEmptyOrNullSqlstateIsNotMistakenForAbsentDeclaration(): void
    {
        foreach (['', null] as $code) {
            $db = new Uc010AckPdo([
                'fetch_error_kind' => 'lookup_declaration',
                'fetch_error_code' => $code,
            ]);
            Assert::throws(SifException::class, fn () =>
                (new SifDeclarationRepository())->appendApproved($db, $this->declarationInput()), 503);
        }
    }

    public function testEmptyOrNullSqlstateIsNotMistakenForAbsentActivation(): void
    {
        foreach (['', null] as $code) {
            $db = new Uc010AckPdo([
                'fetch_error_kind' => 'lookup_activation',
                'fetch_error_code' => $code,
            ]);
            Assert::throws(SifException::class, fn () =>
                (new SifVersionActivationRepository())->append($db, $this->activationInput()), 503);
        }
    }

    public function testBackupLookupCanLockTheSelectedEvidenceRow(): void
    {
        $db = new Uc010AckPdo();
        $row = (new BackupRestoreEvidenceRepository())->findByUuid(
            $db, '11111111-1111-4111-8111-111111111111', true
        );
        Assert::same('11111111-1111-4111-8111-111111111111', $row['UUID_EVIDENCE']);
        Assert::same(true, str_contains($db->lastPreparedSql, 'FOR UPDATE'));
    }

    public function testBackupReadOutsideActivationRemainsNonLocking(): void
    {
        $db = new Uc010AckPdo();
        (new BackupRestoreEvidenceRepository())->findByUuid(
            $db, '11111111-1111-4111-8111-111111111111'
        );
        Assert::same(false, str_contains($db->lastPreparedSql, 'FOR UPDATE'));
    }

    public function testBackupLookupFailsClosedOnSilentReadError(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'lookup_backup']);
        Assert::throws(SifException::class, static fn () =>
            (new BackupRestoreEvidenceRepository())->findByUuid(
                $db, '11111111-1111-4111-8111-111111111111', true
            ), 503);
        $db = new Uc010AckPdo(['fetch_error_kind' => 'lookup_backup', 'fetch_error_code' => '']);
        Assert::throws(SifException::class, static fn () =>
            (new BackupRestoreEvidenceRepository())->findByUuid(
                $db, '11111111-1111-4111-8111-111111111111', true
            ), 503);
    }

    public function testNoDataSqlstate02000AllowsARealEmptyLookup(): void
    {
        $versionDb = new Uc010AckPdo([
            'fetch_error_kind' => 'lookup_version', 'fetch_error_code' => '02000',
        ]);
        Assert::same(false, (new SifVersionRepository())->registerCandidate(
            $versionDb, $this->versionInput()
        )['reused']);

        $declarationDb = new Uc010AckPdo([
            'fetch_error_kind' => 'lookup_declaration', 'fetch_error_code' => '02000',
        ]);
        Assert::same(false, (new SifDeclarationRepository())->appendApproved(
            $declarationDb, $this->declarationInput()
        )['reused']);

        $activationDb = new Uc010AckPdo([
            'fetch_error_kind' => 'lookup_activation', 'fetch_error_code' => '02000',
        ]);
        Assert::same(false, (new SifVersionActivationRepository())->append(
            $activationDb, $this->activationInput()
        )['reused']);
    }

    public function testVersionActivationAcknowledgesAllThreeWrites(): void
    {
        $db = new Uc010AckPdo();
        (new SifVersionRepository())->activate($db, '11111111-1111-4111-8111-111111111111');
        Assert::same(['find_version', 'supersede', 'activate_version', 'update_state'], $db->executed);
    }

    public function testSupersessionSilentFailureCannotProceed(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'supersede']);
        Assert::throws(SifException::class, static fn () => (new SifVersionRepository())->activate(
            $db, '11111111-1111-4111-8111-111111111111'
        ), 503);
        Assert::same(['find_version', 'supersede'], $db->executed);
    }

    public function testCandidateUpdateSilentFailureCannotProceed(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'activate_version']);
        Assert::throws(SifException::class, static fn () => (new SifVersionRepository())->activate(
            $db, '11111111-1111-4111-8111-111111111111'
        ), 503);
        Assert::same(['find_version', 'supersede', 'activate_version'], $db->executed);
    }

    public function testCandidateZeroAffectedRowsIsAConflict(): void
    {
        $db = new Uc010AckPdo(['affected_activate_version' => 0]);
        Assert::throws(SifException::class, static fn () => (new SifVersionRepository())->activate(
            $db, '11111111-1111-4111-8111-111111111111'
        ), 409);
        Assert::same(false, in_array('update_state', $db->executed, true));
    }

    public function testStateSilentFailureCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'update_state']);
        Assert::throws(SifException::class, static fn () => (new SifVersionRepository())->activate(
            $db, '11111111-1111-4111-8111-111111111111'
        ), 503);
    }

    public function testStateZeroAffectedRowsIsAConflict(): void
    {
        $db = new Uc010AckPdo(['affected_update_state' => 0]);
        Assert::throws(SifException::class, static fn () => (new SifVersionRepository())->activate(
            $db, '11111111-1111-4111-8111-111111111111'
        ), 409);
    }

    public function testStateMultipleAffectedRowsIsAConflict(): void
    {
        $db = new Uc010AckPdo(['affected_update_state' => 2]);
        Assert::throws(SifException::class, static fn () => (new SifVersionRepository())->activate(
            $db, '11111111-1111-4111-8111-111111111111'
        ), 409);
    }

    public function testActivationJournalPersistsAndReadsBackOneRow(): void
    {
        $db = new Uc010AckPdo();
        $output = (new SifVersionActivationRepository())->append($db, $this->activationInput());
        Assert::same(false, $output['reused']);
        Assert::same($db->persisted['UUID_ACTIVATION'], $output['activation']['UUID_ACTIVATION']);
        Assert::same('ACTIVATED', $output['activation']['STATUS']);
        Assert::same(['lookup_activation', 'insert_activation', 'lookup_activation'], $db->executed);
    }

    public function testActivationJournalSilentInsertFailureCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'insert_activation']);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
        Assert::same(['lookup_activation', 'insert_activation'], $db->executed);
    }

    public function testActivationJournalZeroAffectedRowsCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['affected_insert_activation' => 0]);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
    }

    public function testActivationJournalMissingReadbackCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['readback_missing' => true]);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
    }

    public function testActivationJournalDifferentUuidCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['readback_change' => ['UUID_ACTIVATION' => '33333333-3333-4333-8333-333333333333']]);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
    }

    public function testActivationJournalWrongStatusCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['readback_change' => ['STATUS' => 'PENDING']]);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
    }

    public function testActivationJournalWrongVersionCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['readback_change' => ['UUID_VERSION' => '44444444-4444-4444-8444-444444444444']]);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
    }

    public function testActivationJournalWrongPayloadHashCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['readback_change' => ['IDEMPOTENCY_PAYLOAD_HASH' => str_repeat('0', 64)]]);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 409);
    }

    public function testActivationJournalLookupSilentFailureCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'lookup_activation']);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
        Assert::same(['lookup_activation'], $db->executed);
    }

    public function testReadbackMustMatchAllAuthoritativeColumns(): void
    {
        foreach ([
            'IDEMPOTENCY_KEY' => 'another-idempotency-key',
            'PREVIOUS_UUID_VERSION' => '33333333-3333-4333-8333-333333333333',
            'UUID_DECLARATION' => '33333333-3333-4333-8333-333333333333',
            'UUID_BACKUP_EVIDENCE' => '33333333-3333-4333-8333-333333333333',
            'ACTOR_ID' => 'different-actor',
            'ACTOR_ROLE' => 'SIF_AUDITOR',
            'REASON_CODE' => 'OTHER_REASON',
            'CORRELATION_ID' => 'different-correlation',
            'ENVIRONMENT' => 'production',
            'RUNTIME_GIT_REVISION' => str_repeat('d', 40),
            'RUNTIME_ARTIFACT_HASH' => str_repeat('d', 64),
            'RUNTIME_CONFIG_HASH' => str_repeat('d', 64),
            'RUNTIME_DATABASE_VERSION' => 'different-schema.sql',
        ] as $column => $changed) {
            $db = new Uc010AckPdo(['readback_change' => [$column => $changed]]);
            Assert::throws(SifException::class, fn () =>
                (new SifVersionActivationRepository())->append($db, $this->activationInput()), 503);
        }
    }

    public function testReadbackCannotOmitAuthoritativeFields(): void
    {
        foreach (['UUID_DECLARATION', 'ACTOR_ID', 'REASON_CODE', 'RUNTIME_CONFIG_HASH'] as $column) {
            $db = new Uc010AckPdo(['readback_change' => [$column => null]]);
            Assert::throws(SifException::class, fn () =>
                (new SifVersionActivationRepository())->append($db, $this->activationInput()), 503);
        }
    }

    public function testSuccessfulJournalPersistsAllSourceFields(): void
    {
        $db = new Uc010AckPdo();
        $payload = $this->activationInput();
        $output = (new SifVersionActivationRepository())->append($db, $payload);
        Assert::same(false, $output['reused']);
        foreach ([
            'UUID_DECLARATION' => 'uuid_declaration',
            'ACTOR_ID' => 'actor_id', 'ACTOR_ROLE' => 'actor_role',
            'REASON_CODE' => 'reason_code', 'CORRELATION_ID' => 'correlation_id',
            'ENVIRONMENT' => 'environment',
            'RUNTIME_GIT_REVISION' => 'runtime_git_revision',
            'RUNTIME_ARTIFACT_HASH' => 'runtime_artifact_hash',
            'RUNTIME_CONFIG_HASH' => 'runtime_config_hash',
            'RUNTIME_DATABASE_VERSION' => 'runtime_database_version',
        ] as $column => $input) {
            Assert::same($payload[$input], $output['activation'][$column]);
        }
    }

    public function testActivationJournalInsertPrepareFailureCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['prepare_false' => 'insert_activation']);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
    }

    public function testFailedStateUpdateTriggersTransactionRollback(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'update_state']);
        Assert::throws(SifException::class, static fn () => (new TransactionRunner($db))->run(
            static fn (PDO $connection) => (new SifVersionRepository())->activate(
                $connection, '11111111-1111-4111-8111-111111111111'
            )
        ), 503);
        Assert::same(0, $db->commits);
        Assert::same(1, $db->rollbacks);
    }

    public function testFailedActivationJournalTriggersTransactionRollback(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'insert_activation']);
        Assert::throws(SifException::class, fn () => (new TransactionRunner($db))->run(
            fn (PDO $connection) => (new SifVersionActivationRepository())->append(
                $connection, $this->activationInput()
            )
        ), 503);
        Assert::same(0, $db->commits);
        Assert::same(1, $db->rollbacks);
    }

    public function testActivationLookupFetchErrorIsNotTreatedAsNoRows(): void
    {
        $db = new Uc010AckPdo(['fetch_error_kind' => 'lookup_activation']);
        Assert::throws(SifException::class, fn () =>
            (new SifVersionActivationRepository())->append($db, $this->activationInput()), 503);
        Assert::same(['lookup_activation'], $db->executed);
    }

    public function testVersionLookupFetchErrorIsNotTreatedAsNoRows(): void
    {
        $db = new Uc010AckPdo(['fetch_error_kind' => 'find_version']);
        Assert::throws(SifException::class, fn () =>
            (new SifVersionRepository())->activate($db, '11111111-1111-4111-8111-111111111111'), 503);
        Assert::same(['find_version'], $db->executed);
    }

    public function testConfirmedJournalCommitsSyntheticTransactionOnce(): void
    {
        $db = new Uc010AckPdo();
        $result = (new TransactionRunner($db))->run(fn (PDO $connection) =>
            (new SifVersionActivationRepository())->append($connection, $this->activationInput())
        );
        Assert::same(false, $result['reused']);
        Assert::same(1, $db->commits);
        Assert::same(0, $db->rollbacks);
    }
}
