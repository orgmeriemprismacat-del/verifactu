<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\MigrationRunner;

final class RuntimeVersionInspector
{
    public function __construct(
        private string $baseDir,
        private MigrationRunner $migrationRunner,
        private ?ReleaseManifestVerifier $manifestVerifier = null,
        private ?RuntimeConfigFingerprint $configFingerprint = null
    ) {
        $this->manifestVerifier ??= new ReleaseManifestVerifier();
        $this->configFingerprint ??= new RuntimeConfigFingerprint();
    }

    public function inspect(\PDO $db, array $config): array
    {
        $governance = (array) ($config['version_governance'] ?? []);
        $revision = strtolower(trim((string) ($governance['runtime_git_revision'] ?? '')));
        $manifestPath = trim((string) ($governance['release_manifest_path'] ?? ''));

        $manifest = [
            'ok' => false,
            'artifact_hash' => null,
            'file_count' => 0,
            'verified_count' => 0,
            'mismatches' => ['manifest' => 'NOT_VERIFIED'],
        ];
        $errors = [];

        try {
            $manifest = $this->manifestVerifier->verify($this->baseDir, $manifestPath);
        } catch (\Throwable $exception) {
            $errors['release_manifest'] = $exception->getMessage();
        }

        try {
            $schemaChecks = $this->migrationRunner->inspect($db);
            $schemaChecks = array_merge($schemaChecks, $this->uc010DatabaseHardeningChecks($db));
            $schemaVerified = !in_array(false, $schemaChecks, true);
        } catch (\Throwable $exception) {
            $schemaChecks = [];
            $schemaVerified = false;
            $errors['schema'] = $exception->getMessage();
        }

        $migrationFiles = $this->migrationRunner->files();
        $databaseVersion = basename((string) end($migrationFiles));
        if (strlen($databaseVersion) > 80) {
            $databaseVersion = substr($databaseVersion, 0, 80);
        }

        $revisionValid = preg_match('/^[0-9a-f]{40}$/D', $revision) === 1;
        $manifestRevision = strtolower(trim((string) ($manifest['git_revision'] ?? '')));
        $manifestRevisionValid = preg_match('/^[0-9a-f]{40}$/D', $manifestRevision) === 1;
        $gitRevisionMatchesManifest = $revisionValid
            && $manifestRevisionValid
            && hash_equals($revision, $manifestRevision);
        if (!$gitRevisionMatchesManifest) {
            $errors['git_revision'] = 'Runtime Git revision does not match release manifest';
        }
        $configHash = $this->configFingerprint->hash($config);

        return [
            'complete' => $revisionValid
                && $gitRevisionMatchesManifest
                && ($manifest['ok'] ?? false) === true
                && $schemaVerified,
            'environment' => (string) ($config['env'] ?? 'local'),
            'git_revision' => $revisionValid && $gitRevisionMatchesManifest ? $revision : null,
            'manifest_git_revision' => $manifestRevisionValid ? $manifestRevision : null,
            'artifact_hash' => $manifest['artifact_hash'] ?? null,
            'config_hash' => $configHash,
            'database_version' => $databaseVersion,
            'schema_verified' => $schemaVerified,
            'schema_checks' => $schemaChecks,
            'manifest' => $manifest,
            'errors' => $errors,
        ];
    }

    private function uc010DatabaseHardeningChecks(\PDO $db): array
    {
        $checks = [
            'uc010_single_active_unique_index' => false,
            'uc010_active_guard_generated_expression' => false,
            'uc010_single_activation_per_version_index' => false,
            'uc010_version_status_check' => false,
            'uc010_activation_status_check' => false,
            'uc010_state_singleton_check' => false,
            'uc010_declaration_status_check' => false,
            'uc010_trigger_activation_no_update' => false,
            'uc010_trigger_activation_no_delete' => false,
            'uc010_trigger_state_no_delete' => false,
            'uc010_trigger_state_validate_pointer' => false,
            'uc010_trigger_declaration_no_update' => false,
            'uc010_trigger_declaration_no_delete' => false,
            'uc010_trigger_version_validate_insert' => false,
            'uc010_trigger_version_validate_update' => false,
            'uc010_trigger_version_no_delete' => false,
            'uc010_trigger_declaration_validate_insert' => false,
            'uc010_trigger_activation_validate_insert' => false,
            'uc010_trigger_activation_validate_chain' => false,
            'uc010_trigger_audit_trace_no_update' => false,
            'uc010_trigger_audit_trace_no_delete' => false,
            'uc010_trigger_operational_trace_no_update' => false,
            'uc010_trigger_operational_trace_no_delete' => false,
        ];

        $index = $db->prepare(
            'SELECT NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND INDEX_NAME = ?
             ORDER BY SEQ_IN_INDEX'
        );
        foreach ([
            ['uc010_single_active_unique_index', 'sif_version', 'uq_sif_version_single_active', ['ACTIVE_UNIQUE_GUARD']],
            ['uc010_single_activation_per_version_index', 'sif_version_activation', 'uq_sif_version_activation_once', ['UUID_VERSION']],
        ] as [$key, $table, $name, $expectedColumns]) {
            $index->execute([$table, $name]);
            $rows = $index->fetchAll(\PDO::FETCH_ASSOC);
            $columns = array_map(
                static fn (array $row): string => strtoupper((string) ($row['COLUMN_NAME'] ?? '')),
                $rows
            );
            $nonUnique = array_map(
                static fn (array $row): int => (int) ($row['NON_UNIQUE'] ?? 1),
                $rows
            );
            $checks[$key] = $rows !== []
                && !in_array(1, $nonUnique, true)
                && $columns === $expectedColumns;
        }

        $generated = $db->prepare(
            'SELECT EXTRA, GENERATION_EXPRESSION
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
             LIMIT 1'
        );
        $generated->execute(['sif_version', 'ACTIVE_UNIQUE_GUARD']);
        $generatedRow = $generated->fetch(\PDO::FETCH_ASSOC);
        $checks['uc010_active_guard_generated_expression'] = is_array($generatedRow)
            && str_contains(strtoupper((string) ($generatedRow['EXTRA'] ?? '')), 'STORED GENERATED')
            && $this->definitionContainsAll(
                (string) ($generatedRow['GENERATION_EXPRESSION'] ?? ''),
                ['STATUS', 'ACTIVE']
            );

        $constraint = $db->prepare(
            'SELECT cc.CHECK_CLAUSE
             FROM information_schema.CHECK_CONSTRAINTS AS cc
             INNER JOIN information_schema.TABLE_CONSTRAINTS AS tc
               ON tc.CONSTRAINT_SCHEMA = cc.CONSTRAINT_SCHEMA
              AND tc.CONSTRAINT_NAME = cc.CONSTRAINT_NAME
             WHERE tc.CONSTRAINT_SCHEMA = DATABASE()
               AND tc.TABLE_NAME = ?
               AND tc.CONSTRAINT_NAME = ?
               AND tc.CONSTRAINT_TYPE = \'CHECK\'
             LIMIT 1'
        );
        foreach ([
            ['uc010_version_status_check', 'sif_version', 'chk_sif_version_status_uc010', ['STATUS', 'DRAFT', 'ACTIVE', 'SUPERSEDED']],
            ['uc010_activation_status_check', 'sif_version_activation', 'chk_sif_version_activation_status_uc010', ['STATUS', 'ACTIVATED']],
            ['uc010_state_singleton_check', 'sif_version_state', 'chk_sif_version_state_singleton_uc010', ['ID', '1']],
            ['uc010_declaration_status_check', 'sif_declaration', 'chk_sif_declaration_status_uc010', ['STATUS', 'APPROVED']],
        ] as [$key, $table, $name, $tokens]) {
            $constraint->execute([$table, $name]);
            $clause = $constraint->fetchColumn();
            $checks[$key] = is_string($clause)
                && $this->definitionContainsAll($clause, $tokens);
        }

        $trigger = $db->prepare(
            'SELECT ACTION_TIMING, EVENT_MANIPULATION, ACTION_STATEMENT
             FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA = DATABASE()
               AND EVENT_OBJECT_TABLE = ?
               AND TRIGGER_NAME = ?
             LIMIT 1'
        );
        foreach ([
            ['uc010_trigger_activation_no_update', 'sif_version_activation', 'trg_sif_version_activation_no_update', 'UPDATE', ['SIGNAL SQLSTATE', 'IMMUTABLE']],
            ['uc010_trigger_activation_no_delete', 'sif_version_activation', 'trg_sif_version_activation_no_delete', 'DELETE', ['SIGNAL SQLSTATE', 'IMMUTABLE']],
            ['uc010_trigger_state_no_delete', 'sif_version_state', 'trg_sif_version_state_no_delete', 'DELETE', ['SIGNAL SQLSTATE', 'SINGLETON CANNOT BE DELETED']],
            ['uc010_trigger_state_validate_pointer', 'sif_version_state', 'trg_sif_version_state_validate_pointer', 'UPDATE', ['ACTIVE_UUID_VERSION', 'STATUS', 'ACTIVE', 'ACTIVE_COUNT', 'NEW.LOCK_VERSION', 'OLD.LOCK_VERSION']],
            ['uc010_trigger_declaration_no_update', 'sif_declaration', 'trg_sif_declaration_no_update', 'UPDATE', ['SIGNAL SQLSTATE', 'IMMUTABLE']],
            ['uc010_trigger_declaration_no_delete', 'sif_declaration', 'trg_sif_declaration_no_delete', 'DELETE', ['SIGNAL SQLSTATE', 'IMMUTABLE']],
            ['uc010_trigger_version_validate_insert', 'sif_version', 'trg_sif_version_validate_insert', 'INSERT', ['NEW.CREATED_AT', 'NOW(6)', 'DRAFT', 'GIT_REVISION', 'ARTIFACT_HASH', 'CONFIG_HASH', 'IDEMPOTENCY_PAYLOAD_HASH']],
            ['uc010_trigger_version_validate_update', 'sif_version', 'trg_sif_version_validate_update', 'UPDATE', ['OLD.STATUS', 'NEW.STATUS', 'DRAFT', 'ACTIVE', 'SUPERSEDED', 'ACTIVATED_AT', 'ARTIFACT_HASH']],
            ['uc010_trigger_version_no_delete', 'sif_version', 'trg_sif_version_no_delete', 'DELETE', ['SIGNAL SQLSTATE', 'APPEND-ONLY']],
            ['uc010_trigger_declaration_validate_insert', 'sif_declaration', 'trg_sif_declaration_validate_insert', 'INSERT', ['DRAFT', 'APPROVED', 'NEW.APPROVED_AT', 'NOW(6)', 'DOCUMENT_HASH']],
            ['uc010_trigger_activation_validate_insert', 'sif_version_activation', 'trg_sif_version_activation_validate_insert', 'INSERT', ['ACTIVE_UUID_VERSION', 'NEW.UUID_VERSION', 'APPROVED', 'SUPERSEDED', 'UUID_BACKUP_EVIDENCE', 'NOW(6)']],
            ['uc010_trigger_activation_validate_chain', 'sif_version_activation', 'trg_sif_version_activation_validate_chain', 'INSERT', ['LOCK_VERSION', 'PREVIOUS_UUID_VERSION', 'SUPERSEDED', 'ACTIVATED_AT', 'EXPECTED_PREVIOUS']],
            ['uc010_trigger_audit_trace_no_update', 'sif_audit_event', 'trg_sif_audit_event_uc010_no_update', 'UPDATE', ['VERSION_ACTIVATED', 'SIF_VERSION', 'IMMUTABLE']],
            ['uc010_trigger_audit_trace_no_delete', 'sif_audit_event', 'trg_sif_audit_event_uc010_no_delete', 'DELETE', ['VERSION_ACTIVATED', 'SIF_VERSION', 'IMMUTABLE']],
            ['uc010_trigger_operational_trace_no_update', 'operational_event', 'trg_operational_event_uc010_no_update', 'UPDATE', ['VERSION_ACTIVATED', 'SIF_VERSION', 'IMMUTABLE']],
            ['uc010_trigger_operational_trace_no_delete', 'operational_event', 'trg_operational_event_uc010_no_delete', 'DELETE', ['VERSION_ACTIVATED', 'SIF_VERSION', 'IMMUTABLE']],
        ] as [$key, $table, $name, $event, $tokens]) {
            $trigger->execute([$table, $name]);
            $row = $trigger->fetch(\PDO::FETCH_ASSOC);
            $checks[$key] = is_array($row)
                && strtoupper((string) ($row['ACTION_TIMING'] ?? '')) === 'BEFORE'
                && strtoupper((string) ($row['EVENT_MANIPULATION'] ?? '')) === $event
                && $this->definitionContainsAll(
                    (string) ($row['ACTION_STATEMENT'] ?? ''),
                    $tokens
                );
        }

        return $checks;
    }

    private function definitionContainsAll(string $definition, array $tokens): bool
    {
        $normalized = $this->normalizeSqlDefinition($definition);
        if ($normalized === '') {
            return false;
        }

        foreach ($tokens as $token) {
            if (!str_contains($normalized, $this->normalizeSqlDefinition((string) $token))) {
                return false;
            }
        }

        return true;
    }

    private function normalizeSqlDefinition(string $definition): string
    {
        $definition = strtoupper(str_replace(chr(96), '', trim($definition)));
        return preg_replace('/\s+/', ' ', $definition) ?? '';
    }

}
