<?php

declare(strict_types=1);

/**
 * PAY-DEV / Comvive CLI without arguments.
 * Classify SIF migration history, bootstrap provenance, visible UC010 trigger
 * definitions and fiscal seed state using SELECT-only application queries.
 * Never applies migrations, repairs history or authorizes an AEAT submission.
 *
 * Private result: htdocs/private/logs/sif-migration-drift-last.json
 * The report contains only checked-in SQL basenames, table/column/check names
 * and counts. No raw DB data, SQL payloads, secrets or filesystem paths.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    fwrite(STDERR, "SIF_MIGRATION_DRIFT_CLI_ONLY\n");
    exit(1);
}

$root = dirname(__DIR__);
$report = [
    'diagnostic_version' => 'SIF_DEV_MIGRATION_DRIFT_V3',
    'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'environment' => 'development',
    'mode' => 'READ_ONLY',
    'ok' => false,
    'schema_ready' => false,
    'migration_audit_ready' => false,
    'ready_to_send' => false,
    'auto_apply_allowed' => false,
    'diagnostic_complete' => false,
    'status' => 'REVIEW_REQUIRED',
    'stage' => 'CONFIG',
];

$save = static function (array $data) use ($root): bool {
    $private = $root . '/private';
    $directory = $private . '/logs';
    $target = $directory . '/sif-migration-drift-last.json';
    try {
        if (!is_dir($private) || is_link($private) || realpath($private) !== $private) {
            return false;
        }
        if (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
            return false;
        }
        if (is_link($directory) || realpath($directory) !== $directory || is_link($target)) {
            return false;
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $tmp = $directory . '/.sif-migration-drift-' . bin2hex(random_bytes(8));
        try {
            $handle = @fopen($tmp, 'x');
            if ($handle === false) return false;
            try {
                if (!@chmod($tmp, 0600)) return false;
                $offset = 0;
                while ($offset < strlen($json)) {
                    $written = @fwrite($handle, substr($json, $offset));
                    if (!is_int($written) || $written < 1) return false;
                    $offset += $written;
                }
                if (!@fflush($handle)) return false;
            } finally {
                fclose($handle);
            }
            return @rename($tmp, $target);
        } finally {
            if (is_file($tmp)) @unlink($tmp);
        }
    } catch (\Throwable) {
        return false;
    }
};

// Bootstrap/source warnings must not disclose private paths or credentials.
set_error_handler(static function (int $severity): never {
    throw new \ErrorException('Migration inspection failed.', 0, $severity);
});
try {
    $config = require $root . '/config/sif.php';
    if (($config['env'] ?? '') !== 'development'
        || getenv('SIF_ENV') !== 'development') {
        throw new \RuntimeException('DEV_ONLY');
    }
    $report['stage'] = 'DB_READ';
    require_once $root . '/src/autoload.php';
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $dbName = $db->query('SELECT DATABASE()')->fetchColumn();
    if ($dbName !== 'sif_dev' || $db->inTransaction()) {
        throw new \RuntimeException('SIF_DEV_REQUIRED');
    }

    $runner = new \Prisma\Sif\Database\MigrationRunner($root . '/database');
    $tables = $db->query(
        'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
    )->fetchAll(\PDO::FETCH_COLUMN);
    if (!is_array($tables) || !in_array('sif_schema_migration', $tables, true)) {
        throw new \RuntimeException('MIGRATION_LEDGER_NOT_FOUND');
    }
    $migrationLedger = $db->query(
        'SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration'
    )->fetchAll(\PDO::FETCH_KEY_PAIR);
    if (!is_array($migrationLedger)) {
        throw new \RuntimeException('MIGRATION_LEDGER_UNREADABLE');
    }

    $report['stage'] = 'MIGRATION_FILES';
    $missingLedger = [];
    $hashMismatch = [];
    $matched = 0;
    $sourceNames = [];
    foreach ($runner->files() as $file) {
        $name = basename($file);
        if (preg_match('/^[A-Za-z0-9_.-]+\.sql$/D', $name) !== 1) {
            throw new \RuntimeException('INVALID_MIGRATION_NAME');
        }
        $sourceNames[$name] = true;
        if (!array_key_exists($name, $migrationLedger)) {
            $missingLedger[] = $name;
            continue;
        }
        $onDisk = hash_file('sha256', $file);
        $inLedger = $migrationLedger[$name];
        if (!is_string($onDisk) || !is_string($inLedger)
            || !hash_equals($onDisk, $inLedger)) {
            $hashMismatch[] = $name;
        } else {
            ++$matched;
        }
    }
    $unknownLedgerCount = 0;
    foreach (array_keys($migrationLedger) as $name) {
        if (!isset($sourceNames[$name])) {
            ++$unknownLedgerCount;
        }
    }

    $report['stage'] = 'SCHEMA_READ';
    $checks = $runner->inspect($db);
    $failedChecks = array_keys(array_filter(
        $checks, static fn ($passed): bool => $passed !== true
    ));
    $nonMigrationFailed = array_values(array_filter(
        $failedChecks, static fn (string $key): bool =>
            !str_starts_with($key, 'migration:') && !str_starts_with($key, 'seed:')
    ));
    $seedFailed = array_values(array_filter(
        $failedChecks, static fn (string $key): bool => str_starts_with($key, 'seed:')
    ));
    $columns = $db->query(
        'SELECT TABLE_NAME, COLUMN_NAME
         FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
    )->fetchAll(\PDO::FETCH_GROUP | \PDO::FETCH_COLUMN);
    if (!is_array($columns)) {
        throw new \RuntimeException('SCHEMA_COLUMNS_UNREADABLE');
    }
    $missingTables = [];
    $missingColumns = [];
    foreach ($runner->expectedSchema() as $table => $names) {
        if (!in_array($table, $tables, true)) {
            $missingTables[] = $table;
            continue;
        }
        $diff = array_values(array_diff(array_unique($names), $columns[$table] ?? []));
        if ($diff !== []) {
            $missingColumns[$table] = $diff;
        }
    }

    $report['migration_ledger'] = [
        'source_sql_files' => count($sourceNames),
        'registered_rows' => count($migrationLedger),
        'hash_matched' => $matched,
        'missing_registration_count' => count($missingLedger),
        'missing_registration_files' => $missingLedger,
        'hash_mismatch_count' => count($hashMismatch),
        'hash_mismatch_files' => $hashMismatch,
        'unknown_registration_count' => $unknownLedgerCount,
        // Unknown names originate in the database rather than reviewed SQL.
        'unknown_registration_files_safe' => [],
    ];
    $report['physical_schema'] = [
        'missing_tables' => $missingTables,
        'missing_columns' => $missingColumns,
        'other_failed_check_names' => $nonMigrationFailed,
        'seed_failed_check_names' => $seedFailed,
    ];
    $report['total_failed_checks'] = count($failedChecks);
    $report['migration_audit_ready'] = $failedChecks === [];
    $report['worker_schema_gate'] = [
        'implementation' => 'MigrationRunner::inspect',
        'passed' => $failedChecks === [],
        'failed_check_count' => count($failedChecks),
        'trigger_definitions_checked_by_worker_gate' => false,
        'physical_seed_state_checked_by_worker_gate' => false,
    ];

    $report['stage'] = 'RECONCILIATION_PLAN';
    $report['reconciliation_plan'] = (new \Prisma\Sif\Database\MigrationReconciliationPlan(
        $root . '/database'
    ))->inspect($migrationLedger, $tables, $columns);

    $report['stage'] = 'TRIGGER_READ';
    // Missing rows mean not visible to this account. They are not evidence
    // about a privileged account's view, or proof of mutation enforcement.
    $triggerInspector = new \Prisma\Sif\Database\MigrationTriggerInventory($root . '/database');
    try {
        $actualTriggers = $db->query(
            'SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_TIMING,
                    EVENT_MANIPULATION, ACTION_STATEMENT
             FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()'
        )->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($actualTriggers)) {
            throw new \UnexpectedValueException('TRIGGER_ROWS_UNREADABLE');
        }
        $report['trigger_inventory'] = $triggerInspector->inspect($actualTriggers);
    } catch (\Throwable) {
        $report['trigger_inventory'] = $triggerInspector->expected();
        $report['trigger_inventory']['complete'] = false;
        $report['trigger_inventory']['status'] = 'READ_UNAVAILABLE';
    }
    $report['trigger_inventory']['visibility_scope'] = 'CURRENT_ACCOUNT_ONLY';
    $report['trigger_inventory']['complete_database_visibility_verified'] = false;
    $report['trigger_inventory']['mutation_behavior_verified'] = false;

    $report['stage'] = 'SEED_STATE_READ';
    $report['seed_state'] = (new \Prisma\Sif\Database\FiscalSeedStateInspector())
        ->inspect($db, $tables, $columns);
    $seedLedger = in_array('sif_seed_migration', $tables, true)
        ? $db->query('SELECT SEED_FILE, SHA256 FROM sif_seed_migration')
            ->fetchAll(\PDO::FETCH_KEY_PAIR)
        : [];
    $seedRegistration = [];
    foreach ($runner->seedFiles() as $seedFile) {
        $seedName = basename($seedFile);
        if (preg_match('/^[A-Za-z0-9_.-]+\.sql$/D', $seedName) !== 1) {
            throw new \UnexpectedValueException('SEED_NAME_INVALID');
        }
        $seedRegistration[$seedName] = !in_array('sif_seed_migration', $tables, true)
            ? 'LEDGER_TABLE_MISSING'
            : (!array_key_exists($seedName, $seedLedger) ? 'REGISTRATION_MISSING'
                : (is_string($seedLedger[$seedName])
                    && hash_equals((string) hash_file('sha256', $seedFile), $seedLedger[$seedName])
                    ? 'REGISTERED_HASH_MATCH' : 'HASH_MISMATCH'));
    }
    $report['seed_registration'] = $seedRegistration;

    // Compatibility field: this is a stricter diagnostic result, never a
    // replacement for the unchanged preflight/worker migration gate.
    $report['schema_ready'] = $failedChecks === []
        && ($report['reconciliation_plan']['ok'] ?? false) === true
        && ($report['trigger_inventory']['complete'] ?? false) === true
        && in_array($report['seed_state']['status'],
            ['INITIAL_STATE_PRESENT', 'EXISTING_STATE_MATCHES_TAIL'], true);
    $report['operational_contract_verified'] = false;
    $report['next_action'] = 'REVIEW_RECONCILIATION_EVIDENCE';
    $report['diagnostic_complete'] = is_array($report['reconciliation_plan']['summary'] ?? null)
        && is_array($report['reconciliation_plan']['bootstrap_provenance'] ?? null)
        && ($report['trigger_inventory']['status'] ?? '') !== 'READ_UNAVAILABLE'
        && array_filter($report['trigger_inventory']['source_issues'] ?? [],
            static fn (array $issue): bool => ($issue['code'] ?? '') !== 'DYNAMIC_SQL_REQUIRES_REVIEW') === []
        && !in_array($report['seed_state']['status'], [
            'NOT_VERIFIED', 'READ_UNAVAILABLE', 'PREREQUISITES_MISSING',
            'ENGINE_REVIEW_REQUIRED', 'ISOLATION_REVIEW_REQUIRED',
        ], true);
    // A completed diagnostic may report unresolved drift. Unreadable sources
    // or database sections are partial observations, never a successful audit.
    $report['ok'] = $report['diagnostic_complete'];
    $report['status'] = !$report['diagnostic_complete'] ? 'PARTIAL_INSPECTION'
        : ($report['schema_ready'] ? 'SCHEMA_READY_NO_SEND' : 'SCHEMA_DRIFT_INSPECTED');
    $report['stage'] = 'FINISHED';
} catch (\Throwable) {
    $report['error_code'] = 'SIF_DRIFT_' . match ($report['stage']) {
        'CONFIG' => 'CONFIG_UNAVAILABLE',
        'DB_READ' => 'DB_OR_LEDGER_UNAVAILABLE',
        'MIGRATION_FILES' => 'MIGRATION_FILES_UNAVAILABLE',
        'SCHEMA_READ' => 'SCHEMA_INSPECT_UNAVAILABLE',
        'RECONCILIATION_PLAN' => 'RECONCILIATION_PLAN_UNAVAILABLE',
        'TRIGGER_READ' => 'TRIGGER_INSPECTION_UNAVAILABLE',
        'SEED_STATE_READ' => 'SEED_STATE_UNAVAILABLE',
        default => 'INSPECTION_FAILED',
    };
    $report['status'] = 'REVIEW_REQUIRED';
} finally {
    restore_error_handler();
}

$report['finished_at_utc'] = gmdate('Y-m-d\TH:i:s\Z');
if (!$save($report)) {
    fwrite(STDERR, "SIF_DRIFT_PRIVATE_REPORT_UNAVAILABLE\n");
    exit(1);
}
echo json_encode([
    'ok' => $report['ok'],
    'schema_ready' => $report['schema_ready'],
    'status' => $report['status'],
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($report['ok'] ? 0 : 1);
