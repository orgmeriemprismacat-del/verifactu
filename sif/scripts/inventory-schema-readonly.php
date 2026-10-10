<?php
declare(strict_types=1);
/** Read-only inventory. No DDL, DML, seeds, migration ledger writes or remote changes. */
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\MigrationRunner;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(2);
}
$root = dirname(__DIR__);
$config = require $root . '/config/sif.php';
$env = (string) ($config['env'] ?? '');
$expected = ['development' => 'sif_dev', 'test' => 'sif_test', 'preproduction' => 'sif_pre'][$env] ?? '';
if ($env === 'production') {
    // Production may be inspected ONLY with an explicit opt-in to its fixed, documented schema.
    if (trim((string) (getenv('SIF_SCHEMA_EXPECTED_DATABASE') ?: '')) !== 'factures') {
        fwrite(STDERR, "Production inventory requires SIF_SCHEMA_EXPECTED_DATABASE=factures.\n");
        exit(2);
    }
    $expected = 'factures';
}
if ($expected === '' || !preg_match('/^[a-zA-Z0-9_]+$/D', $expected) || !getenv('SIF_DB_DSN')) {
    fwrite(STDERR, "Explicit environment, target database and SIF_DB_DSN required.\n");
    exit(2);
}
try {
    $db = ConnectionFactory::make($config);
    $actual = (string) $db->query('SELECT DATABASE()')->fetchColumn();
    if ($actual !== $expected) {
        throw new RuntimeException('Environment/database mismatch');
    }
    $runner = new MigrationRunner($root . '/database');
    $files = $runner->files();
    $declared = [];
    $duplicate = [];
    foreach ($files as $file) {
        preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?([a-zA-Z_]\w*)/i', (string) file_get_contents($file), $matches);
        foreach ($matches[1] as $table) {
            if (isset($declared[$table])) {
                $duplicate[$table] = [$declared[$table], basename($file)];
            } else {
                $declared[$table] = basename($file);
            }
        }
    }
    $tables = $db->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
    $columns = $db->query('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
    $missingColumns = [];
    foreach ($runner->expectedSchema() as $table => $expectedColumns) {
        if (in_array($table, $tables, true)) {
            $diff = array_values(array_diff(array_unique($expectedColumns), $columns[$table] ?? []));
            if ($diff !== []) $missingColumns[$table] = $diff;
        }
    }
    $ledgerPresent = in_array('sif_schema_migration', $tables, true);
    $ledger = $ledgerPresent ? $db->query('SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration')->fetchAll(PDO::FETCH_KEY_PAIR) : [];
    $pending = $changed = [];
    $known = [];
    foreach ($files as $file) {
        $name = basename($file);
        $known[$name] = true;
        if (!isset($ledger[$name])) {
            $pending[] = $name;
        } elseif (!hash_equals(hash_file('sha256', $file), (string) $ledger[$name])) {
            $changed[] = $name;
        }
    }
    $unknown = array_values(array_diff(array_keys($ledger), array_keys($known)));
    $missingTables = array_values(array_diff(array_keys($declared), $tables));
    sort($missingTables);
    $ok = $ledgerPresent && $pending === [] && $changed === [] && $unknown === []
        && $missingTables === [] && $missingColumns === [];
    $result = [
        'environment' => $env, 'database' => $actual,
        'mysql_version' => (string) $db->query('SELECT VERSION()')->fetchColumn(),
        'read_only' => true, 'migration_files' => count($files),
        'declared_tables' => count($declared), 'actual_table_count' => count($tables),
        'ledger_present' => $ledgerPresent, 'pending_migrations' => $pending,
        'changed_migration_hashes' => $changed, 'unknown_ledger_entries' => $unknown,
        'missing_tables' => $missingTables, 'missing_columns_heuristic' => $missingColumns,
        'duplicate_create_contracts_to_review' => $duplicate,
        'inventory_ok' => $ok,
        'note' => 'Not a foreign-key/index/trigger audit or production-readiness certification.',
    ];
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($ok ? 0 : 1);
} catch (Throwable $exception) {
    fwrite(STDERR, "Read-only inventory failed: " . $exception->getMessage() . "\n");
    exit(2);
}
