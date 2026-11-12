<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

use Prisma\Sif\Service\FiscalAuditChainVerifier;

/**
 * Narrow, explicitly opted-in AEAT TEST-only bridge for the known PAY-DEV
 * migration ledger drift. NEVER a migration reconciliation or a production
 * readiness certificate. Fail closed if any observation changes.
 *
 * The actual AEAT worker still validates queued/frozen invoice payloads,
 * claims, mTLS, private evidence and SOAP responses independently.
 */
final class AeatDevTestKnownDriftGate
{
    private const EXPECTED_LEDGER_ROWS = 60;
    private const EXPECTED_PENDING_NAMES = ["2026_10_04_000001_harden_uc010_version_governance.sql",
        "2026_10_04_000002_harden_uc010_singleton_state.sql",
        "2026_10_04_000033_serialize_usoc_validation_by_inscription.sql",
        "2026_10_08_000001_add_aeat_attempt_release_id.sql",
        "2026_10_08_000001_add_debt_claim_case.sql",
        "2026_10_08_000001_guard_active_usoc_course_change.sql",
        "2026_10_08_000001_harden_uc010_declaration_immutability.sql",
        "2026_10_08_000002_add_notification_cancellation.sql",
        "2026_10_08_000002_harden_uc010_single_activation.sql",
        "2026_10_08_000003_normalize_uc010_declaration_status.sql",
        "2026_10_08_000004_harden_uc010_state_pointer.sql",
        "2026_10_08_000005_harden_uc010_version_state_machine.sql",
        "2026_10_08_000006_harden_uc010_authoritative_inserts.sql",
        "2026_10_08_000007_harden_uc010_authoritative_clock.sql",
        "2026_10_08_000008_add_seed_migration_ledger.sql",
        "2026_10_08_000009_harden_uc010_state_lock_version.sql",
        "2026_10_08_000010_harden_uc010_activation_chain.sql",
        "2026_10_08_000011_normalize_uc010_legacy_active_lock.sql",
        "2026_10_08_000012_harden_uc010_activation_trace_immutability.sql",
        "2026_10_09_000038_add_novice_secretary_decision_journal.sql",
        "2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql",
        "2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql",
        "2026_10_11_000001_add_sif_panel_dashboard.sql",
        "2026_10_11_000001_index_uc074_approval_lookup.sql",
        "2026_10_11_000002_add_commercial_course_invoice_coverage.sql",
        "2026_10_11_000002_add_redsys_course_balance_lock.sql",
        "2026_10_11_000002_course_redsys_fiscal_links.sql",
        "2026_10_11_000003_course_receipt_invoice_allocations.sql",
        "2026_10_12_000005_shared_receipt_fund_ownership.sql",
        "2026_10_12_000006_create_enrollment_payment_flow_lock.sql",
        "2026_10_12_000007_shared_verified_receipt_owner.sql",
        "2026_10_12_000008_manual_shared_receipt_payer_source.sql",
        "2026_10_12_000010_add_redsys_intent_revocation.sql",
        "2026_10_12_000011_add_payment_link_source_block.sql",
        "2026_10_12_000012_add_withdrawn_course_debt_authorization.sql",
        "2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql",
        "2026_10_12_000014_add_withdrawn_debt_link_cancellation.sql",
        "2026_10_12_000015_group_school_payer_assumption.sql",
        "2026_10_12_000016_group_school_administrative_evidence.sql",
        "2026_10_14_000000_prepare_web_invoice_relation_outbox.sql",
        "2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql",
        "2026_10_14_000001_add_redsys_signed_callback_evidence.sql",
        "2026_10_14_000001_add_web_invoice_relation_outbox.sql",
        "2026_10_16_000001_add_verified_course_intent_retirement.sql",
        "2026_10_16_000044_add_fact_relation_maintenance_commands.sql",
        "2026_10_16_000047_add_legacy_summary_projection_journal.sql",
        "2026_10_16_000048_add_legacy_summary_revisions.sql",
        "2026_10_16_000116_add_discount_evidence_review_work.sql",
        "2026_10_17_000020_uc020b_operation_request_grant.sql",
        "2026_10_23_000001_uc023_independent_attested_receipt.sql",
        "2026_10_23_000002_uc023_human_bank_review.sql",
        "2026_10_24_000001_uc023_fiscal_approval.sql",
        "2026_10_24_000090_uc090_late_discount_customer_choice.sql",
        "2026_10_26_000001_add_atomic_incident_commands.sql",
        "2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql",
        "2026_10_26_000002_uc087_academic_participant_capacity.sql",
        "2026_10_26_000090_uc090_postpay_commercial_approval.sql",
        "2026_10_26_000091_uc090_postpay_coverage.sql",
        "2026_10_26_000092_uc090_canonical_outcome.sql",
        "2026_10_27_000001_add_legacy_reconciliation_commands.sql",
        "2026_10_27_000001_add_recipient_scoped_checkout.sql",
        "2026_10_27_000080_external_fiscal_document_grants.sql",
        "2026_10_27_000093_uc090_postpayment_request.sql",
        "2026_10_27_000094_uc090_grant_intake_link.sql",
        "2026_10_27_000095_uc090_commercial_authorities.sql",
        "2026_10_27_000096_uc090_approved_price.sql",
        "2026_10_27_000097_uc090_private_review.sql",
        "2026_10_27_000098_uc090_price_authority.sql",
        "2026_10_27_000099_uc090_postpayment_private_proof.sql",
        "2026_10_27_000100_uc090_notification_outbox.sql",
        "2026_10_27_000101_uc090_delivery_ack.sql",
        "2026_10_27_000102_uc090_payer_consent.sql",
        "2026_10_27_000103_uc090_independent_refund.sql",
        "2026_10_27_000104_uc090_refund_review_grant.sql",
        "2026_10_28_000035_add_fiscal_audit_grants.sql",
        "2026_10_28_000105_uc090_notification_recovery_grant.sql",
        "2026_10_28_000106_uc090_family_contract_scope.sql",
        "2026_10_28_000107_uc090_family_fiscal_allocation.sql",
        "2026_10_28_000108_uc090_family_payer_allocation.sql",
        "2026_10_28_000109_uc090_family_payer_lot_reservation.sql",
        "2026_10_28_000110_uc090_family_payer_consent.sql",
        "2026_10_28_000111_uc090_family_credit_settlement.sql",
        "2026_10_28_000112_uc090_family_refund_attestation.sql",
        "2026_10_28_000113_uc090_family_notification_contact.sql",
        "2026_10_28_000114_uc090_family_notification_reconciliation.sql",
        "2026_11_12_000001_uc010_reject_null_payload_hash.sql",
        "2026_11_12_000002_uc090_reviewer_action_capacity.sql"];
    private const EXPECTED_SEED = '2026_06_02_000001_seed_sif_core.sql';

    // The original, strict schema audit remains mandatory in every other mode.
    public static function enabled(array $config): bool
    {
        return ($config['env'] ?? null) === 'development'
            && getenv('SIF_ENV') === 'development'
            && ($config['aeat']['mode'] ?? null) === 'test'
            && getenv('SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED') === '1';
    }

    /**
     * This never executes DML, DDL, writes ledger rows or sends a SOAP request.
     * @param array<string,bool> $checks Result of the unchanged MigrationRunner::inspect().
     * @return array{policy:string,known_pending:int,full_chain_verified:bool}
     */
    public function assertReady(\PDO $db, MigrationRunner $runner, array $checks): array
    {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED') !== '1') {
            throw new \RuntimeException('DEV_TEST_KNOWN_DRIFT_NOT_OPTED_IN');
        }
        if ($db->inTransaction()
            || $db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev'
            || $db->query('SELECT CURRENT_USER()')->fetchColumn() !== 'sif_env_dev@localhost') {
            throw new \RuntimeException('DEV_TEST_SCHEMA_TARGET_REJECTED');
        }

        $this->assertKnownLedgerDrift($db, $runner, $checks);
        $this->assertReadOnlyRuntimeContract($db);
        $this->assertInactiveVersionGovernance($db);

        // A full global predecessor/record/chain-head verification on one
        // consistent InnoDB snapshot, not merely the hash in an individual row.
        // It is SELECT-only. Fail closed on an incomplete scan or any issue.
        // MySQL 8: both characteristics apply to this transaction only.
        // A read-only transaction prohibits accidental persistent writes.
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        if ($db->beginTransaction() !== true) {
            throw new \RuntimeException('DEV_TEST_CHAIN_SNAPSHOT_UNAVAILABLE');
        }
        try {
            $audit = (new FiscalAuditChainVerifier())->verify($db);
            if ($db->rollBack() !== true) {
                throw new \RuntimeException('DEV_TEST_CHAIN_SNAPSHOT_END_FAILED');
            }
        } catch (\Throwable $failure) {
            if ($db->inTransaction()) {
                try { $db->rollBack(); } catch (\Throwable) {}
            }
            throw new \RuntimeException('DEV_TEST_GLOBAL_CHAIN_NOT_VERIFIED', 0, $failure);
        }

        if (($audit['status'] ?? null) !== 'PASS'
            || ($audit['complete'] ?? false) !== true
            || ($audit['full_chain_verified'] ?? false) !== true
            || ($audit['issue_count'] ?? null) !== '0') {
            throw new \RuntimeException('DEV_TEST_GLOBAL_CHAIN_NOT_VERIFIED');
        }

        return [
            'policy' => 'LIMITED_DEV_AEAT_TEST_KNOWN_DRIFT',
            'known_pending' => count(self::EXPECTED_PENDING_NAMES),
            'full_chain_verified' => true,
        ];
    }

    /** @param array<string,bool> $checks */
    public function assertKnownLedgerDrift(\PDO $db, MigrationRunner $runner, array $checks): void
    {
        $files = $runner->files();
        $fileNames = array_map('basename', $files);
        $knownMissing = self::EXPECTED_PENDING_NAMES;
        sort($fileNames, SORT_STRING);
        sort($knownMissing, SORT_STRING);
        if (count($fileNames) !== self::EXPECTED_LEDGER_ROWS + count($knownMissing)
            || count(array_unique($fileNames)) !== count($fileNames)
            || array_diff($knownMissing, $fileNames) !== []) {
            throw new \RuntimeException('DEV_TEST_SOURCE_CATALOG_CHANGED');
        }

        $ledger = $db->query('SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration')
            ->fetchAll(\PDO::FETCH_KEY_PAIR);
        $seedLedger = $db->query('SELECT SEED_FILE, SHA256 FROM sif_seed_migration')
            ->fetchAll(\PDO::FETCH_KEY_PAIR);
        if (!is_array($ledger) || count($ledger) !== self::EXPECTED_LEDGER_ROWS
            || !is_array($seedLedger) || $seedLedger !== []) {
            throw new \RuntimeException('DEV_TEST_LEDGER_PROVENANCE_CHANGED');
        }

        $expectedFailed = [];
        foreach ($knownMissing as $name) {
            if (array_key_exists($name, $ledger)) {
                throw new \RuntimeException('DEV_TEST_PENDING_MIGRATION_ALREADY_REGISTERED');
            }
            $expectedFailed['migration:' . $name] = true;
        }
        $expectedFailed['seed:' . self::EXPECTED_SEED] = true;
        $actualFailed = [];
        foreach ($checks as $key => $passed) {
            if (!is_string($key) || !is_bool($passed)) {
                throw new \RuntimeException('DEV_TEST_SCHEMA_CHECK_INVALID');
            }
            if ($passed !== true) {
                $actualFailed[$key] = true;
            }
        }
        ksort($expectedFailed, SORT_STRING);
        ksort($actualFailed, SORT_STRING);
        if ($actualFailed !== $expectedFailed
            || ($checks['migration_ledger_no_unknown_files'] ?? false) !== true
            || ($checks['seed_ledger_no_unknown_files'] ?? false) !== true) {
            throw new \RuntimeException('DEV_TEST_UNEXPECTED_SCHEMA_FAILURE');
        }

        // The existing 60 registrations must still match their source hashes
        // under the unchanged canonical inspector. Not a proof of execution.
        foreach ($ledger as $name => $hash) {
            if (!is_string($name) || !is_string($hash)
                || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
                || ($checks['migration:' . $name] ?? false) !== true) {
                throw new \RuntimeException('DEV_TEST_REGISTERED_MIGRATION_MISMATCH');
            }
        }
    }

    private function assertReadOnlyRuntimeContract(\PDO $db): void
    {
        // Verify critical worker tables and their execution-critical fields.
        // The canonical migration inspector still checks the wider schema.
        $required = [
            'factura' => ['UUID_FACTURA', 'TIPUS_FACTURA', 'ESTAT_AEAT'],
            'factura_registres' => ['ID', 'UUID_FACTURA', 'FISCAL_ORDER', 'HASH_FACT',
                'HASH_FACT_ANT', 'PAYLOAD_JSON', 'XML_PAYLOAD', 'AEAT_RESPONSE_JSON',
                'ESTAT_AEAT', 'DATE_SENT'],
            'fiscal_chain_state' => ['ID', 'LAST_FISCAL_ORDER', 'LAST_HASH'],
            'fiscal_queue' => ['ID', 'UUID_FACTURA', 'IDEMPOTENCY_KEY',
                'PAYLOAD_JSON', 'STATUS', 'ATTEMPTS', 'LOCKED_AT', 'CLAIM_TOKEN',
                'NEXT_RETRY_AT', 'SENT_AT', 'LAST_ERROR'],
            'aeat_submission_attempt' => ['ID', 'UUID_ATTEMPT', 'FACTURA_REGISTRE_ID',
                'FISCAL_QUEUE_ID', 'ATTEMPT_NO', 'ENVIRONMENT', 'ENDPOINT_CODE',
                'RELEASE_ID', 'REQUEST_HASH', 'EVIDENCE_ID', 'STATUS',
                'EVIDENCE_RESPONSE_SHA256', 'EVIDENCE_HTTP_STATUS'],
            'aeat_worker_state' => ['ID', 'NEXT_SEND_AT'],
            'sif_version_state' => ['ID', 'ACTIVE_UUID_VERSION', 'LOCK_VERSION'],
            'sif_version' => ['UUID_VERSION', 'STATUS'],
            'sif_declaration' => ['UUID_DECLARATION', 'STATUS'],
            'sif_version_activation' => ['UUID_VERSION'],
        ];
        $tables = $db->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(\PDO::FETCH_KEY_PAIR);
        $columns = $db->query("SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($tables) || !is_array($columns)) {
            throw new \RuntimeException('DEV_TEST_RUNTIME_METADATA_UNREADABLE');
        }
        $byTable = [];
        foreach ($columns as $row) {
            if (is_array($row) && is_string($row['TABLE_NAME'] ?? null)
                && is_string($row['COLUMN_NAME'] ?? null)) {
                $byTable[$row['TABLE_NAME']][$row['COLUMN_NAME']] = [
                    strtolower((string) ($row['COLUMN_TYPE'] ?? '')),
                    (string) ($row['IS_NULLABLE'] ?? ''),
                ];
            }
        }
        foreach ($required as $table => $names) {
            if (($tables[$table] ?? null) !== 'InnoDB') {
                throw new \RuntimeException('DEV_TEST_REQUIRED_ENGINE_MISSING');
            }
            foreach ($names as $name) {
                if (!isset($byTable[$table][$name])) {
                    throw new \RuntimeException('DEV_TEST_REQUIRED_COLUMN_MISSING');
                }
            }
        }

        // Presence alone cannot certify the typed fiscal payload boundary.
        // Check the exact essential types and nullability used by the worker.
        foreach ([
            'factura_registres' => [
                'HASH_FACT' => ['char(64)', 'NO'],
                'HASH_FACT_ANT' => ['char(64)', 'YES'],
                'PAYLOAD_JSON' => ['json', 'NO'],
                'FISCAL_ORDER' => ['bigint', 'NO'],
            ],
            'fiscal_queue' => [
                'IDEMPOTENCY_KEY' => ['varchar(140)', 'NO'],
                'PAYLOAD_JSON' => ['json', 'NO'],
                'CLAIM_TOKEN' => ['char(36)', 'YES'],
            ],
            'aeat_submission_attempt' => [
                'UUID_ATTEMPT' => ['char(36)', 'NO'],
                'REQUEST_HASH' => ['char(64)', 'NO'],
                'RELEASE_ID' => ['varchar(128)', 'YES'],
            ],
        ] as $table => $typedFields) {
            foreach ($typedFields as $name => $spec) {
                if (($byTable[$table][$name] ?? null) !== $spec) {
                    throw new \RuntimeException('DEV_TEST_FISCAL_COLUMN_TYPE_MISMATCH');
                }
            }
        }

        // Required unique keys prevent duplicate queue claims and fiscal-order
        // conflicts. The index name is irrelevant; the ordered key is not.
        $indexes = $db->query("SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE()
              AND TABLE_NAME IN ('factura_registres','fiscal_queue','aeat_submission_attempt')
            ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX")->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($indexes)) {
            throw new \RuntimeException('DEV_TEST_INDEX_METADATA_UNREADABLE');
        }
        $keys = [];
        foreach ($indexes as $row) {
            if (!is_array($row) || !is_string($row['TABLE_NAME'] ?? null)
                || !is_string($row['INDEX_NAME'] ?? null)
                || !is_string($row['COLUMN_NAME'] ?? null)) {
                throw new \RuntimeException('DEV_TEST_INDEX_METADATA_INVALID');
            }
            if ((int) ($row['NON_UNIQUE'] ?? 1) === 0) {
                $keys[$row['TABLE_NAME']][$row['INDEX_NAME']][] = $row['COLUMN_NAME'];
            }
        }
        foreach ([
            'factura_registres' => [['ID'], ['FISCAL_ORDER']],
            'fiscal_queue' => [['ID'], ['IDEMPOTENCY_KEY']],
            'aeat_submission_attempt' => [['ID'], ['UUID_ATTEMPT'],
                ['FACTURA_REGISTRE_ID', 'ATTEMPT_NO']],
        ] as $table => $expected) {
            $found = array_values($keys[$table] ?? []);
            foreach ($expected as $columnsExpected) {
                if (!in_array($columnsExpected, $found, true)) {
                    throw new \RuntimeException('DEV_TEST_REQUIRED_UNIQUE_INDEX_MISSING');
                }
            }
        }
        $this->assertFiscalForeignKeys($db);
    }

    private function assertFiscalForeignKeys(\PDO $db): void
    {
        $observed = $db->query("SELECT TABLE_NAME, COLUMN_NAME,
               REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
              AND TABLE_NAME IN ('factura_registres','fiscal_queue','aeat_submission_attempt')")
            ->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($observed)) {
            throw new \RuntimeException('DEV_TEST_FISCAL_FOREIGN_KEYS_UNREADABLE');
        }
        $keys = [];
        foreach ($observed as $row) {
            if (!is_array($row)
                || !is_string($row['TABLE_NAME'] ?? null)
                || !is_string($row['COLUMN_NAME'] ?? null)
                || !is_string($row['REFERENCED_TABLE_NAME'] ?? null)
                || !is_string($row['REFERENCED_COLUMN_NAME'] ?? null)) {
                throw new \RuntimeException('DEV_TEST_FISCAL_FOREIGN_KEYS_INVALID');
            }
            $keys[$row['TABLE_NAME']][$row['COLUMN_NAME']] = [
                $row['REFERENCED_TABLE_NAME'], $row['REFERENCED_COLUMN_NAME'],
            ];
        }
        foreach ([
            'factura_registres' => ['UUID_FACTURA' => ['factura', 'UUID_FACTURA']],
            'fiscal_queue' => ['UUID_FACTURA' => ['factura', 'UUID_FACTURA']],
            'aeat_submission_attempt' => [
                'FACTURA_REGISTRE_ID' => ['factura_registres', 'ID'],
                'FISCAL_QUEUE_ID' => ['fiscal_queue', 'ID'],
            ],
        ] as $table => $expected) {
            foreach ($expected as $column => $target) {
                if (($keys[$table][$column] ?? null) !== $target) {
                    throw new \RuntimeException('DEV_TEST_FISCAL_FOREIGN_KEY_MISMATCH');
                }
            }
        }
    }

    private function assertInactiveVersionGovernance(\PDO $db): void
    {
        // No UC010 activation is permitted while its 16 protective triggers
        // are absent. A future partial trigger install changes the boundary and
        // must always be re-reviewed before any TEST worker dispatch.
        $visible = (int) $db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS
            WHERE TRIGGER_SCHEMA=DATABASE()")->fetchColumn();
        if ($visible !== 0) {
            throw new \RuntimeException('DEV_TEST_TRIGGER_STATE_CHANGED');
        }
        $row = $db->query("SELECT
            (SELECT COUNT(*) FROM sif_version) AS versions,
            (SELECT COUNT(*) FROM sif_declaration) AS declarations,
            (SELECT COUNT(*) FROM sif_version_activation) AS activations,
            (SELECT COUNT(*) FROM sif_version_state) AS states,
            (SELECT COUNT(*) FROM sif_version_state
              WHERE ID=1 AND LOCK_VERSION=0 AND ACTIVE_UUID_VERSION IS NULL) AS initial_states")
            ->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row) || (int) ($row['versions'] ?? -1) !== 0
            || (int) ($row['declarations'] ?? -1) !== 0
            || (int) ($row['activations'] ?? -1) !== 0
            || (int) ($row['states'] ?? -1) !== 1
            || (int) ($row['initial_states'] ?? -1) !== 1) {
            throw new \RuntimeException('DEV_TEST_VERSION_GOVERNANCE_NOT_INITIAL');
        }
    }
}
