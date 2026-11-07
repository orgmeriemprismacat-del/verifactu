<?php

namespace Prisma\Sif\Database;

final class MigrationRunner
{
    private const COEXISTENCE_HOLD_MIGRATION = '2026_11_04_000001_add_historical_invoice_coexistence_hold.sql';
    private const STRUCTURE_PREFIX_NAMES = [
        '2026_10_02_000033_allow_usoc_course_change_execution.sql',
        '2026_10_04_000001_harden_uc010_version_governance.sql',
        '2026_10_04_000002_harden_uc010_singleton_state.sql',
        '2026_10_04_000033_serialize_usoc_validation_by_inscription.sql',
        '2026_10_08_000001_add_aeat_attempt_release_id.sql',
        '2026_10_08_000001_add_debt_claim_case.sql',
        '2026_10_08_000001_guard_active_usoc_course_change.sql',
        '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql',
        '2026_10_08_000001_harden_uc010_declaration_immutability.sql',
        '2026_10_08_000002_add_notification_cancellation.sql',
        '2026_10_08_000002_harden_uc010_single_activation.sql',
        '2026_10_08_000003_normalize_uc010_declaration_status.sql',
        '2026_10_08_000004_harden_uc010_state_pointer.sql',
        '2026_10_08_000005_harden_uc010_version_state_machine.sql',
        '2026_10_08_000006_harden_uc010_authoritative_inserts.sql',
        '2026_10_08_000007_harden_uc010_authoritative_clock.sql',
        '2026_10_08_000008_add_seed_migration_ledger.sql',
        '2026_10_08_000009_harden_uc010_state_lock_version.sql',
        '2026_10_08_000010_harden_uc010_activation_chain.sql',
        '2026_10_08_000011_normalize_uc010_legacy_active_lock.sql',
        '2026_10_08_000012_harden_uc010_activation_trace_immutability.sql',
        '2026_10_09_000038_add_novice_secretary_decision_journal.sql',
        '2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql',
        '2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql',
        '2026_10_11_000001_add_sif_panel_dashboard.sql',
        '2026_10_11_000001_index_uc074_approval_lookup.sql',
        '2026_10_11_000002_add_commercial_course_invoice_coverage.sql',
        '2026_10_11_000002_add_redsys_course_balance_lock.sql',
        '2026_10_11_000002_course_redsys_fiscal_links.sql',
        '2026_10_11_000003_course_receipt_invoice_allocations.sql',
        '2026_10_12_000005_shared_receipt_fund_ownership.sql',
        '2026_10_12_000006_create_enrollment_payment_flow_lock.sql',
        '2026_10_12_000007_shared_verified_receipt_owner.sql',
        '2026_10_12_000008_manual_shared_receipt_payer_source.sql',
        '2026_10_12_000010_add_redsys_intent_revocation.sql',
        '2026_10_12_000011_add_payment_link_source_block.sql',
        '2026_10_12_000012_add_withdrawn_course_debt_authorization.sql',
        '2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql',
        '2026_10_12_000014_add_withdrawn_debt_link_cancellation.sql',
        '2026_10_12_000015_group_school_payer_assumption.sql',
        '2026_10_12_000016_group_school_administrative_evidence.sql',
        '2026_10_14_000000_prepare_web_invoice_relation_outbox.sql',
        '2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql',
        '2026_10_14_000001_add_redsys_signed_callback_evidence.sql',
        '2026_10_14_000001_add_web_invoice_relation_outbox.sql',
        '2026_10_16_000001_add_verified_course_intent_retirement.sql',
        '2026_10_16_000044_add_fact_relation_maintenance_commands.sql',
        '2026_10_16_000047_add_legacy_summary_projection_journal.sql',
        '2026_10_16_000048_add_legacy_summary_revisions.sql',
        '2026_10_16_000116_add_discount_evidence_review_work.sql',
        '2026_10_17_000020_uc020b_operation_request_grant.sql',
        '2026_10_23_000001_uc023_independent_attested_receipt.sql',
        '2026_10_23_000002_uc023_human_bank_review.sql',
        '2026_10_24_000001_uc023_fiscal_approval.sql',
        '2026_10_24_000090_uc090_late_discount_customer_choice.sql',
        '2026_10_26_000001_add_atomic_incident_commands.sql',
        '2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql',
        '2026_10_26_000002_uc087_academic_participant_capacity.sql',
        '2026_10_26_000090_uc090_postpay_commercial_approval.sql',
        '2026_10_26_000091_uc090_postpay_coverage.sql',
        '2026_10_26_000092_uc090_canonical_outcome.sql',
        '2026_10_27_000001_add_legacy_reconciliation_commands.sql',
        '2026_10_27_000001_add_recipient_scoped_checkout.sql',
        '2026_10_27_000080_external_fiscal_document_grants.sql',
        '2026_10_27_000093_uc090_postpayment_request.sql',
        '2026_10_27_000094_uc090_grant_intake_link.sql',
        '2026_10_27_000095_uc090_commercial_authorities.sql',
        '2026_10_27_000096_uc090_approved_price.sql',
        '2026_10_27_000097_uc090_private_review.sql',
        '2026_10_27_000098_uc090_price_authority.sql',
        '2026_10_27_000099_uc090_postpayment_private_proof.sql',
        '2026_10_27_000100_uc090_notification_outbox.sql',
        '2026_10_27_000101_uc090_delivery_ack.sql',
        '2026_10_27_000102_uc090_payer_consent.sql',
        '2026_10_27_000103_uc090_independent_refund.sql',
        '2026_10_27_000104_uc090_refund_review_grant.sql',
        '2026_10_28_000035_add_fiscal_audit_grants.sql',
        '2026_10_28_000105_uc090_notification_recovery_grant.sql',
        '2026_10_28_000106_uc090_family_contract_scope.sql',
        '2026_10_28_000107_uc090_family_fiscal_allocation.sql',
        '2026_10_28_000108_uc090_family_payer_allocation.sql',
        '2026_10_28_000109_uc090_family_payer_lot_reservation.sql',
        '2026_10_28_000110_uc090_family_payer_consent.sql',
        '2026_10_28_000111_uc090_family_credit_settlement.sql',
        '2026_10_28_000112_uc090_family_refund_attestation.sql',
        '2026_10_28_000113_uc090_family_notification_contact.sql',
        '2026_10_28_000114_uc090_family_notification_reconciliation.sql',
        '2026_10_29_000001_reconcile_existing_dashboard_checks.sql',
        '2026_10_30_000001_widen_uc090_reviewer_action_code.sql',
        '2026_10_30_000002_reconcile_registered_baseline_checks.sql',
    ];

    public function __construct(private string $databaseDir,
        private ?StructureDevTransitionAuthority $devTransitionAuthority = null) {}

    public function files(): array
    {
        $files = glob($this->databaseDir . '/migrations/*.sql') ?: [];
        sort($files, SORT_STRING);
        if ($files === []) {
            throw new \RuntimeException('No migration files found.');
        }
        return $files;
    }

    public function seedFiles(): array
    {
        $files = glob($this->databaseDir . '/seeds/*.sql') ?: [];
        sort($files, SORT_STRING);
        return $files;
    }

    public function migrate(\PDO $db): array
    {
        if ($this->devTransitionAuthority !== null) throw new \RuntimeException('DEV_TRANSITION_AUTHORITY_IS_PREFIX_ONLY');
        return $this->withMigrationLock($db, fn (): array => $this->migrateLocked($db));
    }

    /**
     * Populate only existing UC011 identities in an already-qualified table.
     * This is a data phase, NOT completion/registration of the schema migration.
     * The original SQL and recovery guard remain authoritative and unchanged.
     * No DDL, invoice/payment writes, seeds or schema-ledger writes are allowed.
     */
    public function backfillHistoricalIdentityData(\PDO $db, array $profile, string $confirmation): array
    {
        if ($this->devTransitionAuthority !== null
            || $confirmation !== 'APPLY_EXISTING_HISTORICAL_IDENTITIES_DATA_ONLY'
            || ($profile['format'] ?? null) !== 'PRISMA_UC011_EXISTING_IDENTITY_DATA_V1'
            || ($profile['schema'] ?? null) !== 'sif_dev'
            || !is_string($profile['server_uuid'] ?? null)
            || preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $profile['server_uuid']) !== 1
            || !is_int($profile['source_count'] ?? null) || $profile['source_count'] < 1
            || !is_string($profile['source_sha256'] ?? null)
            || preg_match('/^[0-9a-f]{64}$/D', $profile['source_sha256']) !== 1
            || ($profile['migration_sha256'] ?? null) !== HistoricalInvoiceIdentityMigrationRecoveryGuard::SOURCE_SHA256
        ) {
            throw new \InvalidArgumentException('UC011_DATA_BOUND_PROFILE_REQUIRED');
        }
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw new \RuntimeException('UC011_DATA_DEDICATED_EXCEPTION_SESSION_REQUIRED');
        }
        $target = $this->structureTarget($db, $profile['schema'], $profile['server_uuid']);
        return $this->withMigrationLock($db, function () use ($db, $profile, $target): array {
            // Refuse an absent table: executionSql may otherwise include CREATE.
            $presence = MigrationReadOnlyPdo::count($db,
                "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                 AND TABLE_NAME='historical_invoice_legacy_coverage' AND TABLE_TYPE='BASE TABLE'");
            if ($presence !== 1) throw new \RuntimeException('UC011_DATA_EXISTING_TABLE_REQUIRED');
            $file = $this->databaseDir . '/migrations/' . HistoricalInvoiceIdentityMigrationRecoveryGuard::MIGRATION;
            $guard = new HistoricalInvoiceIdentityMigrationRecoveryGuard();
            // Includes the original physical CHECK/FK/unique/engine contract,
            // direct trigger visibility and complete functional preflight.
            $guard->executionSql($db, $file);
            if ($db->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE') === false
                || !$db->beginTransaction()) {
                throw new \RuntimeException('UC011_DATA_TRANSACTION_UNAVAILABLE');
            }
            try {
                // Lock the complete source projection, including index ranges,
                // before any nonlocking business SELECT establishes a snapshot.
                $source = MigrationReadOnlyPdo::rows($db,
                    "SELECT fr.SOURCE_TYPE,fr.SOURCE_ID,fr.UUID_FACTURA,f.IDEMPOTENCY_KEY
                     FROM fact_rels fr LEFT JOIN factura f ON f.UUID_FACTURA=fr.UUID_FACTURA
                     WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES' ORDER BY fr.SOURCE_ID FOR UPDATE");
                $sourceFingerprint = self::historicalIdentityDataFingerprint($source);
                if (count($source) !== $profile['source_count']
                    || !hash_equals($profile['source_sha256'], $sourceFingerprint)) {
                    throw new \RuntimeException('UC011_DATA_SOURCE_CHANGED');
                }
                unset($source);
                // Line provenance is part of the unmodified guard. Protect it
                // from edits for the entire validation/insert/postflight window.
                MigrationReadOnlyPdo::rows($db,
                    'SELECT UUID_FACTURA FROM factura_linia ORDER BY UUID_FACTURA FOR UPDATE');
                $before = MigrationReadOnlyPdo::rows($db,
                    'SELECT SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY
                     FROM historical_invoice_legacy_coverage ORDER BY SOURCE_ID FOR UPDATE');
                $ledgerBefore = MigrationReadOnlyPdo::rows($db,
                    'SELECT MIGRATION_FILE,SHA256,APPLIED_AT FROM sif_schema_migration ORDER BY MIGRATION_FILE FOR UPDATE');
                $applied = [];
                foreach ($ledgerBefore as $row) {
                    if (!is_string($row['MIGRATION_FILE'] ?? null) || !is_string($row['SHA256'] ?? null)
                        || isset($applied[$row['MIGRATION_FILE']])) {
                        throw new \RuntimeException('UC011_DATA_LEDGER_UNQUALIFIED');
                    }
                    $applied[$row['MIGRATION_FILE']] = $row['SHA256'];
                }
                $this->validateAppliedMigrations($applied, $this->files());
                // Requalify under transaction locks. This guard permits only
                // exact existing claims and returns the original projection
                // with NOT EXISTS, never UPDATE/IGNORE/REPLACE/DISTINCT.
                $sql = $guard->executionSql($db, $file);
                $missing = $profile['source_count'] - count($before);
                if ($missing < 0 || ($missing === 0 && $sql !== 'DO 0')
                    || ($missing > 0 && !str_starts_with($sql, 'INSERT INTO historical_invoice_legacy_coverage ('))) {
                    throw new \RuntimeException('UC011_DATA_STATEMENT_OR_COUNT_UNQUALIFIED');
                }
                $inserted = $missing === 0 ? 0 : $db->exec($sql);
                if ($inserted !== $missing) throw new \RuntimeException('UC011_DATA_INSERT_COUNT_MISMATCH');
                $guard->assertAfter($db, $file);
                $after = MigrationReadOnlyPdo::rows($db,
                    'SELECT SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY
                     FROM historical_invoice_legacy_coverage ORDER BY SOURCE_ID FOR UPDATE');
                $ledgerAfter = MigrationReadOnlyPdo::rows($db,
                    'SELECT MIGRATION_FILE,SHA256,APPLIED_AT FROM sif_schema_migration ORDER BY MIGRATION_FILE FOR UPDATE');
                if (count($after) !== $profile['source_count']
                    || !hash_equals($profile['source_sha256'], self::historicalIdentityDataFingerprint($after))
                    || $ledgerAfter !== $ledgerBefore) {
                    throw new \RuntimeException('UC011_DATA_POSTFLIGHT_MISMATCH');
                }
                if (!$db->commit()) throw new \RuntimeException('UC011_DATA_COMMIT_OUTCOME_REQUIRES_REVIEW');
                return ['format'=>'PRISMA_UC011_EXISTING_IDENTITY_DATA_RESULT_V1',
                    'status'=>$inserted === 0 ? 'ALREADY_PRESENT' : 'APPLIED_DATA_ONLY',
                    'schema'=>$target['schema'], 'server_uuid'=>$target['server_uuid'],
                    'source_count'=>$profile['source_count'], 'source_sha256'=>$profile['source_sha256'],
                    'claims_before'=>count($before), 'inserted_rows'=>$inserted, 'claims_after'=>count($after),
                    'data_committed'=>true, 'canonical_ledger_written'=>false,
                    'ddl_executed'=>0, 'invoice_writes'=>0, 'payment_writes'=>0,
                    'uc011_readiness_assessed'=>false, 'global_migration_complete'=>false];
            } catch (\Throwable $e) {
                if ($db->inTransaction() && !$db->rollBack()) {
                    throw new \RuntimeException('UC011_DATA_ROLLBACK_OUTCOME_REQUIRES_REVIEW', 0, $e);
                }
                throw $e;
            }
        });
    }

    /**
     * Reconcile one already-complete identity migration. No schema/business SQL.
     * A review is read-only by default. Apply requires an approved, SHA-bound
     * exception to ordered registration; preparation alone never grants it.
     */
    public function reconcileCompletedHistoricalIdentity(\PDO $db, array $profile,
        string $confirmation = '', ?array $approval = null): array
    {
        $apply = $confirmation !== '';
        $guard = new HistoricalInvoiceIdentityReconciliationGuard($this->databaseDir);
        $guard->assertProfile($profile);
        if ($apply) $guard->assertApproval($profile, $confirmation, $approval);
        if ($this->devTransitionAuthority !== null || $db->inTransaction()
            || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw new \RuntimeException('UC011_RECONCILIATION_DEDICATED_SESSION_REQUIRED');
        }
        $target = $this->structureTarget($db, $profile['schema'], $profile['server_uuid']);
        return $this->withMigrationLock($db, function () use ($db, $profile, $guard, $target, $apply): array {
            if ($db->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE') === false
                || !$db->beginTransaction()) {
                throw new \RuntimeException('UC011_RECONCILIATION_TRANSACTION_UNAVAILABLE');
            }
            try {
                // Range/row and metadata locks cover the complete identity and
                // lineage proof through its sole possible ledger INSERT.
                $source = MigrationReadOnlyPdo::rows($db,
                    "SELECT fr.SOURCE_TYPE,fr.SOURCE_ID,fr.UUID_FACTURA,f.IDEMPOTENCY_KEY
                     FROM fact_rels fr LEFT JOIN factura f ON f.UUID_FACTURA=fr.UUID_FACTURA
                     WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES' ORDER BY fr.SOURCE_ID FOR UPDATE");
                MigrationReadOnlyPdo::rows($db,
                    'SELECT UUID_FACTURA FROM factura_linia ORDER BY UUID_FACTURA FOR UPDATE');
                MigrationReadOnlyPdo::rows($db,
                    'SELECT UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
                     ORDER BY UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA FOR UPDATE');
                $claims = MigrationReadOnlyPdo::rows($db,
                    'SELECT SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY
                     FROM historical_invoice_legacy_coverage ORDER BY SOURCE_ID FOR UPDATE');
                $before = MigrationReadOnlyPdo::rows($db,
                    'SELECT MIGRATION_FILE,SHA256,APPLIED_AT FROM sif_schema_migration ORDER BY MIGRATION_FILE FOR UPDATE');
                if (count($source) !== $profile['source_count'] || count($claims) !== $profile['source_count']
                    || !hash_equals($profile['source_sha256'], self::historicalIdentityDataFingerprint($source))
                    || !hash_equals($profile['source_sha256'], self::historicalIdentityDataFingerprint($claims))) {
                    throw new \RuntimeException('UC011_RECONCILIATION_IDENTITY_SET_CHANGED');
                }
                $canonical = $this->sourceInventory($this->files());
                if ($canonical !== $profile['canonical_files_sha256']) {
                    throw new \RuntimeException('UC011_RECONCILIATION_CANONICAL_SOURCES_CHANGED');
                }
                // Reuse the canonical full ledger physical/seed/trigger checks.
                $this->structureLedger($db, $canonical);
                $already = $guard->assertLedger($before, $profile);
                $file = $this->databaseDir.'/migrations/'.HistoricalInvoiceIdentityMigrationRecoveryGuard::MIGRATION;
                $identity = new HistoricalInvoiceIdentityMigrationRecoveryGuard();
                $identity->assertAfter($db, $file);
                if ($identity->executionSql($db, $file) !== 'DO 0') {
                    throw new \RuntimeException('UC011_RECONCILIATION_NOT_COMPLETE');
                }
                $inspection = (new \Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
                $guard->assertPreflight($inspection, $already);
                $inserted = 0;
                if ($apply && !$already) {
                    $record = $db->prepare('INSERT INTO sif_schema_migration (MIGRATION_FILE, SHA256) VALUES (?, ?)');
                    if (!$record instanceof \PDOStatement) throw new \RuntimeException('CANONICAL_MIGRATION_RECORD_UNAVAILABLE');
                    $this->recordCanonicalMigration($record,
                        HistoricalInvoiceIdentityMigrationRecoveryGuard::MIGRATION, $file,
                        HistoricalInvoiceIdentityMigrationRecoveryGuard::SOURCE_SHA256);
                    if ($record->rowCount() !== 1) throw new \RuntimeException('UC011_RECONCILIATION_LEDGER_WRITE_COUNT');
                    $inserted = 1;
                }
                $after = MigrationReadOnlyPdo::rows($db,
                    'SELECT MIGRATION_FILE,SHA256,APPLIED_AT FROM sif_schema_migration ORDER BY MIGRATION_FILE FOR UPDATE');
                $guard->assertLedger($after, $profile);
                if (count($after) !== count($before) + $inserted
                    || ($inserted === 0 && $after !== $before)) {
                    throw new \RuntimeException('UC011_RECONCILIATION_LEDGER_POSTFLIGHT_CHANGED');
                }
                $identity->assertAfter($db, $file);
                $final = (new \Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
                $guard->assertPreflight($final, $already || $inserted === 1);
                $guard->assertProfile($profile); // Source bytes rechecked before COMMIT.
                $result = ['format'=>'PRISMA_UC011_IDENTITY_RECONCILIATION_RESULT_V1',
                    'status'=>$apply ? ($already ? 'ALREADY_REGISTERED_AND_VERIFIED' : 'RECONCILED_COMPLETE_IDENTITY')
                        : 'VERIFIED_COMPLETE_IDENTITY_REVIEW_ONLY',
                    'schema'=>$target['schema'], 'server_uuid'=>$target['server_uuid'],
                    'profile_sha256'=>$guard->profileDigest($profile),
                    'claims_verified'=>count($claims), 'source_sha256'=>$profile['source_sha256'],
                    'ledger_before'=>count($before), 'ledger_after'=>count($after),
                    'newly_registered'=>$inserted, 'canonical_ledger_written'=>$inserted === 1,
                    'migration_file'=>HistoricalInvoiceIdentityMigrationRecoveryGuard::MIGRATION,
                    'read_only'=>!$apply, 'ddl_executed'=>0, 'business_dml_executed'=>0,
                    'invoice_writes'=>0, 'payment_writes'=>0, 'global_migration_complete'=>false,
                    'remaining_canonical_migrations'=>count($canonical)-count($after),
                    'uc011_identity_ready'=>\Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($final),
                    'application_authorized'=>$apply];
                if ($apply) {
                    if (!$db->commit()) throw new \RuntimeException('UC011_RECONCILIATION_COMMIT_OUTCOME_REQUIRES_REVIEW');
                } elseif (!$db->rollBack()) {
                    throw new \RuntimeException('UC011_RECONCILIATION_REVIEW_ROLLBACK_FAILED');
                }
                return $result;
            } catch (\Throwable $e) {
                if ($db->inTransaction() && !$db->rollBack()) {
                    throw new \RuntimeException('UC011_RECONCILIATION_ROLLBACK_OUTCOME_REQUIRES_REVIEW', 0, $e);
                }
                throw $e;
            }
        });
    }

    /** Cross-language digest: compact JSON arrays of four literal strings + LF. */
    private static function historicalIdentityDataFingerprint(array $rows): string
    {
        $hash = hash_init('sha256');
        $previous = 0;
        foreach ($rows as $row) {
            $id = $row['SOURCE_ID'] ?? null;
            if ((!is_int($id) && !is_string($id)) || preg_match('/^[1-9][0-9]*$/D', (string)$id) !== 1
                || strlen((string)$id) > 10 || (int)$id > 2147483647 || (int)$id <= $previous
                || ($row['SOURCE_TYPE'] ?? null) !== 'HISTORIC_WEB_FACTURES'
                || !is_string($row['UUID_FACTURA'] ?? null)
                || preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $row['UUID_FACTURA']) !== 1
                || !is_string($row['IDEMPOTENCY_KEY'] ?? null) || $row['IDEMPOTENCY_KEY'] === ''
                || strlen($row['IDEMPOTENCY_KEY']) > 100) {
                throw new \RuntimeException('UC011_DATA_IDENTITY_REPRESENTATION_CHANGED');
            }
            $previous = (int)$id;
            hash_update($hash, json_encode([$row['SOURCE_TYPE'], (string)$id, $row['UUID_FACTURA'],
                $row['IDEMPOTENCY_KEY']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        }
        return hash_final($hash);
    }

    private function withMigrationLock(\PDO $db, callable $operation): array
    {
        // The advisory lock is scoped to one MySQL schema, not to an
        // application worker or deployment process.
        $database = trim((string) $db->query('SELECT DATABASE()')->fetchColumn());
        if ($database === '') {
            throw new \RuntimeException('Migration requires an explicitly selected MySQL schema.');
        }

        $lockName = 'sif:schema-migrate:' . substr(hash('sha256', $database), 0, 32);
        $acquire = $db->prepare('SELECT GET_LOCK(?, 0)');
        $acquire->execute([$lockName]);
        if ((int) $acquire->fetchColumn() !== 1) {
            throw new \RuntimeException('Another migration is running on this MySQL schema.');
        }

        try {
            return $operation();
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
            // MySQL session locks, rather than DDL transactions, serialize
            // migration runners; they do not roll back a failed DDL file.
        }
    }

    private function migrateLocked(\PDO $db): array
    {
        $db->exec('CREATE TABLE IF NOT EXISTS sif_schema_migration (
            MIGRATION_FILE VARCHAR(255) NOT NULL PRIMARY KEY,
            SHA256 CHAR(64) NOT NULL,
            APPLIED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $applied = $db->query('SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $files = $this->files();
        // Validate the entire ledger before running any pending DDL.
        $this->validateAppliedMigrations($applied, $files);
        $tablesBefore = $db->query(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
        )->fetchAll(\PDO::FETCH_COLUMN);
        if (in_array('sif_seed_migration', $tablesBefore, true)) {
            $this->validateSeedLedger($db);
        }

        $record = $db->prepare('INSERT INTO sif_schema_migration (MIGRATION_FILE, SHA256) VALUES (?, ?)');
        $messages = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (isset($applied[$name])) {
                if (SifUnregisteredDashboardSchemaGuard::supports($name)) {
                    (new SifUnregisteredDashboardSchemaGuard())->assertRegisteredOrdinary($db, $file);
                } elseif (Uc090ReviewerActionCapacityMigrationGuard::supports($name)) {
                    (new Uc090ReviewerActionCapacityMigrationGuard())->assertRegisteredOrdinary($db, $file);
                } elseif (SifBaselineCheckReconciliationGuard::supports($name)) {
                    (new SifBaselineCheckReconciliationGuard())->assertAfter($db, $file);
                } elseif ($name===self::COEXISTENCE_HOLD_MIGRATION) {
                    (new HistoricalInvoiceCoexistenceHoldMigrationGuard($this->databaseDir))->assertRegisteredOrdinary($db, $file);
                }
                $messages[] = "Skipped {$name} (already applied)";
                continue;
            }
            // Reject known unsafe legacy UC-010 states before any irreversible DDL.
            // This read-only guard cannot make MySQL multi-statement DDL atomic.
            (new Uc010MigrationSafetyGuard())->assertBefore($db, $name);
            // UC-011 is an exceptional backfill: a successful DDL is not
            // evidence that the previous legacy identity relations were sound.
            // Fail BEFORE CREATE TABLE/INSERT so a partial DDL cannot occur
            // while known duplicates or unbound historical invoices exist.
            if ($name === '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql') {
                $uc011 = (new \Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight())
                    ->inspect($db);
                if ($uc011['ready_for_schema_migration'] !== true) {
                    throw new \RuntimeException(
                        'UC-011 legacy identity migration blocked by read-only preflight: '
                        . $uc011['schema_state']
                        . ', blocking groups: ' . $uc011['blocking_count']
                    );
                }
            }
            // MySQL DDL commits implicitly: never mark a partially failed file as applied.
            if (WebInvoiceRelationOutboxMigrationGuard::handles($name)) {
                (new WebInvoiceRelationOutboxMigrationGuard())->assertBefore($db, $name);
            }
            // The immutable fund-scope ALTER must inherit the parent invoice
            // UUID collation, rather than a divergent legacy table default.
            // The guard validates before/after; only this runner records SHA.
            if ($name === UsocFundScopeMigrationGuard::MIGRATION) {
                $fundScope = new UsocFundScopeMigrationGuard();
                $db->exec($fundScope->executionSql($db, $file));
                $fundScope->assertAfter($db);
            } elseif (SifUnregisteredDashboardSchemaGuard::supports($name)) {
                // One instance retains the qualified table/CHECK progress
                // through a partial CREATE/ADD and its final postflight.
                $dashboard = new SifUnregisteredDashboardSchemaGuard();
                foreach ($dashboard->ordinaryExecutionStatements($db, $file) as $statement) {
                    $remaining = $dashboard->ordinaryExecutionStatements($db, $file);
                    if (($remaining[0] ?? null) !== $statement) throw new \RuntimeException('DASHBOARD_ORDINARY_FRAGMENT_STATE_CHANGED');
                    if ($db->exec($statement) === false) throw new \RuntimeException('DASHBOARD_ORDINARY_DDL_FAILED');
                    $dashboard->ordinaryExecutionStatements($db, $file);
                }
                $dashboard->assertAfterOrdinary($db, $file);
            } elseif (Uc090ReviewerActionCapacityMigrationGuard::supports($name)) {
                $capacity = new Uc090ReviewerActionCapacityMigrationGuard();
                foreach ($capacity->ordinaryExecutionStatements($db, $file) as $statement) {
                    $remaining = $capacity->ordinaryExecutionStatements($db, $file);
                    if (($remaining[0] ?? null) !== $statement) throw new \RuntimeException('UC090_CAPACITY_FRAGMENT_STATE_CHANGED');
                    if ($db->exec($statement) === false) throw new \RuntimeException('UC090_CAPACITY_DDL_FAILED');
                }
                $capacity->assertAfterOrdinary($db, $file);
            } elseif (SifBaselineCheckReconciliationGuard::supports($name)) {
                $baselineChecks = new SifBaselineCheckReconciliationGuard();
                foreach ($baselineChecks->executionStatements($db, $file) as $statement) {
                    $remaining = $baselineChecks->executionStatements($db, $file);
                    if (($remaining[0] ?? null) !== $statement) throw new \RuntimeException('BASELINE_RECONCILIATION_FRAGMENT_STATE_CHANGED');
                    if ($db->exec($statement) === false) throw new \RuntimeException('BASELINE_RECONCILIATION_DDL_FAILED');
                    $baselineChecks->inspect($db);
                }
                $baselineChecks->assertAfter($db, $file);
            } elseif ($name===self::COEXISTENCE_HOLD_MIGRATION) {
                $hold = new HistoricalInvoiceCoexistenceHoldMigrationGuard($this->databaseDir);
                foreach ($hold->executionStatements($db, $file) as $statement) {
                    $remaining = $hold->executionStatements($db, $file);
                    if (($remaining[0] ?? null) !== $statement) throw new \RuntimeException('COEXISTENCE_HOLD_FRAGMENT_STATE_CHANGED');
                    if ($db->exec($statement) === false) throw new \RuntimeException('COEXISTENCE_HOLD_DDL_FAILED');
                }
                $hold->assertAfter($db, $file);
            } else {
                $db->exec((string) file_get_contents($file));
            }
            if (WebInvoiceRelationOutboxMigrationGuard::handles($name)) {
                (new WebInvoiceRelationOutboxMigrationGuard())->assertAfter($db);
            }
            $this->recordCanonicalMigration($record, $name, $file);
            $messages[] = "Migrated {$name}";
        }
        $this->seed($db);
        return $messages;
    }

    /**
     * C43 successor stage only. The historical90 recovery remains a separate
     * procedure; every one of its148 canonical predecessors must already be
     * recorded. This route uses the same schema lock and ledger, without seeds.
     */
    public function planHistoricalCoexistenceHoldMigration(\PDO $db, string $expectedSchema,
        string $expectedServerUuid): array
    {
        $this->assertStructurePrefixRequest($expectedSchema,$expectedServerUuid,1);
        $guard = new HistoricalInvoiceCoexistenceHoldMigrationGuard($this->databaseDir);
        $canonical = $guard->canonicalFiles();
        $target = $this->structureTarget($db,$expectedSchema,$expectedServerUuid);
        $applied = $this->structureLedger($db,$canonical);
        $guard->ledger($db);
        $file = $this->databaseDir.'/migrations/'.HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION;
        $actions = $guard->executionStatements($db,$file);
        $binding = ['canonical_files_sha256'=>$canonical,'target'=>$target,
            'canonical_seed_files_excluded'=>$this->sourceInventory($this->seedFiles()),
            'selected_migration'=>HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION,
            'policy_sha256'=>\Prisma\Sif\Service\HistoricalInvoiceCoexistenceHold::POLICY_SHA256,
            'implementation_sha256'=>$this->sourceInventory([__FILE__,
                __DIR__.'/HistoricalInvoiceCoexistenceHoldMigrationGuard.php',
                __DIR__.'/DirectTriggerMetadataVisibility.php',__DIR__.'/MigrationReadOnlyPdo.php',
                dirname(__DIR__).'/Repository/CommercialOperationRepository.php',
                dirname(__DIR__).'/Service/HistoricalInvoiceCoexistenceHold.php'])];
        return ['format'=>'PRISMA_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA_PLAN_V1',
            'review_binding'=>$binding,'review_binding_sha256'=>$this->structureDigest($binding),
            'canonical_migration_count'=>149,'historical_pending_count'=>90,'current_pending_count'=>91,
            'selected_count'=>1,'already_registered'=>isset($applied[HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION]),
            'remaining_fragments'=>count($actions),'read_only'=>true,'seeds_executed'=>false,
            'hold_activation_performed'=>false,'application_allowed'=>false,'full_package_certified_complete'=>false];
    }

    public function migrateHistoricalCoexistenceHoldMigration(\PDO $db, string $expectedSchema,
        string $expectedServerUuid, array $reviewedPlan, string $confirmation, bool $writersQuiesced): array
    {
        $this->assertStructurePrefixRequest($expectedSchema,$expectedServerUuid,1);
        if ($confirmation!=='APPLY_REVIEWED_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA' || !$writersQuiesced)
            throw new \InvalidArgumentException('EXPLICIT_COEXISTENCE_HOLD_SCHEMA_REVIEW_AND_QUIESCENCE_REQUIRED');
        if ($db->inTransaction()) throw new \RuntimeException('COEXISTENCE_HOLD_SCHEMA_REQUIRES_DEDICATED_DDL_SESSION');
        return $this->withMigrationLock($db,function () use ($db,$expectedSchema,$expectedServerUuid,$reviewedPlan): array {
            $fresh=$this->planHistoricalCoexistenceHoldMigration($db,$expectedSchema,$expectedServerUuid);
            $this->assertCoexistenceHoldSchemaBinding($reviewedPlan,$fresh);
            $guard=new HistoricalInvoiceCoexistenceHoldMigrationGuard($this->databaseDir);
            $file=$this->databaseDir.'/migrations/'.HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION;
            foreach ($guard->executionStatements($db,$file) as $statement) {
                $this->assertCoexistenceHoldSchemaBinding($reviewedPlan,
                    $this->planHistoricalCoexistenceHoldMigration($db,$expectedSchema,$expectedServerUuid));
                $remaining=$guard->executionStatements($db,$file);
                if (($remaining[0]??null)!==$statement) throw new \RuntimeException('COEXISTENCE_HOLD_FRAGMENT_STATE_CHANGED');
                if ($db->exec($statement)===false) throw new \RuntimeException('COEXISTENCE_HOLD_DDL_FAILED');
            }
            $guard->assertAfter($db,$file);
            $this->assertCoexistenceHoldSchemaBinding($reviewedPlan,
                $this->planHistoricalCoexistenceHoldMigration($db,$expectedSchema,$expectedServerUuid));
            $applied=$guard->ledger($db);
            $registered=isset($applied[HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION]);
            if (!$registered) {
                $record=$db->prepare('INSERT INTO sif_schema_migration (MIGRATION_FILE, SHA256) VALUES (?, ?)');
                if (!$record instanceof \PDOStatement) throw new \RuntimeException('CANONICAL_MIGRATION_RECORD_UNAVAILABLE');
                $this->recordCanonicalMigration($record,HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION,
                    $file,HistoricalInvoiceCoexistenceHoldMigrationGuard::SOURCE_SHA256);
            }
            $guard->assertRegisteredOrdinary($db,$file);
            return ['format'=>'PRISMA_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA_RESULT_V1',
                'review_binding_sha256'=>$fresh['review_binding_sha256'],'canonical_migration_count'=>149,
                'selected_count'=>1,'newly_registered'=>$registered?0:1,'seeds_executed'=>false,'canonical_ledger_only'=>true,
                'hold_activation_performed'=>false,'application_allowed'=>false,'full_package_certified_complete'=>false];
        });
    }

    private function assertCoexistenceHoldSchemaBinding(array $reviewed,array $fresh): void
    {
        if (($reviewed['format']??null)!==$fresh['format'] || !is_array($reviewed['review_binding']??null)
            || ($reviewed['review_binding_sha256']??null)!==$this->structureDigest($reviewed['review_binding'])
            || $reviewed['review_binding']!==$fresh['review_binding']
            || $reviewed['review_binding_sha256']!==$fresh['review_binding_sha256'])
            throw new \RuntimeException('REVIEWED_COEXISTENCE_HOLD_SCHEMA_BINDING_CHANGED');
    }

    /**
     * SELECT-only review of an explicitly bounded prefix of the ORIGINAL plan.
     * Already applied prefix entries remain selected on replay: the window never
     * slides forward into a later migration. No seeds or ledger writes occur.
     */
    public function planStructurePrefix(\PDO $db, string $reviewedPlanPath, string $expectedPlanSha256,
        string $expectedSchema, string $expectedServerUuid, int $limit): array
    {
        $this->assertStructurePrefixRequest($expectedSchema, $expectedServerUuid, $limit);
        $this->devTransitionAuthority?->assertRequest($expectedSchema, $expectedServerUuid, $limit, $expectedPlanSha256);
        [$plan, $canonical, $recognizedSuccessors] = $this->structurePrefixInputs($reviewedPlanPath, $expectedPlanSha256, $limit);
        $target = $this->structureTarget($db, $expectedSchema, $expectedServerUuid);
        $sessionContract = $target['session_contract'];
        unset($target['session_contract']);
        $applied = $this->structureLedger($db, $canonical);
        $pendingNames = array_column($plan['files'], 'migration_file');
        $selected = array_slice($pendingNames, 0, $limit);
        $baseline = array_diff_key($canonical, array_flip($pendingNames));
        $this->assertHistoricalPrefixLedgerPosition($db, $applied, $canonical, $baseline, $selected);
        $binding = [
            'format' => 'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_BINDING_V1',
            'reviewed_plan_file_sha256' => $expectedPlanSha256,
            'target' => $target,
            'session_contract' => $sessionContract,
            'inherited_base_table_defaults' => $this->structureInheritedBaseTableDefaults($db, $selected),
            'canonical_files_sha256' => $canonical,
            'canonical_seed_files_excluded' => $this->sourceInventory($this->seedFiles()),
            'baseline_applied_sha256' => $baseline,
            'selected_files' => array_intersect_key($canonical, array_flip($selected)),
            'limit' => $limit,
            'trigger_transition_authorization' => $this->structureTransitionAuthorization($limit),
            'check_transition_authorization' => $limit < 38 ? null : [
                'decision'=>'EXEC-MIGRACIO-TRANSICIONS-CHECK-LAB-2026-10-30-20',
                'scope'=>'ISOLATED_MIGRATION_LAB_ONLY',
                'canonical_replacement_steps'=>array_values(array_filter([38,78,80,84,85,86,87], static fn(int $n):bool=>$n<=$limit)),
                'canonical_check_names'=>['chk_withdrawn_auth_state','chk_uc090_review_action'],
                'drop_table_or_data_allowed'=>false, 'real_environment_application_authorized'=>false],
            'implementation_sha256' => $this->sourceInventory([__FILE__,
                __DIR__.'/Uc010MigrationSafetyGuard.php', __DIR__.'/DirectTriggerMetadataVisibility.php',
                __DIR__.'/StructureMigrationPlan.php', __DIR__.'/StructureAdditivePrefixGuard.php',
                __DIR__.'/UsocValidationSerializationSchemaInspector.php',
                __DIR__.'/HistoricalInvoiceIdentityMigrationRecoveryGuard.php',
                __DIR__.'/HistoricalInvoiceIdentityReconciliationGuard.php',
                dirname(__DIR__).'/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
                __DIR__.'/Uc010GovernancePrefixRecoveryGuard.php',
                __DIR__.'/SifUnregisteredDashboardSchemaGuard.php',
                __DIR__.'/StructureCheckTransitionGuard.php', __DIR__.'/StructureIntermediatePrefixGuard.php',
                __DIR__.'/StructureRemainingPrefixGuard.php', __DIR__.'/StructureCanonicalCreateContract.php',
                __DIR__.'/UsocFundScopeMigrationGuard.php', __DIR__.'/WebInvoiceRelationOutboxMigrationGuard.php',
                __DIR__.'/structure-remaining-prefix-contracts.json',
                __DIR__.'/structure-intermediate-prefix-contracts.json',
                __DIR__.'/structure-canonical-parent-contracts.json',
                __DIR__.'/Uc090ReviewerActionCapacityMigrationGuard.php',
                __DIR__.'/SifBaselineCheckReconciliationGuard.php', __DIR__.'/SifBaselineCheckContractManifest.php',
                __DIR__.'/MigrationReadOnlyPdo.php', __DIR__.'/Uc010MigrationReadinessInspector.php',
                dirname(__DIR__).'/Repository/CommercialOperationRepository.php',
                dirname(__DIR__).'/Exception/SifException.php',
                __DIR__.'/sif-baseline-check-contracts.json']),
        ];
        if ($this->devTransitionAuthority !== null) {
            $binding['dev_transition_review'] = $this->devTransitionAuthority->descriptor();
            $binding['trigger_transition_authorization'] = $this->devTransitionAuthority->descriptor();
            if ($limit >= 38) $binding['check_transition_authorization'] = $this->devTransitionAuthority->descriptor();
            $binding['implementation_sha256'] += $this->sourceInventory([
                __DIR__.'/StructureDevTransitionAuthority.php',
                dirname(__DIR__,2).'/scripts/apply-structure-migration-prefix.php']);
        }
        $binding += $this->structureDashboardProfileBinding($db, $selected);
        if ($recognizedSuccessors!==[]) {
            $binding['recognized_separate_additive_successors']=$recognizedSuccessors;
        }
        if ($recognizedSuccessors!==[] || isset($canonical[HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION])) {
            $binding['implementation_sha256'] += $this->sourceInventory([
                __DIR__.'/HistoricalInvoiceCoexistenceHoldMigrationGuard.php']);
        }
        $baselineProgress=$this->structureBaselineProgress($db,$selected);
        if($baselineProgress!==null) {
            $binding['baseline90_check_floor']=$baselineProgress['check_count'];
            $binding['baseline90_check_names']=$baselineProgress['present_names'];
        }
        $files = [];
        foreach ($selected as $name) {
            $file = $this->databaseDir.'/migrations/'.$name;
            if (isset($applied[$name])) {
                $this->assertStructurePrefixAfter($db, $file, $selected);
                $sql = 'DO 0';
            } else {
                $sql = $this->structurePrefixSql($db, $file, $selected);
            }
            $files[] = ['migration_file' => $name, 'canonical_sha256' => $canonical[$name],
                'already_registered' => isset($applied[$name]),
                'prepared_sql_sha256' => hash('sha256', $sql),
                'recovery_action' => $sql === 'DO 0'
                    ? (SifUnregisteredDashboardSchemaGuard::supports($name)
                        ? 'QUALIFIED_DASHBOARD_NOOP_CHECKS_MAY_REMAIN_DEFERRED' : 'EXACT_COMPLETE_NO_DDL')
                    : (HistoricalInvoiceIdentityMigrationRecoveryGuard::supports($name)
                        ? 'QUALIFIED_TECHNICAL_IDENTITY_BACKFILL'
                        : (SifUnregisteredDashboardSchemaGuard::supports($name)
                            ? 'QUALIFIED_DASHBOARD_CLOSED_CREATION'
                            : (Uc010GovernancePrefixRecoveryGuard::supports($name)
                                ? 'QUALIFIED_EMPTY_GOVERNANCE_RECOVERY' : 'QUALIFIED_ADDITIVE_RECOVERY')))];
        }
        // Reading metadata is not execution authority. The immutable binding is
        // separate from volatile missing/exact object state, so an interrupted
        // ADD/CREATE may be resumed only through the guard's full proof.
        $reviewResult = ['format' => 'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1',
            'review_binding' => $binding, 'review_binding_sha256' => $this->structureDigest($binding),
            'files' => $files, 'selected_count' => count($selected),
            'remaining_selected_count' => count(array_diff($selected, array_keys($applied))),
            'remaining_unselected_count' => count(array_diff($pendingNames, $selected, array_keys($applied))),
            'read_only' => true, 'sql_writes_performed' => false, 'seeds_executed' => false,
            'application_allowed' => false, 'full_package_certified_complete' => false,
            'scope' => $this->structurePrefixScope($limit),
            'dashboard88_progress' => $this->structureDashboardProgress($db,$selected),
            'baseline90_progress' => $this->structureBaselineProgress($db,$selected),
            'writers_quiescence_is_operator_declaration_not_a_lock_proof' => true];
        if ($this->devTransitionAuthority !== null) {
            $reviewResult['scope'] = 'EXPLICIT_FINITE_DEV_SCHEMA_OBJECT_REVIEW';
            $reviewResult['permit_proposal'] = $this->devTransitionAuthority->proposal($reviewResult);
        }
        return $reviewResult;
    }

    /** Apply only the bound, contiguous prefix through the canonical ledger. */
    public function migrateStructurePrefix(\PDO $db, string $reviewedPlanPath, string $expectedPlanSha256,
        string $expectedSchema, string $expectedServerUuid, int $limit, array $reviewedPrefix,
        string $confirmation, bool $writersQuiesced): array
    {
        // Reject an unapproved target/limit before even acquiring the lock or
        // inspecting a PDO session. EXEC17 authorizes transitions in labs only.
        $this->assertStructurePrefixRequest($expectedSchema, $expectedServerUuid, $limit);
        $this->devTransitionAuthority?->assertRequest($expectedSchema, $expectedServerUuid, $limit, $expectedPlanSha256);
        $this->devTransitionAuthority?->assertExecution($reviewedPrefix);
        $requiredConfirmation = $this->devTransitionAuthority === null
            ? 'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX' : StructureDevTransitionAuthority::CONFIRMATION;
        if ($confirmation !== $requiredConfirmation || !$writersQuiesced) {
            throw new \InvalidArgumentException('EXPLICIT_STRUCTURE_PREFIX_CONFIRMATION_AND_QUIESCENCE_REQUIRED');
        }
        if ($db->inTransaction()) throw new \RuntimeException('STRUCTURE_PREFIX_REQUIRES_DEDICATED_DDL_SESSION');
        return $this->withMigrationLock($db, function () use ($db, $reviewedPlanPath, $expectedPlanSha256,
            $expectedSchema, $expectedServerUuid, $limit, $reviewedPrefix): array {
            $fresh = $this->planStructurePrefix($db, $reviewedPlanPath, $expectedPlanSha256,
                $expectedSchema, $expectedServerUuid, $limit);
            $binding = $fresh['review_binding'];
            $this->assertReviewedStructurePrefixBinding($reviewedPrefix, $fresh);
            $selected = array_keys($binding['selected_files']);
            // Only this locked, internally generated review can identify
            // already registered entries. They perform no irreversible work:
            // recheck each physical postcondition and the whole binding at the
            // end, instead of repeating all selected scans for every skip.
            $initiallyRegistered = array_column($fresh['files'], 'already_registered', 'migration_file');
            $maximumRemaining = $fresh['remaining_selected_count'];
            $minimumDashboardChecks = $fresh['dashboard88_progress']['check_count'] ?? null;
            $minimumBaselineChecks = $fresh['baseline90_progress']['check_count'] ?? null;
            $minimumBaselineNames = $fresh['baseline90_progress']['present_names'] ?? null;
            $record = null;
            $messages = [];
            foreach ($binding['selected_files'] as $name => $expectedHash) {
                $file = $this->databaseDir.'/migrations/'.$name;
                if (($initiallyRegistered[$name] ?? false) === true) {
                    $this->assertStructurePrefixAfter($db, $file, $selected);
                    $messages[] = "Skipped {$name} (already applied and physical contract rechecked)";
                    continue;
                }
                // The plan, all source files, implementation, identity and full
                // ledger are checked again before each irreversible file.
                $current = $this->planStructurePrefix($db, $reviewedPlanPath, $expectedPlanSha256,
                    $expectedSchema, $expectedServerUuid, $limit);
                if (!$this->structureBindingMatches($binding, $current['review_binding'], $current['dashboard88_progress'] ?? null, $current['baseline90_progress'] ?? null)) {
                    throw new \RuntimeException('STRUCTURE_PREFIX_INPUT_CHANGED_BEFORE_FILE');
                }
                $this->assertDashboardCheckProgress($current['dashboard88_progress'] ?? null, $minimumDashboardChecks);
                $this->assertBaselineCheckProgress($current['baseline90_progress'] ?? null, $minimumBaselineChecks, $minimumBaselineNames);
                $this->assertStructurePrefixProgress($current['remaining_selected_count'], $maximumRemaining);
                $applied = $this->structureLedger($db, $binding['canonical_files_sha256']);
                $this->assertHistoricalPrefixLedgerPosition($db, $applied, $binding['canonical_files_sha256'], $binding['baseline_applied_sha256'], $selected);
                $this->assertStructurePrefixProgress(count(array_diff($selected, array_keys($applied))), $maximumRemaining);
                if (isset($applied[$name])) {
                    $this->assertStructurePrefixAfter($db, $file, $selected);
                    $messages[] = "Skipped {$name} (already applied and physical contract rechecked)";
                    continue;
                }
                if ($record === null) {
                    $record = $db->prepare('INSERT INTO sif_schema_migration (MIGRATION_FILE, SHA256) VALUES (?, ?)');
                    if (!$record instanceof \PDOStatement) throw new \RuntimeException('CANONICAL_MIGRATION_RECORD_UNAVAILABLE');
                }
                $sql = $this->structurePrefixSql($db, $file, $selected);
                $fragmentGuard = $this->structureFragmentGuard($name);
                if ($limit > 14 && $fragmentGuard !== null) {
                    $statements = $fragmentGuard->executionStatements($db, $file, $selected);
                    foreach ($statements as $statement) {
                        // Each closed chunk is one canonical CREATE or one
                        // exact predecessor DROP+CREATE pair. The pair is not
                        // atomic; an interrupted absence remains review-only.
                        $beforeChunk = $this->planStructurePrefix($db, $reviewedPlanPath,
                            $expectedPlanSha256, $expectedSchema, $expectedServerUuid, $limit);
                        if (!$this->structureBindingMatches($binding, $beforeChunk['review_binding'], $beforeChunk['dashboard88_progress'] ?? null, $beforeChunk['baseline90_progress'] ?? null)) {
                            throw new \RuntimeException('STRUCTURE_PREFIX_INPUT_CHANGED_BEFORE_FRAGMENT');
                        }
                        $this->assertDashboardCheckProgress($beforeChunk['dashboard88_progress'] ?? null, $minimumDashboardChecks);
                        $this->assertBaselineCheckProgress($beforeChunk['baseline90_progress'] ?? null, $minimumBaselineChecks, $minimumBaselineNames);
                $this->assertStructurePrefixProgress($beforeChunk['remaining_selected_count'], $maximumRemaining);
                        $remaining = $fragmentGuard->executionStatements($db, $file, $selected);
                        if (($remaining[0] ?? null) !== $statement) {
                            throw new \RuntimeException('STRUCTURE_PREFIX_FRAGMENT_STATE_CHANGED');
                        }
                        $this->devTransitionAuthority?->assertStatement($name, $statement);
                        if ($db->exec($statement) === false) throw new \RuntimeException('STRUCTURE_PREFIX_DDL_EXECUTION_FAILED');
                        $afterChunk = $this->planStructurePrefix($db, $reviewedPlanPath,
                            $expectedPlanSha256, $expectedSchema, $expectedServerUuid, $limit);
                        if (!$this->structureBindingMatches($binding, $afterChunk['review_binding'], $afterChunk['dashboard88_progress'] ?? null, $afterChunk['baseline90_progress'] ?? null)) {
                            throw new \RuntimeException('STRUCTURE_PREFIX_INPUT_CHANGED_AFTER_FRAGMENT');
                        }
                        $this->assertDashboardCheckProgress($afterChunk['dashboard88_progress'] ?? null, $minimumDashboardChecks);
                        $this->assertBaselineCheckProgress($afterChunk['baseline90_progress'] ?? null, $minimumBaselineChecks, $minimumBaselineNames);
                $this->assertStructurePrefixProgress($afterChunk['remaining_selected_count'], $maximumRemaining);
                    }
                } else {
                    $this->devTransitionAuthority?->assertStatement($name, $sql);
                    if ($db->exec($sql) === false) throw new \RuntimeException('STRUCTURE_PREFIX_DDL_EXECUTION_FAILED');
                }
                $this->assertStructurePrefixAfter($db, $file, $selected);
                // A source or identity change after DDL must never enter the
                // ledger. DDL may already be committed; retain for re-review.
                $after = $this->planStructurePrefix($db, $reviewedPlanPath, $expectedPlanSha256,
                    $expectedSchema, $expectedServerUuid, $limit);
                if (!$this->structureBindingMatches($binding, $after['review_binding'], $after['dashboard88_progress'] ?? null, $after['baseline90_progress'] ?? null)) {
                    throw new \RuntimeException('STRUCTURE_PREFIX_INPUT_CHANGED_AFTER_DDL');
                }
                $this->assertDashboardCheckProgress($after['dashboard88_progress'] ?? null, $minimumDashboardChecks);
                $this->assertBaselineCheckProgress($after['baseline90_progress'] ?? null, $minimumBaselineChecks, $minimumBaselineNames);
                $this->assertStructurePrefixProgress($after['remaining_selected_count'], $maximumRemaining);
                $this->recordCanonicalMigration($record, $name, $file, $expectedHash);
                --$maximumRemaining;
                $kind = HistoricalInvoiceIdentityMigrationRecoveryGuard::supports($name)
                    ? 'qualified technical identity backfill'
                    : (SifUnregisteredDashboardSchemaGuard::supports($name)
                        ? 'qualified dashboard structure recovery'
                        : (Uc010GovernancePrefixRecoveryGuard::supports($name)
                            ? 'qualified empty governance recovery' : 'qualified additive recovery'));
                $messages[] = "Migrated {$name} ({$kind})";
            }
            $postflight = $this->planStructurePrefix($db, $reviewedPlanPath, $expectedPlanSha256,
                $expectedSchema, $expectedServerUuid, $limit);
            if (!$this->structureBindingMatches($binding, $postflight['review_binding'], $postflight['dashboard88_progress'] ?? null, $postflight['baseline90_progress'] ?? null)) {
                throw new \RuntimeException('STRUCTURE_PREFIX_INPUT_CHANGED_AFTER_POSTFLIGHT');
            }
            $this->assertDashboardCheckProgress($postflight['dashboard88_progress'] ?? null, $minimumDashboardChecks);
            $this->assertBaselineCheckProgress($postflight['baseline90_progress'] ?? null, $minimumBaselineChecks, $minimumBaselineNames);
            if ($postflight['remaining_selected_count'] !== 0) {
                throw new \RuntimeException('STRUCTURE_PREFIX_POSTFLIGHT_INCOMPLETE');
            }
            return ['format' => 'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_RESULT_V1',
                'messages' => $messages, 'review_binding_sha256' => $fresh['review_binding_sha256'],
                'selected_count' => count($messages),
                'newly_registered' => count(array_filter($messages, static fn (string $m): bool => str_starts_with($m, 'Migrated '))),
                'remaining_selected_count' => $postflight['remaining_selected_count'],
                'remaining_unselected_count' => $postflight['remaining_unselected_count'],
                'seeds_executed' => false, 'canonical_ledger_only' => true,
                'application_allowed' => false, 'full_package_certified_complete' => false,
                'scope' => $this->structurePrefixScope($limit)]
                + ($this->devTransitionAuthority === null ? [] : [
                    'dev_transition_scope' => 'EXPLICIT_FINITE_DEV_SCHEMA_OBJECT_EXECUTION',
                    'approved_dev_transition_permit_digest' => $this->devTransitionAuthority->permitSha256()]);
        });
    }

    /** Each returned chunk is qualified by the owning existing/full-file adapter. */
    private function structureGuard(string $class): object
    {
        return in_array($class, [Uc010MigrationSafetyGuard::class, Uc010GovernancePrefixRecoveryGuard::class,
            StructureAdditivePrefixGuard::class, StructureCheckTransitionGuard::class,
            StructureRemainingPrefixGuard::class, Uc090ReviewerActionCapacityMigrationGuard::class], true)
            ? new $class($this->devTransitionAuthority) : new $class();
    }

    private function structureFragmentGuard(string $name): ?object
    {
        foreach ([Uc010GovernancePrefixRecoveryGuard::class, SifUnregisteredDashboardSchemaGuard::class,
            StructureRemainingPrefixGuard::class, StructureCheckTransitionGuard::class,
            StructureIntermediatePrefixGuard::class, SifBaselineCheckReconciliationGuard::class] as $class) {
            if ($class::supports($name)) return $this->structureGuard($class);
        }
        return null;
    }

    private function assertStructurePrefixRequest(string $schema, string $uuid, int $limit): void
    {
        if ($limit < 1 || $limit > count(self::STRUCTURE_PREFIX_NAMES)) {
            throw new \InvalidArgumentException('STRUCTURE_PREFIX_LIMIT_UNSUPPORTED');
        }
        if ($limit > 14 && preg_match('/^migration_lab_[A-Za-z0-9_]+$/D', $schema) !== 1
            && $this->devTransitionAuthority?->permitsSchema($schema) !== true) {
            throw new \InvalidArgumentException('STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB');
        }
        if (($schema !== 'sif_dev' && preg_match('/^migration_lab_[A-Za-z0-9_]+$/D', $schema) !== 1)
            || preg_match('/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$/D', $uuid) !== 1) {
            throw new \InvalidArgumentException('EXPLICIT_NONPRODUCTION_STRUCTURE_TARGET_REQUIRED');
        }
    }

    /** A contiguous, SHA-qualified selected ledger may advance, never regress. */
    private function assertStructurePrefixProgress(int $remaining, int &$maximumRemaining): void
    {
        if ($remaining < 0 || $remaining > $maximumRemaining) {
            throw new \RuntimeException('STRUCTURE_PREFIX_LEDGER_PROGRESS_REGRESSED');
        }
        $maximumRemaining = $remaining;
    }

    private function structurePrefixScope(int $limit): string
    {
        return $limit > 89 ? 'FIRST_NINETY_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX'
            : ($limit > 37 ? 'FIRST_EIGHTY_NINE_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX'
            : ($limit > 26 ? 'FIRST_THIRTY_SEVEN_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX'
            : ($limit > 20 ? 'FIRST_TWENTY_SIX_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX'
            : ($limit > 14 ? 'FIRST_TWENTY_LAB_ONLY_EMPTY_GOVERNANCE_TRANSITIONS'
                : 'FIRST_FOURTEEN_QUALIFIED_PREFIX_EMPTY_GOVERNANCE'))));
    }

    private function structureTransitionAuthorization(int $limit): ?array
    {
        if ($limit <= 14) return null;
        return [
            'decision' => 'EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17',
            'scope' => 'ISOLATED_MIGRATION_LAB_ONLY',
            'canonical_replacement_steps' => [15, 16, 18],
            'canonical_trigger_names' => [
                'trg_sif_version_validate_insert', 'trg_sif_version_validate_update',
                'trg_sif_declaration_validate_insert', 'trg_sif_version_activation_validate_insert',
                'trg_sif_version_state_validate_pointer'],
            'drop_check_table_or_data_allowed' => false,
            'missing_registered_predecessor_auto_resume' => false,
            'real_environment_application_authorized' => false,
        ];
    }

    private function structurePrefixInputs(string $path, string $expectedHash, int $limit): array
    {
        if ($limit < 1 || $limit > count(self::STRUCTURE_PREFIX_NAMES)) throw new \InvalidArgumentException('STRUCTURE_PREFIX_LIMIT_UNSUPPORTED');
        if (is_link($path) || !is_file($path) || filesize($path) > 4 * 1024 * 1024
            || preg_match('/^[a-f0-9]{64}$/D', $expectedHash) !== 1) {
            throw new \InvalidArgumentException('EXPLICIT_REVIEWED_STRUCTURE_PLAN_REQUIRED');
        }
        $bytes = file_get_contents($path);
        if (!is_string($bytes) || !hash_equals($expectedHash, hash('sha256', $bytes))) {
            throw new \RuntimeException('REVIEWED_STRUCTURE_PLAN_CONTENT_CHANGED');
        }
        $plan = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($plan)) throw new \InvalidArgumentException('INVALID_REVIEWED_STRUCTURE_PLAN');
        $review = (new StructureMigrationPlan($this))->fromReviewedPlan($plan);
        $names = array_column($plan['files'], 'migration_file');
        if (array_slice($names, 0, count(self::STRUCTURE_PREFIX_NAMES)) !== self::STRUCTURE_PREFIX_NAMES) {
            throw new \RuntimeException('REVIEWED_STRUCTURE_PLAN_INITIAL_PREFIX_UNSUPPORTED');
        }
        foreach (array_slice($names, 0, $limit) as $name) {
            if (!Uc010MigrationSafetyGuard::supportsFirstBlockRecovery($name)
                && !StructureAdditivePrefixGuard::supports($name)
                && !HistoricalInvoiceIdentityMigrationRecoveryGuard::supports($name)
                && !Uc010GovernancePrefixRecoveryGuard::supports($name)
                && !SifUnregisteredDashboardSchemaGuard::supports($name)
                && !StructureCheckTransitionGuard::supports($name)
                && !StructureRemainingPrefixGuard::supports($name)
                && !Uc090ReviewerActionCapacityMigrationGuard::supports($name)
                && !SifBaselineCheckReconciliationGuard::supports($name)) {
                throw new \RuntimeException('STRUCTURE_PREFIX_FILE_NOT_QUALIFIED');
            }
        }
        $canonical = $this->sourceInventory($this->files());
        $recognizedSuccessors=$review['recognized_separate_additive_successors']??[];
        foreach ($recognizedSuccessors as $name=>$hash) {
            if (($canonical[$name]??null)!==$hash) throw new \RuntimeException('C43_SUCCESSOR_SOURCE_CHANGED');
            unset($canonical[$name]);
        }
        if ($canonical !== $review['canonical_files_sha256']) throw new \RuntimeException('CANONICAL_STRUCTURE_INVENTORY_CHANGED');
        return [$plan, $canonical, $recognizedSuccessors];
    }

    /** Each adapter proves an exact-source, full-file contract; no unqualified SQL fallback. */
    private function structurePrefixSql(\PDO $db, string $file, array $selected): string
    {
        $this->assertStructurePrefixContext($file, $selected);
        if (Uc010MigrationSafetyGuard::supportsFirstBlockRecovery(basename($file))) {
            return (new Uc010MigrationSafetyGuard($this->devTransitionAuthority))->firstBlockRecoverySql($db, $file, $selected);
        }
        if (StructureAdditivePrefixGuard::supports(basename($file))) {
            return (new StructureAdditivePrefixGuard($this->devTransitionAuthority))->executionSql($db, $file, $selected);
        }
        if (HistoricalInvoiceIdentityMigrationRecoveryGuard::supports(basename($file))) {
            return (new HistoricalInvoiceIdentityMigrationRecoveryGuard())->executionSql($db, $file);
        }
        if (Uc010GovernancePrefixRecoveryGuard::supports(basename($file))) {
            return (new Uc010GovernancePrefixRecoveryGuard($this->devTransitionAuthority))->executionSql($db, $file, $selected);
        }
        if (SifUnregisteredDashboardSchemaGuard::supports(basename($file))) {
            return (new SifUnregisteredDashboardSchemaGuard())->executionSql($db, $file, $selected);
        }
        foreach ([StructureRemainingPrefixGuard::class, StructureCheckTransitionGuard::class,
            Uc090ReviewerActionCapacityMigrationGuard::class, SifBaselineCheckReconciliationGuard::class] as $class) {
            if ($class::supports(basename($file))) return $this->structureGuard($class)->executionSql($db, $file, $selected);
        }
        throw new \RuntimeException('STRUCTURE_PREFIX_FILE_NOT_QUALIFIED');
    }

    private function assertStructurePrefixAfter(\PDO $db, string $file, array $selected): void
    {
        $this->assertStructurePrefixContext($file, $selected);
        if (Uc010MigrationSafetyGuard::supportsFirstBlockRecovery(basename($file))) {
            (new Uc010MigrationSafetyGuard($this->devTransitionAuthority))->assertAfterFirstBlockRecovery($db, $file, $selected);
            return;
        }
        if (StructureAdditivePrefixGuard::supports(basename($file))) {
            (new StructureAdditivePrefixGuard($this->devTransitionAuthority))->assertAfter($db, $file, $selected);
            return;
        }
        if (HistoricalInvoiceIdentityMigrationRecoveryGuard::supports(basename($file))) {
            (new HistoricalInvoiceIdentityMigrationRecoveryGuard())->assertAfter($db, $file);
            return;
        }
        if (Uc010GovernancePrefixRecoveryGuard::supports(basename($file))) {
            (new Uc010GovernancePrefixRecoveryGuard($this->devTransitionAuthority))->assertAfter($db, $file, $selected);
            return;
        }
        if (SifUnregisteredDashboardSchemaGuard::supports(basename($file))) {
            (new SifUnregisteredDashboardSchemaGuard())->assertAfter($db, $file, $selected);
            return;
        }
        foreach ([StructureRemainingPrefixGuard::class, StructureCheckTransitionGuard::class,
            Uc090ReviewerActionCapacityMigrationGuard::class, SifBaselineCheckReconciliationGuard::class] as $class) {
            if ($class::supports(basename($file))) {
                $this->structureGuard($class)->assertAfter($db, $file, $selected);
                return;
            }
        }
        throw new \RuntimeException('STRUCTURE_PREFIX_FILE_NOT_QUALIFIED');
    }

    /** Context is always the original contiguous selection, never a trigger allowlist. */
    private function assertStructurePrefixContext(string $file, array $selected): void
    {
        if (!array_is_list($selected) || $selected === []
            || count($selected) > count(self::STRUCTURE_PREFIX_NAMES)
            || $selected !== array_slice(self::STRUCTURE_PREFIX_NAMES, 0, count($selected))
            || !in_array(basename($file), $selected, true)) {
            throw new \RuntimeException('STRUCTURE_PREFIX_CONTEXT_NOT_FROM_SELECTED_ORIGINAL_PREFIX');
        }
    }

    private function assertReviewedStructurePrefixBinding(array $reviewed, array $fresh): void
    {
        if (($reviewed['format'] ?? null) !== $fresh['format']
            || !is_array($reviewed['review_binding'] ?? null)
            || ($reviewed['review_binding_sha256'] ?? null) !== $this->structureDigest($reviewed['review_binding'])
            || !$this->structureBindingMatches($reviewed['review_binding'], $fresh['review_binding'], $fresh['dashboard88_progress'] ?? null, $fresh['baseline90_progress'] ?? null)) {
            throw new \RuntimeException('REVIEWED_STRUCTURE_PREFIX_BINDING_CHANGED');
        }
    }

    /** Closed ADD progress may advance reviewed floors; known CHECKs never regress. */
    private function structureBindingMatches(array $expected,array $actual,?array $progress,?array $baselineProgress=null): bool
    {
        $oldBaseline=$expected['baseline90_check_floor']??null;$newBaseline=$actual['baseline90_check_floor']??null;
        $oldNames=$expected['baseline90_check_names']??null;$newNames=$actual['baseline90_check_names']??null;
        if(array_key_exists('baseline90_check_floor',$expected)||array_key_exists('baseline90_check_floor',$actual)) {
            if(!is_int($oldBaseline)||!is_int($newBaseline)||$oldBaseline<0||$oldBaseline>53||$newBaseline<0||$newBaseline>53
                ||$newBaseline<$oldBaseline||($baselineProgress['check_count']??null)!==$newBaseline
                ||!$this->baselineCheckNames($oldNames,$oldBaseline)||!$this->baselineCheckNames($newNames,$newBaseline)
                ||($baselineProgress['present_names']??null)!==$newNames||array_diff($oldNames,$newNames)!==[]
                ||($expected['selected_files'][SifBaselineCheckReconciliationGuard::MIGRATION]??null)!==SifBaselineCheckReconciliationGuard::SOURCE_SHA256) return false;
            $actual['baseline90_check_floor']=$oldBaseline;
            $actual['baseline90_check_names']=$oldNames;
        } elseif($baselineProgress!==null||$oldNames!==null||$newNames!==null) return false;
        $oldFloor=$expected['dashboard88_check_floor']??null;
        $newFloor=$actual['dashboard88_check_floor']??null;
        if(array_key_exists('dashboard88_check_floor',$expected)||array_key_exists('dashboard88_check_floor',$actual)) {
            if(!is_int($oldFloor)||!is_int($newFloor)||$oldFloor<0||$oldFloor>8||$newFloor<0||$newFloor>8
                || ($progress['check_count']??null)!==$newFloor) return false;
        } elseif($progress!==null) return false;
        if($expected===$actual) return true;
        if(!is_int($oldFloor)||!is_int($newFloor)||$oldFloor<0||$newFloor>8||$newFloor<$oldFloor
            || ($progress['check_count']??null)!==$newFloor
            || !isset($expected['selected_files'][SifUnregisteredDashboardSchemaGuard::RECONCILIATION_MIGRATION])
            || !hash_equals('ef299382e3e851b58a48955726733a5b238a6bb10732db070afa060c075ac97d',
                $expected['selected_files'][SifUnregisteredDashboardSchemaGuard::RECONCILIATION_MIGRATION])) return false;
        $oldProfile=$expected['dashboard25_profile']??null;$newProfile=$actual['dashboard25_profile']??null;
        if($oldProfile==='LEGACY_ZERO_CHECKS') {
            if($newProfile==='CANONICAL_CREATION_OR_COMPLETE') {
                if(($progress['eligible']??false)!==true||$newFloor!==8) return false;
            } elseif($newProfile!=='LEGACY_ZERO_CHECKS' || ($newFloor>$oldFloor && ($progress['eligible']??false)!==true)) return false;
        } elseif($oldProfile!=='CANONICAL_CREATION_OR_COMPLETE'||$newProfile!==$oldProfile) return false;
        // Check additions advance a floor bound by the reviewed SHA. They can
        // never reset between review/apply or during an interrupted resume.
        $actual['dashboard88_check_floor']=$oldFloor;
        $actual['dashboard25_profile']=$oldProfile;
        return $expected===$actual;
    }

    private function assertDashboardCheckProgress(?array $progress,?int &$minimum): void
    {
        if($progress===null) return;
        $count=$progress['check_count']??null;
        if(!is_int($count)||$count<0||$count>8||($minimum!==null&&$count<$minimum)) {
            throw new \RuntimeException('STRUCTURE_PREFIX_DASHBOARD_CHECK_PROGRESS_REGRESSED');
        }
        $minimum=$count;
    }

    private function assertBaselineCheckProgress(?array $progress,?int &$minimum,?array &$minimumNames=null): void
    {
        if($progress===null) return;
        $count=$progress['check_count']??null;
        if(!is_int($count)||$count<0||$count>53||($minimum!==null&&$count<$minimum)
            ||!$this->baselineCheckNames($progress['present_names']??null,$count)
            ||($minimumNames!==null&&array_diff($minimumNames,$progress['present_names'])!==[])) {
            throw new \RuntimeException('STRUCTURE_PREFIX_BASELINE_CHECK_PROGRESS_REGRESSED');
        }
        $minimum=$count;
        $minimumNames=$progress['present_names'];
    }

    private function baselineCheckNames(mixed $names,int $count): bool
    {
        if(!is_array($names)||!array_is_list($names)||count($names)!==$count) return false;
        foreach($names as$name) if(!is_string($name)||preg_match('/^chk_[A-Za-z0-9_]+$/D',$name)!==1) return false;
        $sorted=$names;sort($sorted,SORT_STRING);
        return $names===$sorted&&count(array_unique($names))===$count;
    }

    private function structureBaselineProgress(\PDO $db,array $selected): ?array
    {
        if(!in_array(SifBaselineCheckReconciliationGuard::MIGRATION,$selected,true)) return null;
        $state=(new SifBaselineCheckReconciliationGuard())->inspect($db);
        return ['check_count'=>$state['present_count'],'present_names'=>$state['present_names'],'expected_count'=>53];
    }

    private function structureDashboardProgress(\PDO $db,array $selected): ?array
    {
        if(!in_array(SifUnregisteredDashboardSchemaGuard::RECONCILIATION_MIGRATION,$selected,true)) return null;
        $state=(new SifUnregisteredDashboardSchemaGuard())->inspectRecovery($db,
            $this->databaseDir.'/migrations/'.SifUnregisteredDashboardSchemaGuard::MIGRATION,$selected);
        return ['check_count'=>$state['canonical_check_count'],'eligible'=>$state['reconciliation_ready'],
            'registered'=>$state['reconciliation_registered']];
    }

    /** Keep the reviewed legacy/fresh origin stable across CREATE recovery. */
    private function structureDashboardProfileBinding(\PDO $db, array $selected): array
    {
        if (!in_array(SifUnregisteredDashboardSchemaGuard::MIGRATION, $selected, true)) return [];
        $file = $this->databaseDir.'/migrations/'.SifUnregisteredDashboardSchemaGuard::MIGRATION;
        $state = (new SifUnregisteredDashboardSchemaGuard())->inspectRecovery($db, $file, $selected);
        $definitionProfile=$state['table_definition_profile']??null;
        if(!in_array($definitionProfile,['CANONICAL_CREATE','LEGACY_INITIAL95'],true)) {
            throw new \RuntimeException('DASHBOARD_TABLE_DEFINITION_PROFILE_NOT_QUALIFIED');
        }
        $binding=['dashboard25_profile' => $state['review_binding_profile'],
            'dashboard_table_definition_profile'=>$definitionProfile];
        if(in_array(SifUnregisteredDashboardSchemaGuard::RECONCILIATION_MIGRATION,$selected,true)) {
            $binding['dashboard88_check_floor']=$state['canonical_check_count'];
        }
        return $binding;
    }

    /** Stable preexisting table defaults inherited by the selected canonical DDL. */
    private function structureInheritedBaseTableDefaults(\PDO $db, array $selected): array
    {
        $uses = [
            '2026_10_04_000033_serialize_usoc_validation_by_inscription.sql' => 'usoc_validation_decision',
            '2026_10_08_000001_add_aeat_attempt_release_id.sql' => 'aeat_submission_attempt',
            '2026_10_08_000001_add_debt_claim_case.sql' => 'factura',
            '2026_10_08_000001_guard_active_usoc_course_change.sql' => 'usoc_lifecycle_execution',
            '2026_10_08_000002_add_notification_cancellation.sql' => 'notification_outbox',
            '2026_10_08_000003_normalize_uc010_declaration_status.sql' => 'sif_declaration',
        ];
        $tables = array_values(array_unique(array_intersect_key($uses, array_flip($selected))));
        sort($tables, SORT_STRING);
        if ($tables === []) return [];
        $in = implode(',', array_fill(0, count($tables), '?'));
        $statement = $db->prepare('SELECT TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT'
            .' FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.$in.') ORDER BY TABLE_NAME');
        if (!$statement instanceof \PDOStatement || !$statement->execute($tables)) {
            throw new \RuntimeException('STRUCTURE_PREFIX_INHERITED_TABLE_DEFAULTS_UNAVAILABLE');
        }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== count($tables) || array_column($rows, 'TABLE_NAME') !== $tables) {
            throw new \RuntimeException('STRUCTURE_PREFIX_INHERITED_TABLE_DEFAULTS_UNQUALIFIED');
        }
        foreach ($rows as $row) {
            $collations = in_array($row['TABLE_NAME'], ['usoc_validation_decision','usoc_lifecycle_execution','notification_outbox','sif_declaration'], true)
                ? ['utf8mb4_unicode_ci','utf8mb4_0900_ai_ci'] : ['utf8mb4_unicode_ci'];
            if (array_keys($row) !== ['TABLE_NAME','TABLE_TYPE','ENGINE','TABLE_COLLATION','CREATE_OPTIONS','TABLE_COMMENT']
                || $row['TABLE_TYPE'] !== 'BASE TABLE' || $row['ENGINE'] !== 'InnoDB'
                || !in_array($row['TABLE_COLLATION'], $collations, true)
                || $row['CREATE_OPTIONS'] !== '' || $row['TABLE_COMMENT'] !== '') {
                throw new \RuntimeException('STRUCTURE_PREFIX_INHERITED_TABLE_DEFAULTS_UNQUALIFIED');
            }
        }
        return $rows;
    }

    private function structureTarget(\PDO $db, string $schema, string $uuid): array
    {
        if (($schema !== 'sif_dev' && preg_match('/^migration_lab_[A-Za-z0-9_]+$/D', $schema) !== 1)
            || preg_match('/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$/D', $uuid) !== 1) {
            throw new \InvalidArgumentException('EXPLICIT_NONPRODUCTION_STRUCTURE_TARGET_REQUIRED');
        }
        $q = $db->query('SELECT DATABASE() AS SCHEMA_NAME,@@server_uuid AS SERVER_UUID, '
            .'@@SESSION.foreign_key_checks AS FK_CHECKS,@@SESSION.unique_checks AS UNIQUE_CHECKS,@@SESSION.autocommit AS AUTOCOMMIT, '
            .'@@SESSION.sql_mode AS SQL_MODE,@@SESSION.time_zone AS TIME_ZONE, '
            .'@@SESSION.character_set_client AS CHARACTER_SET_CLIENT,@@SESSION.collation_connection AS COLLATION_CONNECTION, '
            .'CURRENT_USER() AS DEFINITION_ACCOUNT,(SELECT DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA '
            .'WHERE SCHEMA_NAME=DATABASE()) AS DATABASE_COLLATION');
        $row = $q instanceof \PDOStatement ? $q->fetch(\PDO::FETCH_ASSOC) : false;
        if (!is_array($row) || ($row['SCHEMA_NAME'] ?? null) !== $schema
            || !is_string($row['SERVER_UUID'] ?? null) || strcasecmp($row['SERVER_UUID'], $uuid) !== 0
            || (int) ($row['FK_CHECKS'] ?? 0) !== 1 || (int) ($row['UNIQUE_CHECKS'] ?? 0) !== 1
            || (int) ($row['AUTOCOMMIT'] ?? 0) !== 1 || ($row['TIME_ZONE'] ?? null) !== '+00:00'
            || ($row['CHARACTER_SET_CLIENT'] ?? null) !== 'utf8mb4'
            || !is_string($row['SQL_MODE'] ?? null) || !is_string($row['COLLATION_CONNECTION'] ?? null)
            || preg_match('/^[a-z0-9_]+$/D', $row['COLLATION_CONNECTION']) !== 1
            || !is_string($row['DEFINITION_ACCOUNT'] ?? null)
            || preg_match('/^[A-Za-z0-9_.-]+@[A-Za-z0-9_.:%-]+$/D', $row['DEFINITION_ACCOUNT']) !== 1
            || !is_string($row['DATABASE_COLLATION'] ?? null)
            || preg_match('/^[a-z0-9_]+$/D', $row['DATABASE_COLLATION']) !== 1) {
            throw new \RuntimeException('STRUCTURE_PREFIX_TARGET_OR_SESSION_CHANGED');
        }
        $modes = explode(',', $row['SQL_MODE']);
        if ((!in_array('STRICT_ALL_TABLES', $modes, true) && !in_array('STRICT_TRANS_TABLES', $modes, true))
            || !in_array('NO_ENGINE_SUBSTITUTION', $modes, true)) {
            throw new \RuntimeException('STRUCTURE_PREFIX_STRICT_SESSION_REQUIRED');
        }
        sort($modes, SORT_STRING);
        return ['schema' => $schema, 'server_uuid' => strtolower($uuid), 'session_contract' => [
            'sql_modes' => $modes, 'time_zone' => $row['TIME_ZONE'],
            'character_set_client' => $row['CHARACTER_SET_CLIENT'],
            'collation_connection' => $row['COLLATION_CONNECTION'],
            'definer_private_sha256' => hash('sha256', $row['DEFINITION_ACCOUNT']),
            'database_collation' => $row['DATABASE_COLLATION'],
            'foreign_key_checks' => 1, 'unique_checks' => 1, 'autocommit' => 1]];
    }

    private function structureLedger(\PDO $db, array $canonical): array
    {
        $tables = $db->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchAll(\PDO::FETCH_COLUMN);
        if (!in_array('sif_schema_migration', $tables, true)) throw new \RuntimeException('EXISTING_CANONICAL_MIGRATION_LEDGER_REQUIRED');
        $definition = $db->query("SELECT ENGINE,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_schema_migration'")->fetch(\PDO::FETCH_ASSOC);
        if ($definition !== ['ENGINE' => 'InnoDB', 'TABLE_COLLATION' => 'utf8mb4_unicode_ci',
            'CREATE_OPTIONS' => '', 'TABLE_COMMENT' => '']) {
            throw new \RuntimeException('CANONICAL_MIGRATION_LEDGER_TABLE_REQUIRES_REVIEW');
        }
        $columns = $db->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,COLLATION_NAME,ORDINAL_POSITION,GENERATION_EXPRESSION,COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_schema_migration' ORDER BY ORDINAL_POSITION")->fetchAll(\PDO::FETCH_ASSOC);
        $actualColumns = [];
        foreach ($columns as $column) {
            $actualColumns[$column['COLUMN_NAME']] = [strtolower($column['COLUMN_TYPE']), $column['IS_NULLABLE'],
                $column['COLUMN_DEFAULT'], $column['EXTRA'], $column['CHARACTER_SET_NAME'], $column['COLLATION_NAME'],
                (int) $column['ORDINAL_POSITION'], $column['GENERATION_EXPRESSION'], $column['COLUMN_COMMENT']];
        }
        $expectedColumns = [
            'MIGRATION_FILE' => ['varchar(255)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci', 1, '', ''],
            'SHA256' => ['char(64)', 'NO', null, '', 'utf8mb4', 'utf8mb4_unicode_ci', 2, '', ''],
            'APPLIED_AT' => ['datetime', 'NO', 'CURRENT_TIMESTAMP', 'DEFAULT_GENERATED', null, null, 3, '', '']];
        ksort($actualColumns); ksort($expectedColumns);
        if ($actualColumns !== $expectedColumns) throw new \RuntimeException('CANONICAL_MIGRATION_LEDGER_COLUMNS_REQUIRE_REVIEW');
        $primary = $db->query("SELECT INDEX_NAME,COLUMN_NAME,NON_UNIQUE,SEQ_IN_INDEX,SUB_PART,COLLATION,INDEX_TYPE,IS_VISIBLE,EXPRESSION FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_schema_migration' ORDER BY INDEX_NAME,SEQ_IN_INDEX")->fetchAll(\PDO::FETCH_ASSOC);
        if (count($primary) !== 1 || $primary[0]['INDEX_NAME'] !== 'PRIMARY' || $primary[0]['COLUMN_NAME'] !== 'MIGRATION_FILE'
            || (int) $primary[0]['NON_UNIQUE'] !== 0 || (int) $primary[0]['SEQ_IN_INDEX'] !== 1
            || $primary[0]['SUB_PART'] !== null || $primary[0]['COLLATION'] !== 'A' || $primary[0]['INDEX_TYPE'] !== 'BTREE'
            || $primary[0]['IS_VISIBLE'] !== 'YES' || $primary[0]['EXPRESSION'] !== null) {
            throw new \RuntimeException('CANONICAL_MIGRATION_LEDGER_PRIMARY_REQUIRES_REVIEW');
        }
        $constraints = $db->query("SELECT CONSTRAINT_NAME,CONSTRAINT_TYPE FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_schema_migration'")->fetchAll(\PDO::FETCH_ASSOC);
        if ($constraints !== [['CONSTRAINT_NAME' => 'PRIMARY', 'CONSTRAINT_TYPE' => 'PRIMARY KEY']]) {
            throw new \RuntimeException('CANONICAL_MIGRATION_LEDGER_CONSTRAINTS_REQUIRE_REVIEW');
        }
        (new DirectTriggerMetadataVisibility())->assertForTables($db, ['sif_schema_migration']);
        if (MigrationReadOnlyPdo::count($db, "SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='sif_schema_migration'") !== 0) {
            throw new \RuntimeException('CANONICAL_MIGRATION_LEDGER_TRIGGER_REQUIRES_REVIEW');
        }
        $applied = $db->query('SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $this->validateAppliedMigrations($applied, $this->files());
        if (!isset($canonical[HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION])) {
            $applied = (new HistoricalInvoiceCoexistenceHoldMigrationGuard($this->databaseDir))
                ->historicalPrefixLedger($db, $canonical, $applied);
        }
        foreach ($applied as $name => $hash) {
            if (($canonical[$name] ?? null) !== $hash) throw new \RuntimeException('STRUCTURE_PREFIX_LEDGER_SHA_CHANGED');
        }
        if (in_array('sif_seed_migration', $tables, true)) $this->validateSeedLedger($db);
        ksort($applied, SORT_STRING);
        return $applied;
    }

    /** Successor149 is filtered only for this proof, never from the reported ledger view. */
    private function assertHistoricalPrefixLedgerPosition(\PDO $db, array $applied, array $canonical,
        array $baseline, array $selected): void
    {
        $predecessors = $canonical;
        unset($predecessors[HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION]);
        $positionView = (new HistoricalInvoiceCoexistenceHoldMigrationGuard($this->databaseDir))
            ->historicalPrefixLedger($db, $predecessors, $applied);
        $positionView = (new HistoricalInvoiceIdentityReconciliationGuard($this->databaseDir))
            ->qualifiedPrefixPosition($db, $positionView, $baseline, $selected);
        $this->assertStructureLedgerPosition($positionView, $baseline, $selected);
    }

    private function assertStructureLedgerPosition(array $applied, array $baseline, array $selected): void
    {
        foreach ($baseline as $name => $hash) {
            if (($applied[$name] ?? null) !== $hash) throw new \RuntimeException('STRUCTURE_PREFIX_BASELINE_LEDGER_CHANGED');
        }
        $progress = array_diff_key($applied, $baseline);
        $names = array_keys($progress);
        if ($names !== array_slice($selected, 0, count($names))) {
            throw new \RuntimeException('STRUCTURE_PREFIX_LEDGER_IS_NOT_CONTIGUOUS_SELECTED_PREFIX');
        }
    }

    private function sourceInventory(array $files): array
    {
        $result = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (is_link($file) || !is_file($file) || isset($result[$name])) throw new \RuntimeException('UNQUALIFIED_CANONICAL_SOURCE_INVENTORY');
            $hash = hash_file('sha256', $file);
            if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) {
                throw new \RuntimeException('CANONICAL_SOURCE_HASH_UNAVAILABLE');
            }
            $result[$name] = $hash;
        }
        ksort($result, SORT_STRING);
        return $result;
    }

    private function structureDigest(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function validateAppliedMigrations(array $applied, array $files): void
    {
        foreach ($applied as $name => $hash) {
            $path = $this->databaseDir.'/migrations/'.$name;
            if (!in_array($path, $files, true) || !is_string($hash)
                || !hash_equals($hash, (string) hash_file('sha256', $path))) {
                throw new \RuntimeException("Applied migration {$name} is missing or has changed; create a new additive migration instead.");
            }
        }
    }

    private function recordCanonicalMigration(\PDOStatement $statement, string $name, string $file, ?string $expectedHash = null): void
    {
        $hash = hash_file('sha256', $file);
        if (!is_string($hash) || ($expectedHash !== null && !hash_equals($expectedHash, $hash))) {
            throw new \RuntimeException('CANONICAL_SOURCE_CHANGED_BEFORE_LEDGER_RECORD');
        }
        if ($statement->execute([$name, $hash]) !== true) throw new \RuntimeException('CANONICAL_MIGRATION_RECORD_FAILED');
    }

    public function seed(\PDO $db, bool $force = false): void
    {
        $this->assertSeedLedgerAvailable($db);
        $this->validateSeedLedger($db);
        $applied = $db->query(
            'SELECT SEED_FILE, SHA256 FROM sif_seed_migration'
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        $files = $this->seedFiles();

        $record = $db->prepare(
            'INSERT INTO sif_seed_migration (SEED_FILE, SHA256) VALUES (?, ?)'
        );
        foreach ($files as $file) {
            $name = basename($file);
            if (!$force && isset($applied[$name])) {
                continue;
            }

            $db->exec((string) file_get_contents($file));
            if (!isset($applied[$name])) {
                $record->execute([$name, hash_file('sha256', $file)]);
                $applied[$name] = hash_file('sha256', $file);
            }
        }
    }

    private function validateSeedLedger(\PDO $db): void
    {
        $this->assertSeedLedgerAvailable($db);
        $applied = $db->query(
            'SELECT SEED_FILE, SHA256 FROM sif_seed_migration'
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        $files = $this->seedFiles();

        foreach ($applied as $name => $hash) {
            $path = $this->databaseDir . '/seeds/' . $name;
            if (!in_array($path, $files, true) || !hash_equals($hash, hash_file('sha256', $path))) {
                throw new \RuntimeException(
                    "Applied seed {$name} is missing or has changed; create a new additive seed instead."
                );
            }
        }
    }

    private function assertSeedLedgerAvailable(\PDO $db): void
    {
        $exists = MigrationReadOnlyPdo::count($db,
            "SELECT COUNT(*)
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'sif_seed_migration'"
        );

        if ($exists !== 1) {
            throw new \RuntimeException('Seed migration ledger is not available.');
        }
    }

    /** Schema names come exclusively from checked-in SQL, never from user input. */
    public function expectedSchema(): array
    {
        $schema = [];
        foreach ($this->files() as $file) {
            if (basename($file)===self::COEXISTENCE_HOLD_MIGRATION) {
                // The generic legacy-name reader predates plain CREATE/ENUM.
                // Reuse the exact149 source contract instead of broadening its
                // SQL recognizer or silently omitting the technical table.
                (new HistoricalInvoiceCoexistenceHoldMigrationGuard($this->databaseDir))->sourceStatements($file);
                $schema[HistoricalInvoiceCoexistenceHoldMigrationGuard::TABLE]=HistoricalInvoiceCoexistenceHoldMigrationGuard::COLUMNS;
                continue;
            }
            $sql = (string) file_get_contents($file);
            preg_match_all('/CREATE TABLE IF NOT EXISTS\s+(\w+)\s*\((.*?)\)\s*ENGINE=/si', $sql, $tables, PREG_SET_ORDER);
            foreach ($tables as $table) {
                preg_match_all('/^\s*`?(\w+)`?\s+(?:BIGINT|INT|TINYINT|CHAR|VARCHAR|DECIMAL|DATE|DATETIME|JSON|TEXT|LONGTEXT)\b/mi', $table[2], $columns);
                // The September TPV tables define the canonical physical schema;
                // October's CREATE IF NOT EXISTS is not a migration of their shape.
                if (isset($schema[$table[1]]) &&
                    in_array($table[1], ['reconciliation_run', 'reconciliation_item'], true)) {
                    continue;
                }
                $schema[$table[1]] = $columns[1];
            }
            preg_match_all('/ALTER TABLE\s+(\w+)\s+(.*?);/si', $sql, $alters, PREG_SET_ORDER);
            foreach ($alters as $alter) {
                preg_match_all('/ADD COLUMN\s+(\w+)/i', $alter[2], $columns);
                $schema[$alter[1]] = array_merge($schema[$alter[1]] ?? [], $columns[1]);
            }
        }
        return $schema;
    }

    /** Read-only verification of every migration hash, table and declared column. */
    public function inspect(\PDO $db): array
    {
        $checks = [];
        $tables = $db->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchAll(\PDO::FETCH_COLUMN);
        $ledger = in_array('sif_schema_migration', $tables, true)
            ? $db->query('SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration')->fetchAll(\PDO::FETCH_KEY_PAIR) : [];
        $expectedFiles = [];
        foreach ($this->files() as $file) {
            $name = basename($file);
            $expectedFiles[] = $name;
            $checks['migration:' . $name] = isset($ledger[$name]) && hash_equals(hash_file('sha256', $file), $ledger[$name]);
        }
        $checks['migration_ledger_no_unknown_files'] = array_diff(array_keys($ledger), $expectedFiles) === [];
        $pendingFiles = array_values(array_diff($expectedFiles, array_keys($ledger)));
        if (isset($pendingFiles[0]) && WebInvoiceRelationOutboxMigrationGuard::handles($pendingFiles[0])) {
            try {
                (new WebInvoiceRelationOutboxMigrationGuard())->assertBefore($db, $pendingFiles[0]);
                $checks['next_web_outbox_bootstrap_preflight'] = true;
            } catch (\Throwable) {
                $checks['next_web_outbox_bootstrap_preflight'] = false;
            }
        }

        $checks['sif_seed_migration_table'] = in_array('sif_seed_migration', $tables, true);
        $seedLedger = $checks['sif_seed_migration_table']
            ? $db->query('SELECT SEED_FILE, SHA256 FROM sif_seed_migration')->fetchAll(\PDO::FETCH_KEY_PAIR)
            : [];
        $expectedSeedFiles = [];
        foreach ($this->seedFiles() as $file) {
            $name = basename($file);
            $expectedSeedFiles[] = $name;
            $checks['seed:' . $name] = isset($seedLedger[$name])
                && hash_equals(hash_file('sha256', $file), $seedLedger[$name]);
        }
        $checks['seed_ledger_no_unknown_files'] =
            array_diff(array_keys($seedLedger), $expectedSeedFiles) === [];

        $columns = $db->query('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()')->fetchAll(\PDO::FETCH_GROUP | \PDO::FETCH_COLUMN);
        foreach ($this->expectedSchema() as $table => $expectedColumns) {
            $checks[$table . '_table'] = in_array($table, $tables, true);
            $checks[$table . '_columns'] = array_diff($expectedColumns, $columns[$table] ?? []) === [];
        }
        // Canonical contracts: preserve resolution history, FK integrity and
        // original length/nullability even if the later CREATE declares otherwise.
        $specs = [
            'reconciliation_run' => [
                'ID' => ['bigint', 'NO'],
                'RECONCILIATION_TYPE' => ['varchar(50)', 'NO'],
                'IDEMPOTENCY_KEY' => ['varchar(140)', 'NO'],
                'STARTED_BY' => ['varchar(120)', 'YES'],
                'CORRELATION_ID' => ['varchar(120)', 'NO'],
            ],
            'reconciliation_item' => [
                'ID' => ['bigint', 'NO'],
                'SOURCE_REFERENCE' => ['varchar(120)', 'YES'],
                'RESOLVED_BY' => ['varchar(120)', 'YES'],
                'RESOLVED_AT' => ['datetime(6)', 'YES'],
            ],
        ];
        $rows = $db->query(
            "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME IN ('reconciliation_run','reconciliation_item')"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $actual = [];
        foreach ($rows as $row) {
            $actual[$row['TABLE_NAME']][$row['COLUMN_NAME']] = [
                strtolower((string) $row['COLUMN_TYPE']),
                (string) $row['IS_NULLABLE'],
            ];
        }
        foreach ($specs as $table => $columnsSpec) {
            $key = $table . '_canonical_types';
            $checks[$key] = true;
            foreach ($columnsSpec as $name => $type) {
                if (($actual[$table][$name] ?? null) !== $type) {
                    $checks[$key] = false;
                }
            }
        }
        $fkRows = $db->query(
            "SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME='reconciliation_item'
               AND REFERENCED_TABLE_NAME IS NOT NULL"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $actualFks = [];
        foreach ($fkRows as $row) {
            $actualFks[$row['COLUMN_NAME']] = [
                $row['REFERENCED_TABLE_NAME'], $row['REFERENCED_COLUMN_NAME'],
            ];
        }
        $checks['reconciliation_item_canonical_foreign_keys'] =
            ($actualFks['UUID_RUN'] ?? null) === ['reconciliation_run', 'UUID_RUN']
            && ($actualFks['UUID_FACTURA'] ?? null) === ['factura', 'UUID_FACTURA']
            && ($actualFks['UUID_PAYMENT'] ?? null) === ['payment_transaction', 'UUID_PAYMENT'];

        $indexRows = $db->query(
            "SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME IN ('reconciliation_run','reconciliation_item')
             ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $unique = [];
        foreach ($indexRows as $row) {
            if ((int) $row['NON_UNIQUE'] === 0) {
                $unique[$row['TABLE_NAME']][$row['INDEX_NAME']][] = $row['COLUMN_NAME'];
            }
        }
        $runUniques = array_values($unique['reconciliation_run'] ?? []);
        $itemUniques = array_values($unique['reconciliation_item'] ?? []);
        $checks['reconciliation_run_canonical_unique_keys'] =
            in_array(['UUID_RUN'], $runUniques, true)
            && in_array(['IDEMPOTENCY_KEY'], $runUniques, true);
        $checks['reconciliation_item_canonical_unique_key'] =
            in_array(['UUID_ITEM'], $itemUniques, true);
        // Ledger presence is not proof that FK/CHECK/UUID metadata remained
        // intact after the migration. Postflight is SELECT-only, including the
        // exact contract used for interrupted-DDL recovery.
        if (isset($ledger[UsocFundScopeMigrationGuard::MIGRATION])) {
            try {
                (new UsocFundScopeMigrationGuard())->assertAfter($db);
                $checks['uc090_fund_uuid_scope_physical_contract'] = true;
            } catch (\RuntimeException $error) {
                $checks['uc090_fund_uuid_scope_physical_contract'] = false;
            }
        }
        if (isset($ledger[self::COEXISTENCE_HOLD_MIGRATION])) {
            try {
                (new HistoricalInvoiceCoexistenceHoldMigrationGuard($this->databaseDir))->assertRegisteredOrdinary($db,
                    $this->databaseDir.'/migrations/'.HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION);
                $checks['historical_coexistence_hold_physical_contract']=true;
            } catch (\Throwable) {
                $checks['historical_coexistence_hold_physical_contract']=false;
            }
        }
        return $checks;
    }
}



