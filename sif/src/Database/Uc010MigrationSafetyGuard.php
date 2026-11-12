<?php

namespace Prisma\Sif\Database;

/**
 * Read-only guards before UC-010 migrations which can fail partially on MySQL DDL.
 * This does not make a multi-statement migration atomic; it rejects known unsafe
 * historic states and interrupted attempts before any DROP/ALTER/UPDATE.
 */
final class Uc010MigrationSafetyGuard
{
    public function assertBefore(\PDO $db, string $migrationFile): void
    {
        switch ($migrationFile) {
            case '2026_11_12_000001_uc010_reject_null_payload_hash.sql':
                // No replacement on a partially installed governance system.
                // These are the 16 exact final UC010 trigger identities.
                $this->requireTriggers($db, [
                    'trg_operational_event_uc010_no_delete',
                    'trg_operational_event_uc010_no_update',
                    'trg_sif_audit_event_uc010_no_delete',
                    'trg_sif_audit_event_uc010_no_update',
                    'trg_sif_declaration_no_delete',
                    'trg_sif_declaration_no_update',
                    'trg_sif_declaration_validate_insert',
                    'trg_sif_version_activation_no_delete',
                    'trg_sif_version_activation_no_update',
                    'trg_sif_version_activation_validate_chain',
                    'trg_sif_version_activation_validate_insert',
                    'trg_sif_version_no_delete',
                    'trg_sif_version_state_no_delete',
                    'trg_sif_version_state_validate_pointer',
                    'trg_sif_version_validate_insert',
                    'trg_sif_version_validate_update',
                ]);
                // Fail closed after an interrupted DROP/CREATE or an already
                // patched definition: never silently claim a migration.
                $this->requireTriggerBodiesWithout($db, [
                    'trg_sif_version_validate_insert',
                    'trg_sif_declaration_validate_insert',
                ], 'NEW.IDEMPOTENCY_PAYLOAD_HASH IS NULL');
                break;

            case '2026_10_08_000001_harden_uc010_declaration_immutability.sql':
                $this->requireTriggersAbsent($db, [
                    'trg_sif_declaration_no_update',
                    'trg_sif_declaration_no_delete',
                ]);
                break;

            case '2026_10_08_000004_harden_uc010_state_pointer.sql':
                $this->requireTriggersAbsent($db, [
                    'trg_sif_version_state_validate_pointer',
                ]);
                break;

            case '2026_10_08_000005_harden_uc010_version_state_machine.sql':
                $this->requireTriggersAbsent($db, [
                    'trg_sif_version_validate_insert',
                    'trg_sif_version_validate_update',
                    'trg_sif_version_no_delete',
                ]);
                break;

            case '2026_10_08_000006_harden_uc010_authoritative_inserts.sql':
                $this->requireTriggers($db, ['trg_sif_version_validate_insert']);
                $this->requireTriggersAbsent($db, [
                    'trg_sif_declaration_validate_insert',
                    'trg_sif_version_activation_validate_insert',
                ]);
                break;

            case '2026_10_08_000007_harden_uc010_authoritative_clock.sql':
                $this->requireTriggerBodiesWithout($db, [
                    'trg_sif_version_validate_insert',
                    'trg_sif_version_validate_update',
                    'trg_sif_declaration_validate_insert',
                    'trg_sif_version_activation_validate_insert',
                ], 'NOW(6)');
                break;

            case '2026_10_08_000008_add_seed_migration_ledger.sql':
                // CREATE TABLE IF NOT EXISTS could mask an interrupted DDL
                // whose schema was never recorded in sif_schema_migration.
                $seedLedgerAlreadyExists = (int) $db->query(
                    "SELECT COUNT(*) FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE()
                       AND TABLE_NAME = 'sif_seed_migration'"
                )->fetchColumn();
                $this->require(
                    $seedLedgerAlreadyExists === 0,
                    'Seed ledger table exists without migration ledger entry'
                );
                break;

            case '2026_10_08_000009_harden_uc010_state_lock_version.sql':
                $this->requireTriggerBodiesWithout($db, [
                    'trg_sif_version_state_validate_pointer',
                ], 'LOCK_VERSION');
                break;

            case '2026_10_08_000010_harden_uc010_activation_chain.sql':
                $this->requireTriggersAbsent($db, [
                    'trg_sif_version_activation_validate_chain',
                ]);
                break;

            case '2026_10_08_000012_harden_uc010_activation_trace_immutability.sql':
                $this->requireTriggersAbsent($db, [
                    'trg_sif_audit_event_uc010_no_update',
                    'trg_sif_audit_event_uc010_no_delete',
                    'trg_operational_event_uc010_no_update',
                    'trg_operational_event_uc010_no_delete',
                ]);
                break;

            case '2026_10_08_000002_harden_uc010_single_activation.sql':
                $existingIndex = (int) $db->query(
                    "SELECT COUNT(*) FROM information_schema.STATISTICS
                     WHERE TABLE_SCHEMA = DATABASE()
                       AND TABLE_NAME = 'sif_version_activation'
                       AND INDEX_NAME = 'uq_sif_version_activation_once'"
                )->fetchColumn();
                $this->require(
                    $existingIndex === 0,
                    'Activation unique index already exists without migration ledger entry'
                );
                $duplicates = (int) $db->query(
                    'SELECT COUNT(*) FROM (
                        SELECT UUID_VERSION
                        FROM sif_version_activation
                        GROUP BY UUID_VERSION
                        HAVING COUNT(*) > 1
                    ) AS duplicated'
                )->fetchColumn();
                $this->require($duplicates === 0, 'Duplicate UC-010 activation version keys require reconciliation');
                break;

            case '2026_10_08_000003_normalize_uc010_declaration_status.sql':
                $this->requireTriggers($db, [
                    'trg_sif_declaration_no_update',
                    'trg_sif_declaration_no_delete',
                ]);
                $existingConstraint = (int) $db->query(
                    "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                     WHERE CONSTRAINT_SCHEMA = DATABASE()
                       AND TABLE_NAME = 'sif_declaration'
                       AND CONSTRAINT_NAME = 'chk_sif_declaration_status_uc010'"
                )->fetchColumn();
                $this->require(
                    $existingConstraint === 0,
                    'Declaration status constraint already exists without migration ledger entry'
                );
                $invalidStatuses = (int) $db->query(
                    "SELECT COUNT(*) FROM sif_declaration
                     WHERE STATUS IS NULL OR STATUS NOT IN ('ACTIVE', 'APPROVED')"
                )->fetchColumn();
                $this->require($invalidStatuses === 0, 'Unexpected historic declaration status');
                $incompleteApproval = (int) $db->query(
                    "SELECT COUNT(*) FROM sif_declaration
                     WHERE STATUS = 'ACTIVE'
                       AND (APPROVED_BY IS NULL OR TRIM(APPROVED_BY) = ''
                            OR APPROVED_AT IS NULL)"
                )->fetchColumn();
                $this->require($incompleteApproval === 0, 'Legacy ACTIVE declaration has incomplete approval');
                break;

            case '2026_10_08_000011_normalize_uc010_legacy_active_lock.sql':
                $this->requireTriggers($db, ['trg_sif_version_state_validate_pointer']);
                $rows = $db->query(
                    'SELECT ID, ACTIVE_UUID_VERSION, LOCK_VERSION FROM sif_version_state'
                )->fetchAll(\PDO::FETCH_ASSOC);
                $this->require(
                    count($rows) === 1 && (int) $rows[0]['ID'] === 1,
                    'Version singleton must contain exactly ID=1'
                );
                $active = $db->query(
                    "SELECT UUID_VERSION FROM sif_version WHERE STATUS = 'ACTIVE'"
                )->fetchAll(\PDO::FETCH_COLUMN);
                $this->require(count($active) <= 1, 'Multiple ACTIVE versions detected');
                $pointer = trim((string) ($rows[0]['ACTIVE_UUID_VERSION'] ?? ''));
                $activeUuid = count($active) === 1 ? trim((string) $active[0]) : '';
                $this->require(
                    $pointer === $activeUuid,
                    'Version singleton pointer and ACTIVE version disagree'
                );
                $lockVersion = (int) $rows[0]['LOCK_VERSION'];
                $journalRows = (int) $db->query(
                    'SELECT COUNT(*) FROM sif_version_activation'
                )->fetchColumn();
                $this->require($lockVersion >= 0, 'Negative version state lock');
                $this->require(
                    !($lockVersion === 0 && $journalRows !== 0),
                    'Legacy zero lock cannot have activation journal history'
                );
                $this->require(
                    $lockVersion >= $journalRows,
                    'Version lock is behind activation journal'
                );
                break;
        }
    }

    /**
     * A new UC-010 trigger with no migration ledger is evidence of an
     * interrupted migration, not permission to silently DROP and recreate it.
     */
    private function requireTriggersAbsent(\PDO $db, array $names): void
    {
        $found = $db->query(
            'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA = DATABASE()'
        )->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($names as $name) {
            $this->require(
                !in_array($name, $found, true),
                'UC-010 trigger exists without migration ledger entry: ' . $name
            );
        }
    }

    /**
     * A migration replacing an older trigger must not silently re-run after
     * its upgraded body is already present without the migration ledger.
     * Compare against stable tokens that exist only in the new definition.
     */
    private function requireTriggerBodiesWithout(\PDO $db, array $names, string $marker): void
    {
        $definitions = $db->query(
            'SELECT TRIGGER_NAME, ACTION_STATEMENT FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA = DATABASE()'
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        $expectedMarker = strtoupper(preg_replace('/\s+/', '', $marker) ?? '');
        foreach ($names as $name) {
            $this->require(
                isset($definitions[$name]),
                'Required preceding UC-010 trigger missing: ' . $name
            );
            $body = strtoupper(str_replace(chr(96), '', (string) $definitions[$name]));
            $body = preg_replace('/\s+/', '', $body) ?? '';
            $this->require(
                !str_contains($body, $expectedMarker),
                'UC-010 trigger already upgraded without migration ledger entry: ' . $name
            );
        }
    }

    /** The trigger guard must be present before the migration temporarily drops it. */
    private function requireTriggers(\PDO $db, array $names): void
    {
        $found = $db->query(
            'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA = DATABASE()'
        )->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($names as $name) {
            $this->require(
                in_array($name, $found, true),
                'Required UC-010 protective trigger missing: ' . $name
            );
        }
    }

    private function require(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException('UC-010 migration safety preflight: ' . $message);
        }
    }
}
