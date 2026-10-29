<?php

namespace Prisma\Sif\Database;

final class MigrationRunner
{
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
    ];

    public function __construct(private string $databaseDir) {}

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
        return $this->withMigrationLock($db, fn (): array => $this->migrateLocked($db));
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
            // The DEV snapshot already contains five SIF panel tables created
            // outside the migration ledger. CREATE IF NOT EXISTS must not hide
            // a divergent schema and then falsely mark the file as applied.
            if ($name === SifUnregisteredDashboardSchemaGuard::MIGRATION) {
                (new SifUnregisteredDashboardSchemaGuard())->assertBefore($db);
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
     * SELECT-only review of an explicitly bounded prefix of the ORIGINAL plan.
     * Already applied prefix entries remain selected on replay: the window never
     * slides forward into a later migration. No seeds or ledger writes occur.
     */
    public function planStructurePrefix(\PDO $db, string $reviewedPlanPath, string $expectedPlanSha256,
        string $expectedSchema, string $expectedServerUuid, int $limit): array
    {
        $this->assertStructurePrefixRequest($expectedSchema, $expectedServerUuid, $limit);
        [$plan, $canonical] = $this->structurePrefixInputs($reviewedPlanPath, $expectedPlanSha256, $limit);
        $target = $this->structureTarget($db, $expectedSchema, $expectedServerUuid);
        $sessionContract = $target['session_contract'];
        unset($target['session_contract']);
        $applied = $this->structureLedger($db, $canonical);
        $pendingNames = array_column($plan['files'], 'migration_file');
        $selected = array_slice($pendingNames, 0, $limit);
        $baseline = array_diff_key($canonical, array_flip($pendingNames));
        $this->assertStructureLedgerPosition($applied, $baseline, $selected);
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
            'implementation_sha256' => $this->sourceInventory([__FILE__,
                __DIR__.'/Uc010MigrationSafetyGuard.php', __DIR__.'/DirectTriggerMetadataVisibility.php',
                __DIR__.'/StructureMigrationPlan.php', __DIR__.'/StructureAdditivePrefixGuard.php',
                __DIR__.'/UsocValidationSerializationSchemaInspector.php',
                __DIR__.'/HistoricalInvoiceIdentityMigrationRecoveryGuard.php',
                dirname(__DIR__).'/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
                __DIR__.'/Uc010GovernancePrefixRecoveryGuard.php',
                __DIR__.'/SifUnregisteredDashboardSchemaGuard.php']),
        ];
        $binding += $this->structureDashboardProfileBinding($db, $selected);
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
        return ['format' => 'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1',
            'review_binding' => $binding, 'review_binding_sha256' => $this->structureDigest($binding),
            'files' => $files, 'selected_count' => count($selected),
            'remaining_selected_count' => count(array_diff($selected, array_keys($applied))),
            'remaining_unselected_count' => count(array_diff($pendingNames, $selected)),
            'read_only' => true, 'sql_writes_performed' => false, 'seeds_executed' => false,
            'application_allowed' => false, 'full_package_certified_complete' => false,
            'scope' => $this->structurePrefixScope($limit),
            'writers_quiescence_is_operator_declaration_not_a_lock_proof' => true];
    }

    /** Apply only the bound, contiguous prefix through the canonical ledger. */
    public function migrateStructurePrefix(\PDO $db, string $reviewedPlanPath, string $expectedPlanSha256,
        string $expectedSchema, string $expectedServerUuid, int $limit, array $reviewedPrefix,
        string $confirmation, bool $writersQuiesced): array
    {
        // Reject an unapproved target/limit before even acquiring the lock or
        // inspecting a PDO session. EXEC17 authorizes transitions in labs only.
        $this->assertStructurePrefixRequest($expectedSchema, $expectedServerUuid, $limit);
        if ($confirmation !== 'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX' || !$writersQuiesced) {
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
                if ($current['review_binding'] !== $binding) {
                    throw new \RuntimeException('STRUCTURE_PREFIX_INPUT_CHANGED_BEFORE_FILE');
                }
                $this->assertStructurePrefixProgress($current['remaining_selected_count'], $maximumRemaining);
                $applied = $this->structureLedger($db, $binding['canonical_files_sha256']);
                $this->assertStructureLedgerPosition($applied, $binding['baseline_applied_sha256'], $selected);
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
                if ($limit > 14 && (Uc010GovernancePrefixRecoveryGuard::supports($name)
                    || SifUnregisteredDashboardSchemaGuard::supports($name))) {
                    $fragmentGuard = SifUnregisteredDashboardSchemaGuard::supports($name)
                        ? new SifUnregisteredDashboardSchemaGuard() : new Uc010GovernancePrefixRecoveryGuard();
                    $statements = $fragmentGuard->executionStatements($db, $file, $selected);
                    foreach ($statements as $statement) {
                        // Each closed chunk is one canonical CREATE or one
                        // exact predecessor DROP+CREATE pair. The pair is not
                        // atomic; an interrupted absence remains review-only.
                        $beforeChunk = $this->planStructurePrefix($db, $reviewedPlanPath,
                            $expectedPlanSha256, $expectedSchema, $expectedServerUuid, $limit);
                        if ($beforeChunk['review_binding'] !== $binding) {
                            throw new \RuntimeException('STRUCTURE_PREFIX_INPUT_CHANGED_BEFORE_FRAGMENT');
                        }
                        $this->assertStructurePrefixProgress($beforeChunk['remaining_selected_count'], $maximumRemaining);
                        $remaining = $fragmentGuard->executionStatements($db, $file, $selected);
                        if (($remaining[0] ?? null) !== $statement) {
                            throw new \RuntimeException('STRUCTURE_PREFIX_FRAGMENT_STATE_CHANGED');
                        }
                        if ($db->exec($statement) === false) throw new \RuntimeException('STRUCTURE_PREFIX_DDL_EXECUTION_FAILED');
                        $afterChunk = $this->planStructurePrefix($db, $reviewedPlanPath,
                            $expectedPlanSha256, $expectedSchema, $expectedServerUuid, $limit);
                        if ($afterChunk['review_binding'] !== $binding) {
                            throw new \RuntimeException('STRUCTURE_PREFIX_INPUT_CHANGED_AFTER_FRAGMENT');
                        }
                        $this->assertStructurePrefixProgress($afterChunk['remaining_selected_count'], $maximumRemaining);
                    }
                } elseif ($db->exec($sql) === false) {
                    throw new \RuntimeException('STRUCTURE_PREFIX_DDL_EXECUTION_FAILED');
                }
                $this->assertStructurePrefixAfter($db, $file, $selected);
                // A source or identity change after DDL must never enter the
                // ledger. DDL may already be committed; retain for re-review.
                $after = $this->planStructurePrefix($db, $reviewedPlanPath, $expectedPlanSha256,
                    $expectedSchema, $expectedServerUuid, $limit);
                if ($after['review_binding'] !== $binding) {
                    throw new \RuntimeException('STRUCTURE_PREFIX_INPUT_CHANGED_AFTER_DDL');
                }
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
            if ($postflight['review_binding'] !== $binding) {
                throw new \RuntimeException('STRUCTURE_PREFIX_INPUT_CHANGED_AFTER_POSTFLIGHT');
            }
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
                'scope' => $this->structurePrefixScope($limit)];
        });
    }

    private function assertStructurePrefixRequest(string $schema, string $uuid, int $limit): void
    {
        if ($limit < 1 || $limit > count(self::STRUCTURE_PREFIX_NAMES)) {
            throw new \InvalidArgumentException('STRUCTURE_PREFIX_LIMIT_UNSUPPORTED');
        }
        if ($limit > 14 && preg_match('/^migration_lab_[A-Za-z0-9_]+$/D', $schema) !== 1) {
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
        return $limit > 26 ? 'FIRST_THIRTY_SEVEN_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX'
            : ($limit > 20 ? 'FIRST_TWENTY_SIX_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX'
            : ($limit > 14 ? 'FIRST_TWENTY_LAB_ONLY_EMPTY_GOVERNANCE_TRANSITIONS'
                : 'FIRST_FOURTEEN_QUALIFIED_PREFIX_EMPTY_GOVERNANCE'));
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
                && !SifUnregisteredDashboardSchemaGuard::supports($name)) {
                throw new \RuntimeException('STRUCTURE_PREFIX_FILE_NOT_QUALIFIED');
            }
        }
        $canonical = $this->sourceInventory($this->files());
        if ($canonical !== $review['canonical_files_sha256']) throw new \RuntimeException('CANONICAL_STRUCTURE_INVENTORY_CHANGED');
        return [$plan, $canonical];
    }

    /** Each adapter proves an exact-source, full-file contract; no unqualified SQL fallback. */
    private function structurePrefixSql(\PDO $db, string $file, array $selected): string
    {
        $this->assertStructurePrefixContext($file, $selected);
        if (Uc010MigrationSafetyGuard::supportsFirstBlockRecovery(basename($file))) {
            return (new Uc010MigrationSafetyGuard())->firstBlockRecoverySql($db, $file, $selected);
        }
        if (StructureAdditivePrefixGuard::supports(basename($file))) {
            return (new StructureAdditivePrefixGuard())->executionSql($db, $file, $selected);
        }
        if (HistoricalInvoiceIdentityMigrationRecoveryGuard::supports(basename($file))) {
            return (new HistoricalInvoiceIdentityMigrationRecoveryGuard())->executionSql($db, $file);
        }
        if (Uc010GovernancePrefixRecoveryGuard::supports(basename($file))) {
            return (new Uc010GovernancePrefixRecoveryGuard())->executionSql($db, $file, $selected);
        }
        if (SifUnregisteredDashboardSchemaGuard::supports(basename($file))) {
            return (new SifUnregisteredDashboardSchemaGuard())->executionSql($db, $file, $selected);
        }
        throw new \RuntimeException('STRUCTURE_PREFIX_FILE_NOT_QUALIFIED');
    }

    private function assertStructurePrefixAfter(\PDO $db, string $file, array $selected): void
    {
        $this->assertStructurePrefixContext($file, $selected);
        if (Uc010MigrationSafetyGuard::supportsFirstBlockRecovery(basename($file))) {
            (new Uc010MigrationSafetyGuard())->assertAfterFirstBlockRecovery($db, $file, $selected);
            return;
        }
        if (StructureAdditivePrefixGuard::supports(basename($file))) {
            (new StructureAdditivePrefixGuard())->assertAfter($db, $file, $selected);
            return;
        }
        if (HistoricalInvoiceIdentityMigrationRecoveryGuard::supports(basename($file))) {
            (new HistoricalInvoiceIdentityMigrationRecoveryGuard())->assertAfter($db, $file);
            return;
        }
        if (Uc010GovernancePrefixRecoveryGuard::supports(basename($file))) {
            (new Uc010GovernancePrefixRecoveryGuard())->assertAfter($db, $file, $selected);
            return;
        }
        if (SifUnregisteredDashboardSchemaGuard::supports(basename($file))) {
            (new SifUnregisteredDashboardSchemaGuard())->assertAfter($db, $file, $selected);
            return;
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
            || ($reviewed['review_binding'] ?? null) !== $fresh['review_binding']
            || ($reviewed['review_binding_sha256'] ?? null) !== $fresh['review_binding_sha256']) {
            throw new \RuntimeException('REVIEWED_STRUCTURE_PREFIX_BINDING_CHANGED');
        }
    }

    /** Keep the reviewed legacy/fresh origin stable across CREATE recovery. */
    private function structureDashboardProfileBinding(\PDO $db, array $selected): array
    {
        if (!in_array(SifUnregisteredDashboardSchemaGuard::MIGRATION, $selected, true)) return [];
        $file = $this->databaseDir.'/migrations/'.SifUnregisteredDashboardSchemaGuard::MIGRATION;
        $state = (new SifUnregisteredDashboardSchemaGuard())->inspectRecovery($db, $file, $selected);
        return ['dashboard25_profile' => $state['review_binding_profile']];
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
        $q = $db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='sif_schema_migration'");
        if ((int) $q->fetchColumn() !== 0) throw new \RuntimeException('CANONICAL_MIGRATION_LEDGER_TRIGGER_REQUIRES_REVIEW');
        $applied = $db->query('SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $this->validateAppliedMigrations($applied, $this->files());
        foreach ($applied as $name => $hash) {
            if (($canonical[$name] ?? null) !== $hash) throw new \RuntimeException('STRUCTURE_PREFIX_LEDGER_SHA_CHANGED');
        }
        if (in_array('sif_seed_migration', $tables, true)) $this->validateSeedLedger($db);
        ksort($applied, SORT_STRING);
        return $applied;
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
        $exists = (int) $db->query(
            "SELECT COUNT(*)
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'sif_seed_migration'"
        )->fetchColumn();

        if ($exists !== 1) {
            throw new \RuntimeException('Seed migration ledger is not available.');
        }
    }

    /** Schema names come exclusively from checked-in SQL, never from user input. */
    public function expectedSchema(): array
    {
        $schema = [];
        foreach ($this->files() as $file) {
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
        return $checks;
    }
}

