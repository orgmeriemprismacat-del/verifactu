<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Database\Uc010MigrationSafetyGuard;

final class GuardStubStatement extends \PDOStatement
{
    public function __construct(private mixed $answer) {}

    public function execute(?array $params = null): bool { return true; }
    public function errorCode(): ?string { return '00000'; }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->answer;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->answer;
    }
}

final class GuardStubPdo extends \PDO
{
    private array $answers;
    public array $queries = [];

    public function __construct(array $answers)
    {
        $this->answers = $answers;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        $next = array_shift($this->answers);
        if (!is_array($next) || !str_contains($query, $next[0])) {
            throw new \RuntimeException('Unexpected guard query: ' . $query);
        }
        $this->queries[] = $query;
        return new GuardStubStatement($next[1]);
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return $this->query($query);
    }

    public function assertExhausted(): void
    {
        if ($this->answers !== []) {
            throw new \RuntimeException('Guard did not perform all expected read-only queries');
        }
        foreach ($this->queries as $query) {
            if (!preg_match('/^\s*SELECT\s/i', $query)) {
                throw new \RuntimeException('Guard attempted SQL other than SELECT');
            }
        }
    }
}

final class Uc010MigrationSafetyGuardTest
{
    private function check(string $migration, array $responses, ?string $error = null): void
    {
        $db = new GuardStubPdo($responses);
        try {
            (new Uc010MigrationSafetyGuard())->assertBefore($db, $migration);
            if ($error !== null) {
                throw new \LogicException('Expected rejection: ' . $error);
            }
        } catch (\RuntimeException $failure) {
            if ($error === null || !str_contains($failure->getMessage(), $error)) {
                throw $failure;
            }
        }
        $db->assertExhausted();
    }

    public function testInitialTriggerGuardAllowsCleanSchema(): void
    {
        $this->check('2026_10_08_000001_harden_uc010_declaration_immutability.sql', [
            ['SELECT TRIGGER_NAME', []],
        ]);
    }

    public function testInitialTriggerGuardRejectsPartiallyAppliedDdl(): void
    {
        $this->check('2026_10_08_000001_harden_uc010_declaration_immutability.sql', [
            ['SELECT TRIGGER_NAME', ['trg_sif_declaration_no_update']],
        ], 'trigger exists without migration ledger');
    }

    public function testUniqueActivationIndexReplayIsRejected(): void
    {
        $this->check('2026_10_08_000002_harden_uc010_single_activation.sql', [
            ['information_schema.STATISTICS', 1],
        ], 'unique index already exists');
    }

    public function testActivationDuplicatesAreRejected(): void
    {
        $this->check('2026_10_08_000002_harden_uc010_single_activation.sql', [
            ['information_schema.STATISTICS', 0],
            ['FROM sif_version_activation', 1],
        ], 'Duplicate UC-010 activation');
    }

    public function testDeclarationLegacyStatusMismatchIsRejected(): void
    {
        $this->check('2026_10_08_000003_normalize_uc010_declaration_status.sql', [
            ['SELECT TRIGGER_NAME', ['trg_sif_declaration_no_update', 'trg_sif_declaration_no_delete']],
            ['information_schema.TABLE_CONSTRAINTS', 0],
            ['FROM sif_declaration', 1],
        ], 'Unexpected historic declaration status');
    }

    public function testDeclarationLegacyIncompleteApprovalIsRejected(): void
    {
        $this->check('2026_10_08_000003_normalize_uc010_declaration_status.sql', [
            ['SELECT TRIGGER_NAME', ['trg_sif_declaration_no_update', 'trg_sif_declaration_no_delete']],
            ['information_schema.TABLE_CONSTRAINTS', 0],
            ['FROM sif_declaration', 0],
            ['FROM sif_declaration', 1],
        ], 'incomplete approval');
    }

    public function testAlreadyUpgradedTriggerBodyIsRejected(): void
    {
        $this->check('2026_10_08_000009_harden_uc010_state_lock_version.sql', [
            ['SELECT TRIGGER_NAME, ACTION_STATEMENT', [
                'trg_sif_version_state_validate_pointer' => 'BEGIN IF NEW.LOCK_VERSION != OLD.LOCK_VERSION + 1 THEN SIGNAL SQLSTATE 45000; END IF; END',
            ]],
        ], 'trigger already upgraded without migration ledger');
    }

    public function testLegacyZeroLockWithJournalIsRejected(): void
    {
        $this->check('2026_10_08_000011_normalize_uc010_legacy_active_lock.sql', [
            ['SELECT TRIGGER_NAME', ['trg_sif_version_state_validate_pointer']],
            ['SELECT ID, ACTIVE_UUID_VERSION', [['ID'=>1,'ACTIVE_UUID_VERSION'=>'a','LOCK_VERSION'=>0]]],
            ['SELECT UUID_VERSION', ['a']],
            ['SELECT COUNT(*) FROM sif_version_activation', 1],
        ], 'Legacy zero lock cannot have activation journal history');
    }

    public function testLegacyZeroLockWithEmptyJournalIsAllowed(): void
    {
        $this->check('2026_10_08_000011_normalize_uc010_legacy_active_lock.sql', [
            ['SELECT TRIGGER_NAME', ['trg_sif_version_state_validate_pointer']],
            ['SELECT ID, ACTIVE_UUID_VERSION', [['ID'=>1,'ACTIVE_UUID_VERSION'=>'a','LOCK_VERSION'=>0]]],
            ['SELECT UUID_VERSION', ['a']],
            ['SELECT COUNT(*) FROM sif_version_activation', 0],
        ]);
    }
    public function testPointerTriggerUpgradeRejectsAlreadyCreatedTrigger(): void
    {
        $this->check('2026_10_08_000004_harden_uc010_state_pointer.sql', [
            ['SELECT TRIGGER_NAME', ['trg_sif_version_state_validate_pointer']],
        ], 'trigger exists without migration ledger');
    }

    public function testVersionStateMachineRejectsPartiallyCreatedTrigger(): void
    {
        $this->check('2026_10_08_000005_harden_uc010_version_state_machine.sql', [
            ['SELECT TRIGGER_NAME', ['trg_sif_version_validate_insert']],
        ], 'trigger exists without migration ledger');
    }

    public function testAuthoritativeInsertGuardRequiresPreviousVersionTrigger(): void
    {
        $this->check('2026_10_08_000006_harden_uc010_authoritative_inserts.sql', [
            ['SELECT TRIGGER_NAME', []],
        ], 'Required UC-010 protective trigger missing');
    }

    public function testAuthoritativeInsertGuardRejectsPartiallyCreatedTrigger(): void
    {
        $this->check('2026_10_08_000006_harden_uc010_authoritative_inserts.sql', [
            ['SELECT TRIGGER_NAME', ['trg_sif_version_validate_insert']],
            ['SELECT TRIGGER_NAME', ['trg_sif_declaration_validate_insert']],
        ], 'trigger exists without migration ledger');
    }

    public function testAuthoritativeClockRejectsPreviouslyUpgradedBody(): void
    {
        $this->check('2026_10_08_000007_harden_uc010_authoritative_clock.sql', [
            ['SELECT TRIGGER_NAME, ACTION_STATEMENT', [
                'trg_sif_version_validate_insert' => 'BEGIN SET NEW.CREATED_AT = NOW(6); END',
            ]],
        ], 'trigger already upgraded without migration ledger');
    }

    public function testSeedLedgerMigrationAllowsCleanSchema(): void
    {
        $this->check('2026_10_08_000008_add_seed_migration_ledger.sql', [
            ['information_schema.TABLES', 0],
        ]);
    }

    public function testSeedLedgerMigrationRejectsUnrecordedExistingTable(): void
    {
        $this->check('2026_10_08_000008_add_seed_migration_ledger.sql', [
            ['information_schema.TABLES', 1],
        ], 'Seed ledger table exists without migration ledger entry');
    }

    public function testStateLockUpgradeAcceptsPreviousTriggerDefinition(): void
    {
        $this->check('2026_10_08_000009_harden_uc010_state_lock_version.sql', [
            ['SELECT TRIGGER_NAME, ACTION_STATEMENT', [
                'trg_sif_version_state_validate_pointer' => 'BEGIN IF NEW.ACTIVE_UUID_VERSION IS NULL THEN SIGNAL SQLSTATE 45000; END IF; END',
            ]],
        ]);
    }

    public function testActivationChainRejectsUnrecordedTrigger(): void
    {
        $this->check('2026_10_08_000010_harden_uc010_activation_chain.sql', [
            ['SELECT TRIGGER_NAME', ['trg_sif_version_activation_validate_chain']],
        ], 'trigger exists without migration ledger');
    }

    public function testActivationTraceRejectsUnrecordedTrigger(): void
    {
        $this->check('2026_10_08_000012_harden_uc010_activation_trace_immutability.sql', [
            ['SELECT TRIGGER_NAME', ['trg_operational_event_uc010_no_delete']],
        ], 'trigger exists without migration ledger');
    }

    public function testLegacyPointerMismatchIsRejectedBeforeDataUpdate(): void
    {
        $this->check('2026_10_08_000011_normalize_uc010_legacy_active_lock.sql', [
            ['SELECT TRIGGER_NAME', ['trg_sif_version_state_validate_pointer']],
            ['SELECT ID, ACTIVE_UUID_VERSION', [['ID'=>1,'ACTIVE_UUID_VERSION'=>'old','LOCK_VERSION'=>0]]],
            ['SELECT UUID_VERSION', ['new']],
        ], 'pointer and ACTIVE version disagree');
    }

    public function testAllOrdinaryCountSitesRejectFalseAndMalformedScalars(): void
    {
        foreach ([false, '0junk'] as $bad) {
            $triggers=['SELECT TRIGGER_NAME', ['trg_sif_declaration_no_update','trg_sif_declaration_no_delete']];
            $this->check('2026_10_08_000008_add_seed_migration_ledger.sql', [
                ['information_schema.TABLES', $bad],
            ], 'Commercial count unavailable');
            $this->check('2026_10_08_000002_harden_uc010_single_activation.sql', [
                ['information_schema.STATISTICS', $bad],
            ], 'Commercial count unavailable');
            $this->check('2026_10_08_000002_harden_uc010_single_activation.sql', [
                ['information_schema.STATISTICS', 0], ['FROM sif_version_activation', $bad],
            ], 'Commercial count unavailable');
            $this->check('2026_10_08_000003_normalize_uc010_declaration_status.sql', [
                $triggers, ['information_schema.TABLE_CONSTRAINTS', $bad],
            ], 'Commercial count unavailable');
            $this->check('2026_10_08_000003_normalize_uc010_declaration_status.sql', [
                $triggers, ['information_schema.TABLE_CONSTRAINTS', 0], ['FROM sif_declaration', $bad],
            ], 'Commercial count unavailable');
            $this->check('2026_10_08_000003_normalize_uc010_declaration_status.sql', [
                $triggers, ['information_schema.TABLE_CONSTRAINTS', 0], ['FROM sif_declaration', 0], ['FROM sif_declaration', $bad],
            ], 'Commercial count unavailable');
            $this->check('2026_10_08_000011_normalize_uc010_legacy_active_lock.sql', [
                ['SELECT TRIGGER_NAME', ['trg_sif_version_state_validate_pointer']],
                ['SELECT ID, ACTIVE_UUID_VERSION', [['ID'=>1,'ACTIVE_UUID_VERSION'=>'a','LOCK_VERSION'=>0]]],
                ['SELECT UUID_VERSION', ['a']], ['SELECT COUNT(*) FROM sif_version_activation', $bad],
            ], 'Commercial count unavailable');
        }
    }

}
