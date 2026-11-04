<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * Read-only composition of the existing offline inventory and canonical guards.
 *
 * This class does not parse or execute SQL. Classification comes from the
 * reviewed prepare_pending_migrations.py report and is not execution authority.
 * A mixed migration can never be recorded as applied by this planning service.
 */
final class StructureMigrationPlan
{
    public function __construct(private MigrationRunner $runner)
    {
    }

    public function fromReviewedPlan(array $plan): array
    {
        if (($plan['release'] ?? null) !== '4bd-2026-10-29'
            || ($plan['canonical_runner'] ?? null) !== 'sif/src/Database/MigrationRunner.php'
            || ($plan['required_db'] ?? null) !== 'sif_dev'
            || ($plan['application_allowed'] ?? null) !== false
            || ($plan['canonical_files_sha_verified'] ?? null) !== true
            || !is_string($plan['source_sif_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $plan['source_sif_sha256']) !== 1
            || !is_int($plan['source_applied_count'] ?? null)
            || $plan['source_applied_count'] < 0
            || !is_int($plan['pending_migration_count'] ?? null)
            || !is_array($plan['files'] ?? null)
            || !array_is_list($plan['files'])
            || $plan['pending_migration_count'] !== count($plan['files'])
        ) {
            throw new \InvalidArgumentException('INVALID_REVIEWED_SIF_PLAN');
        }

        $canonical = $this->inventory($this->runner->files());
        $recognizedSuccessors = [];
        // An unchanged historical148 plan may still prepare its original90
        // window in a tree containing the one exact C43 successor. It cannot
        // select, adopt or register149, and no unknown SQL is filtered out.
        if ($plan['source_applied_count'] + count($plan['files']) === 148
            && count($canonical) === 149
            && isset($canonical['2026_11_04_000001_add_historical_invoice_coexistence_hold.sql'])) {
            $guard=new HistoricalInvoiceCoexistenceHoldMigrationGuard();
            if ($canonical!==$guard->canonicalFiles()) throw new \RuntimeException('C43_SUCCESSOR_INVENTORY_DIFFERS');
            $recognizedSuccessors[HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION]=
                HistoricalInvoiceCoexistenceHoldMigrationGuard::SOURCE_SHA256;
            unset($canonical[HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION]);
        }
        if ($plan['source_applied_count'] + count($plan['files']) !== count($canonical)) {
            throw new \RuntimeException('REVIEWED_SIF_PLAN_CANONICAL_INVENTORY_DRIFT');
        }
        $records = [];
        $reviewNames = [];
        $prohibitedNames = [];
        foreach ($plan['files'] as $index => $record) {
            if (!is_array($record)) {
                throw new \InvalidArgumentException('INVALID_REVIEWED_SIF_PLAN_RECORD');
            }
            $name = $record['migration_file'] ?? null;
            if (!is_string($name) || preg_match('/^[a-zA-Z0-9_-]+\.sql$/D', $name) !== 1
                || isset($records[$name]) || ($record['step'] ?? null) !== $index + 1
                || ($record['canonical_path'] ?? null) !== 'sif/database/migrations/' . $name
                || !isset($canonical[$name]) || !is_string($record['sha256'] ?? null)
                || !hash_equals($canonical[$name], $record['sha256'])
            ) {
                throw new \RuntimeException('REVIEWED_SIF_PLAN_FILE_IDENTITY_OR_SHA_DRIFT');
            }
            foreach (['existing_create_names', 'already_present_added_columns', 'missing_alter_targets',
                'data_write_targets', 'foreign_key_collation_issues'] as $field) {
                if (!is_array($record[$field] ?? null) || !array_is_list($record[$field])) {
                    throw new \InvalidArgumentException('INVALID_REVIEWED_SIF_PLAN_REVIEW_FIELDS');
                }
            }
            if (!is_bool($record['requires_review'] ?? null)
                || !is_bool($record['prohibited_in_current_task'] ?? null)
                || ($record['data_write_targets'] !== [] && !$record['prohibited_in_current_task'])
                || (!$record['requires_review'] && ($record['prohibited_in_current_task']
                    || $record['existing_create_names'] !== []
                    || $record['already_present_added_columns'] !== []
                    || $record['missing_alter_targets'] !== []
                    || $record['foreign_key_collation_issues'] !== []))
            ) {
                throw new \InvalidArgumentException('INVALID_REVIEWED_SIF_PLAN_EFFECT_FLAGS');
            }
            if ($record['requires_review']) {
                $reviewNames[] = $name;
            }
            if ($record['prohibited_in_current_task']) {
                $prohibitedNames[] = $name;
            }
            $reasons = [];
            if ($record['prohibited_in_current_task']) {
                $reasons[] = $record['data_write_targets'] !== []
                    ? 'CANONICAL_FILE_INCLUDES_DATA_WRITES'
                    : 'CANONICAL_FILE_INCLUDES_PROHIBITED_OR_NONSEPARABLE_EFFECTS';
            }
            if ($record['existing_create_names'] !== [] || $record['already_present_added_columns'] !== []) {
                $reasons[] = 'PREEXISTING_PHYSICAL_EFFECTS_REQUIRE_CANONICAL_REVIEW';
            }
            if ($record['missing_alter_targets'] !== []) {
                $reasons[] = 'PREREQUISITE_ABSENT_IN_SOURCE_SNAPSHOT';
            }
            if ($record['foreign_key_collation_issues'] !== []) {
                $reasons[] = 'FOREIGN_KEY_COLLATION_REQUIRES_LIVE_CANONICAL_GUARD';
            }
            if ($record['requires_review'] && $reasons === []) {
                $reasons[] = 'CANONICAL_EFFECT_REVIEW_REQUIRED';
            }
            $records[$name] = [
                'step' => $index + 1, 'migration_file' => $name,
                'canonical_path' => $record['canonical_path'], 'sha256' => $canonical[$name],
                'classification' => $reasons === []
                    ? 'ADDITIVE_CANDIDATE_NOT_AUTHORIZED' : 'CANONICAL_REVIEW_REQUIRED',
                'source_snapshot_review_reasons' => $reasons,
                'data_write_targets' => $record['data_write_targets'],
                'source_snapshot_effects' => [
                    'existing_create_names' => $record['existing_create_names'],
                    'already_present_added_columns' => $record['already_present_added_columns'],
                    'missing_alter_targets' => $record['missing_alter_targets'],
                    'foreign_key_collation_issues' => $record['foreign_key_collation_issues'],
                ],
                // Sorting and a pure-DDL classification are insufficient to
                // prove all earlier prerequisites or allow a file to be skipped.
                'application_allowed' => false,
                'ledger_adoption_allowed' => false,
            ];
        }
        $names = array_keys($records);
        $sorted = $names;
        sort($sorted, SORT_STRING);
        if ($names !== $sorted
            || !$this->sameNames($reviewNames, $plan['preexisting_schema_and_destructive_migration_reviews'] ?? null)
            || !$this->sameNames($prohibitedNames, $plan['prohibited_in_current_task'] ?? null)
        ) {
            throw new \InvalidArgumentException('REVIEWED_SIF_PLAN_ORDER_OR_SUMMARY_DRIFT');
        }

        $result = [
            'format' => 'PRISMA_CANONICAL_SIF_STRUCTURE_PLAN_V1',
            'status' => 'OFFLINE_REVIEW_ONLY', 'read_only' => true,
            'canonical_runner' => 'sif/src/Database/MigrationRunner.php',
            'classification_source' => 'scripts/migration/4bd-2026-10-29/sif_dev/prepare_pending_migrations.py',
            'source_sif_sha256' => $plan['source_sif_sha256'],
            'reviewed_plan_semantic_sha256' => hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR)),
            'canonical_files_sha256' => $canonical,
            'offline_sha_coverage' => 'Pending files are bound to the reviewed source plan; applied ledger SHA checks require the live canonical inspector.',
            'canonical_seed_files_excluded' => $this->inventory($this->runner->seedFiles()),
            'bounded_structure_recovery' => [
                'runner_method' => 'MigrationRunner::migrateStructurePrefix',
                'maximum_supported_initial_prefix' => 90,
                'scope' => 'FIRST_NINETY_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX',
                'maximum_prefix_with_only_exec17_transitions' => 20,
                'maximum_prefix_without_trigger_replacement' => 14,
                'transition_prefix_requires_isolated_lab' => true,
                'transition_authorization' => 'EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17',
                'source_sha_bound_full_file_adapter_required' => true,
                'technical_identity_backfill_in_maximum_prefix' => true,
                'empty_governance_required' => true,
                'missing_registered_predecessor_auto_resume' => false,
                'real_environment_transition_application_authorized' => false,
                'additive_dashboard_qualification_decision' => 'EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18',
                'dashboard_snapshot_noop_does_not_certify_canonical_checks' => true,
                'future_missing_journal_preview_is_not_execution_authority' => true,
                'invoice_import_or_fiscal_hash_generation' => false,
                'supports_all_pending_migrations' => count($records) <= 90,
                'check_transition_authorization' => 'EXEC-MIGRACIO-TRANSICIONS-CHECK-LAB-2026-10-30-20',
                'original_pending_count' => 88, 'reviewed_capacity_extension_count' => 1,
                'reviewed_baseline_check_reconciliation_count' => 1,
                'seeds_executed' => false,
                'requires_separate_live_prefix_review_and_explicit_confirmation' => true,
            ],
            'source_applied_count' => $plan['source_applied_count'],
            'pending_count' => count($records), 'next_pending' => $names[0] ?? null,
            'files' => array_values($records),
            'live_target_checked' => false,
            'blockers' => ['LIVE_CANONICAL_READINESS_NOT_CHECKED', 'BOUNDED_STRUCTURE_REVIEW_REQUIRED'],
            'application_allowed' => false, 'ledger_adoption_allowed' => false,
            'sql_writes_performed' => false, 'seeds_executed' => false,
            'note' => 'No alternate executor or ledger. Mixed-file effects must be complete before the canonical runner can record a migration.',
        ];
        if ($recognizedSuccessors!==[]) $result['recognized_separate_additive_successors']=$recognizedSuccessors;
        return $result;
    }

    /** Calls existing SELECT-only checks; never MigrationRunner::migrate/seed. */
    public function inspect(\PDO $db, array $plan, string $expectedSchema, string $expectedServerUuid): array
    {
        $result = $this->fromReviewedPlan($plan);
        $readiness = (new Uc010MigrationReadinessInspector())->inspect(
            $db, $this->runner->files(), $expectedSchema, $expectedServerUuid
        );
        $blockers = ['BOUNDED_STRUCTURE_REVIEW_REQUIRED'];
        if ($readiness['errors'] !== []) {
            $blockers[] = 'CANONICAL_READINESS_GUARD_BLOCKED';
        }
        $reviewedPending = array_column($result['files'], 'migration_file');
        if ($readiness['pending_migrations'] !== $reviewedPending
            || $readiness['applied_count'] !== $result['source_applied_count']
        ) {
            $blockers[] = 'LIVE_LEDGER_DIFFERS_FROM_REVIEWED_SOURCE_PLAN';
        }
        $checks = $this->runner->inspect($db);
        $result['status'] = 'LIVE_REVIEW_ONLY_APPLICATION_BLOCKED';
        $result['live_target_checked'] = true;
        $result['target'] = ['schema' => $readiness['environment_schema'],
            'server_uuid' => $readiness['server_uuid']];
        $result['canonical_readiness'] = $readiness;
        $result['canonical_runtime_inspection'] = [
            'all_reported_checks_pass' => !in_array(false, $checks, true),
            'checks' => $checks,
            'coverage' => 'Existing MigrationRunner::inspect coverage, not a universal physical schema audit.',
        ];
        $result['blockers'] = $blockers;
        $result['fresh_live_readiness_required_before_execution'] = true;
        return $result;
    }

    private function inventory(array $files): array
    {
        $inventory = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (!is_file($file) || !str_ends_with($name, '.sql') || isset($inventory[$name])) {
                throw new \RuntimeException('INVALID_CANONICAL_SIF_FILE_INVENTORY');
            }
            $hash = hash_file('sha256', $file);
            if (!is_string($hash)) {
                throw new \RuntimeException('CANNOT_HASH_CANONICAL_SIF_FILE');
            }
            $inventory[$name] = $hash;
        }
        ksort($inventory, SORT_STRING);
        return $inventory;
    }

    private function sameNames(array $actual, mixed $expected): bool
    {
        if (!is_array($expected) || !array_is_list($expected)) {
            return false;
        }
        foreach ($expected as $name) {
            if (!is_string($name)) {
                return false;
            }
        }
        return count($expected) === count(array_unique($expected)) && $actual === $expected;
    }
}
