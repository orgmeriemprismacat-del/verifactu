<?php

declare(strict_types=1);

/**
 * PAY-DEV / Comvive CLI without arguments.
 * Classify SIF migration ledger drift vs the deployed SQL files and physical
 * schema using SELECT-only queries. Never applies migrations or repairs ledger.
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
    'diagnostic_version' => 'SIF_DEV_MIGRATION_DRIFT_V2',
    'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'environment' => 'development',
    'mode' => 'READ_ONLY',
    'ok' => false,
    'schema_ready' => false,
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
    $unknownLedger = [];
    $unknownLedgerCount = 0;
    foreach (array_keys($migrationLedger) as $name) {
        if (!isset($sourceNames[$name])) {
            ++$unknownLedgerCount;
            if (is_string($name)
                && preg_match('/^[A-Za-z0-9_.-]+\.sql$/D', $name) === 1) {
                $unknownLedger[] = $name;
            }
        }
    }

    // Reconstruct the final SQL-declared trigger names in sorted migration
    // order. This is an existence-only audit, never body equivalence or DDL.
    $expectedTriggers = [];
    foreach ($runner->files() as $migrationPath) {
        $sql = (string) file_get_contents($migrationPath);
        $sql = preg_replace('~^\s*--[^\r\n]*$~m', '', $sql) ?? $sql;
        $sql = preg_replace('~/\*.*?\*/~s', '', $sql) ?? $sql;
        preg_match_all(
            '/^\s*(DROP\s+TRIGGER\s+(?:IF\s+EXISTS\s+)?|CREATE\s+TRIGGER\s+)(\x60?[A-Za-z0-9_]+\x60?)/mi',
            $sql,
            $triggerOps,
            PREG_SET_ORDER
        );
        foreach ($triggerOps as $op) {
            $name = trim($op[2], chr(96));
            if (str_starts_with(strtoupper($op[1]), 'DROP')) {
                unset($expectedTriggers[$name]);
            } else {
                $expectedTriggers[$name] = basename($migrationPath);
            }
        }
    }
    $actualTriggers = $db->query(
        'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
         WHERE TRIGGER_SCHEMA = DATABASE()'
    )->fetchAll(\PDO::FETCH_COLUMN);
    if (!is_array($actualTriggers)) {
        throw new \RuntimeException('SIF_TRIGGERS_UNREADABLE');
    }
    $missingTriggers = [];
    foreach ($expectedTriggers as $name => $origin) {
        if (!in_array($name, $actualTriggers, true)) {
            $missingTriggers[] = [
                'trigger_name' => $name,
                'latest_creation_migration' => $origin,
            ];
        }
    }
    $unexpectedTriggers = array_values(array_diff($actualTriggers, array_keys($expectedTriggers)));
    $report['trigger_inventory'] = [
        'source_expected_final_names' => count($expectedTriggers),
        'visible_actual_count' => count($actualTriggers),
        'missing_expected_count' => count($missingTriggers),
        'missing_expected' => $missingTriggers,
        'unexpected_actual_names' => array_values(array_filter(
            $unexpectedTriggers,
            static fn ($name): bool => is_string($name)
                && preg_match('/^[A-Za-z0-9_]{1,128}$/D', $name) === 1
        )),
        'definition_and_definer_verified' => false,
        'scope' => 'CREATE/DROP TRIGGER names in sorted SQL migrations only',
    ];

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
        'unknown_registration_files_safe' => $unknownLedger,
    ];
    $report['physical_schema'] = [
        'missing_tables' => $missingTables,
        'missing_columns' => $missingColumns,
        'other_failed_check_names' => $nonMigrationFailed,
        'seed_failed_check_names' => $seedFailed,
    ];
    $report['total_failed_checks'] = count($failedChecks);
    $report['schema_ready'] = $failedChecks === [] && $missingTriggers === [];
    $report['ok'] = true; // Inspection succeeded, NOT authorization to send AEAT.
    $report['status'] = $report['schema_ready'] ? 'SCHEMA_READY_NO_SEND' : 'SCHEMA_DRIFT_INSPECTED';
    $report['stage'] = 'FINISHED';
} catch (\Throwable) {
    $report['error_code'] = 'SIF_DRIFT_' . match ($report['stage']) {
        'CONFIG' => 'CONFIG_UNAVAILABLE',
        'DB_READ' => 'DB_OR_LEDGER_UNAVAILABLE',
        'MIGRATION_FILES' => 'MIGRATION_FILES_UNAVAILABLE',
        'SCHEMA_READ' => 'SCHEMA_INSPECT_UNAVAILABLE',
        default => 'INSPECTION_FAILED',
    };
    $report['status'] = 'REVIEW_REQUIRED';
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
