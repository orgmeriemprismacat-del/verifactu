<?php

declare(strict_types=1);

/**
 * Exercise the actual Comvive entry point in disposable application roots.
 * Real diagnostic helpers and checked-in SQL; synthetic PDO and audit results.
 * No MySQL connection, migration execution, transport or runtime activation.
 * Run: php sif/tests/run-aeat-migration-drift-cli-offline.php
 */

$sourceRoot = dirname(__DIR__);
$runtimeSources = [];
foreach ([
    'scripts/comvive-sif-migration-drift-inspect.php', 'src/autoload.php',
    'src/Database/MigrationReconciliationPlan.php', 'src/Database/MigrationTriggerInventory.php',
    'src/Database/FiscalSeedStateInspector.php',
] as $path) {
    $bytes = file_get_contents($sourceRoot . '/' . $path);
    if (!is_string($bytes)) throw new RuntimeException('Diagnostic source unavailable');
    $runtimeSources[$path] = $bytes;
}

function aeatDriftAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function aeatDriftRemove(string $path): void
{
    if (is_link($path) || is_file($path)) {
        unlink($path);
        return;
    }
    if (!is_dir($path)) return;
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') aeatDriftRemove($path . '/' . $entry);
    }
    rmdir($path);
}

function aeatDriftWithFixture(string $sourceRoot, array $runtimeSources, callable $check): void
{
    $root = sys_get_temp_dir() . '/sif-drift-cli-' . bin2hex(random_bytes(8));
    mkdir($root, 0700);
    try {
        foreach (['scripts', 'src/Database', 'config', 'private', 'database/migrations',
            'database/seeds', 'database/bootstrap'] as $directory) {
            if (!is_dir($root . '/' . $directory)) mkdir($root . '/' . $directory, 0700, true);
        }
        foreach ($runtimeSources as $path => $bytes) file_put_contents($root . '/' . $path, $bytes);
        foreach (['migrations', 'seeds', 'bootstrap'] as $directory) {
            foreach (glob($sourceRoot . '/database/' . $directory . '/*.sql') ?: [] as $file) {
                if (!copy($file, $root . '/database/' . $directory . '/' . basename($file))) {
                    throw new RuntimeException('Cannot prepare source fixture');
                }
            }
        }
        $bootstrap = (string) file_get_contents($root . '/database/bootstrap/sif_dev_full_2026-10-11.sql');
        preg_match_all(
            "/^INSERT INTO sif_schema_migration \\(MIGRATION_FILE, SHA256\\) VALUES \\('([^']+)', '([a-f0-9]{64})'\\);$/m",
            $bootstrap, $matches, PREG_SET_ORDER
        );
        $ledger = [];
        foreach ($matches as $match) $ledger[$match[1]] = $match[2];
        aeatDriftAssert(count($ledger) === 60, 'Bootstrap fixture must contain 60 exact entries');
        $checks = ['migration_ledger_no_unknown_files' => true, 'sif_seed_migration_table' => true];
        foreach (glob($root . '/database/migrations/*.sql') ?: [] as $file) {
            $checks['migration:' . basename($file)] = isset($ledger[basename($file)]);
        }
        $checks['seed:2026_06_02_000001_seed_sif_core.sql'] = false;
        aeatDriftAssert(count(array_filter($checks, static fn (bool $ok): bool => !$ok)) === 86,
            'Canonical audit fixture must contain 85 migration failures and one seed failure');
        $columns = [
            'sif_schema_migration' => ['MIGRATION_FILE', 'SHA256', 'APPLIED_AT'],
            'sif_seed_migration' => ['SEED_FILE', 'SHA256', 'APPLIED_AT'],
            'fiscal_chain_state' => ['ID', 'LAST_FISCAL_ORDER', 'LAST_HASH'],
            'factura_registres' => ['FISCAL_ORDER', 'HASH_FACT'],
            'aeat_submission_attempt' => ['RELEASE_ID'],
        ];
        file_put_contents($root . '/fixture.json', json_encode([
            'ledger' => $ledger, 'checks' => $checks, 'columns' => $columns,
        ], JSON_THROW_ON_ERROR));

        file_put_contents($root . '/config/sif.php', <<<'PHP'
<?php
function aeatFixtureTrace(string $event): void {
    file_put_contents(dirname(__DIR__) . '/trace.jsonl', json_encode($event) . "\n", FILE_APPEND);
}
aeatFixtureTrace('CONFIG_READ');
return ['env' => getenv('AEAT_FIXTURE_CONFIG_ENV') ?: 'development'];
PHP);

        file_put_contents($root . '/src/Database/ConnectionFactory.php', <<<'PHP'
<?php
namespace Prisma\Sif\Database;
final class ConnectionFactory {
    public static function make(array $config): \PDO {
        \aeatFixtureTrace('SYNTHETIC_CONNECTION_ONLY');
        return new DriftCliFixturePdo(json_decode(
            (string) file_get_contents(dirname(__DIR__, 2) . '/fixture.json'), true, 512, JSON_THROW_ON_ERROR));
    }
}
final class DriftCliFixtureStatement extends \PDOStatement {
    public function __construct(private mixed $value) {}
    public function fetchColumn(int $column = 0): mixed { return $this->value; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array {
        if (!is_array($this->value)) throw new \RuntimeException('Fixture requires array result');
        return $this->value;
    }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $orientation = \PDO::FETCH_ORI_NEXT,
        int $offset = 0): mixed { return $this->value; }
}
final class DriftCliFixturePdo extends \PDO {
    public function __construct(private array $fixture) {} // Deliberately never opens a PDO connection.
    public function inTransaction(): bool { return false; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): \PDOStatement|false {
        if (preg_match('/^\s*SELECT\b/i', $query) !== 1) return $this->forbidden();
        if (trim($query) === 'SELECT DATABASE()') {
            \aeatFixtureTrace('READ_DATABASE_NAME');
            return new DriftCliFixtureStatement(getenv('AEAT_FIXTURE_DB') ?: 'sif_dev');
        }
        if (str_contains($query, 'information_schema.TABLES') && str_contains($query, 'ENGINE')) {
            \aeatFixtureTrace('READ_ENGINES');
            return new DriftCliFixtureStatement(['fiscal_chain_state' => 'InnoDB', 'factura_registres' => 'InnoDB']);
        }
        if (str_contains($query, 'information_schema.TABLES')) {
            \aeatFixtureTrace('READ_TABLES');
            return new DriftCliFixtureStatement(array_keys($this->fixture['columns']));
        }
        if (str_contains($query, 'FROM sif_schema_migration')) {
            \aeatFixtureTrace('READ_MIGRATION_LEDGER');
            return new DriftCliFixtureStatement($this->fixture['ledger']);
        }
        if (str_contains($query, 'information_schema.COLUMNS')) {
            \aeatFixtureTrace('READ_COLUMNS');
            return new DriftCliFixtureStatement($this->fixture['columns']);
        }
        if (str_contains($query, 'information_schema.TRIGGERS')) {
            \aeatFixtureTrace('READ_TRIGGERS');
            if (getenv('AEAT_FIXTURE_TRIGGER_READ') === 'error') {
                throw new \RuntimeException('private-database-secret ' . __FILE__);
            }
            return new DriftCliFixtureStatement([]);
        }
        if (str_contains($query, '@@SESSION.transaction_isolation')) {
            \aeatFixtureTrace('READ_ISOLATION');
            return new DriftCliFixtureStatement('REPEATABLE-READ');
        }
        if (str_contains($query, 'AS state_rows')) {
            \aeatFixtureTrace('READ_STATE_AND_TAIL');
            return new DriftCliFixtureStatement([
                'state_rows' => '1', 'root_rows' => '1', 'record_rows' => '3', 'distinct_orders' => '3',
                'first_order' => '1', 'last_order' => '3', 'state_is_initial' => '0', 'state_matches_tail' => '1',
            ]);
        }
        if (str_contains($query, 'FROM sif_seed_migration')) {
            \aeatFixtureTrace('READ_SEED_LEDGER');
            return new DriftCliFixtureStatement([]);
        }
        \aeatFixtureTrace('UNEXPECTED_QUERY');
        throw new \RuntimeException('Unexpected synthetic query');
    }
    private function forbidden(): never {
        \aeatFixtureTrace('FORBIDDEN_OPERATION');
        throw new \RuntimeException('No mutation is permitted in CLI fixture');
    }
    public function exec(string $statement): int|false { return $this->forbidden(); }
    public function prepare(string $query, array $options = []): \PDOStatement|false { return $this->forbidden(); }
    public function beginTransaction(): bool { return $this->forbidden(); }
    public function commit(): bool { return $this->forbidden(); }
    public function rollBack(): bool { return $this->forbidden(); }
}
PHP);

        file_put_contents($root . '/src/Database/MigrationRunner.php', <<<'PHP'
<?php
namespace Prisma\Sif\Database;
final class MigrationRunner {
    public function __construct(private string $databaseDir) {}
    public function files(): array {
        $files = glob($this->databaseDir . '/migrations/*.sql') ?: [];
        sort($files, SORT_STRING);
        return $files;
    }
    public function seedFiles(): array {
        $files = glob($this->databaseDir . '/seeds/*.sql') ?: [];
        sort($files, SORT_STRING);
        return $files;
    }
    private function fixture(): array {
        return json_decode((string) file_get_contents(dirname($this->databaseDir) . '/fixture.json'),
            true, 512, JSON_THROW_ON_ERROR);
    }
    public function inspect(\PDO $db): array {
        \aeatFixtureTrace('SYNTHETIC_CANONICAL_AUDIT');
        return $this->fixture()['checks'];
    }
    public function expectedSchema(): array { return $this->fixture()['columns']; }
}
PHP);
        $check($root);
    } finally {
        aeatDriftRemove($root);
    }
}

function aeatDriftRun(string $root, array $overrides = [], array $arguments = []): array
{
    $environment = [
        'SIF_ENV' => 'development', 'AEAT_FIXTURE_CONFIG_ENV' => 'development',
        'AEAT_FIXTURE_DB' => 'sif_dev', 'AEAT_FIXTURE_TRIGGER_READ' => 'ok',
    ];
    foreach (['PATH', 'LD_LIBRARY_PATH', 'PHPRC', 'PHP_INI_SCAN_DIR'] as $key) {
        $value = getenv($key);
        if (is_string($value)) $environment[$key] = $value;
    }
    $environment = array_replace($environment, $overrides);
    $command = array_merge([PHP_BINARY, '-d', 'display_errors=1', '-d', 'log_errors=0',
        $root . '/scripts/comvive-sif-migration-drift-inspect.php'], $arguments);
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes, $root, $environment);
    if (!is_resource($process)) throw new RuntimeException('Cannot launch native CLI fixture');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    $target = $root . '/private/logs/sif-migration-drift-last.json';
    $report = is_file($target)
        ? json_decode((string) file_get_contents($target), true, 512, JSON_THROW_ON_ERROR) : null;
    $trace = [];
    foreach (is_file($root . '/trace.jsonl') ? file($root . '/trace.jsonl', FILE_IGNORE_NEW_LINES) : [] as $line) {
        $trace[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    }
    foreach (['FORBIDDEN_OPERATION', 'UNEXPECTED_QUERY'] as $forbidden) {
        aeatDriftAssert(!in_array($forbidden, $trace, true), 'Unexpected SQL/mutation attempted: ' . $forbidden);
    }
    $combined = $stdout . $stderr . json_encode($report, JSON_THROW_ON_ERROR);
    aeatDriftAssert(!str_contains($combined, $root), 'Private fixture path leaked into report or CLI output');
    aeatDriftAssert(!str_contains($combined, 'private-database-secret'), 'Synthetic exception detail leaked');
    return compact('exit', 'stdout', 'stderr', 'report', 'trace', 'target');
}

$passed = $failed = 0;
$test = static function (string $name, callable $check) use (&$passed, &$failed, $sourceRoot, $runtimeSources): void {
    try {
        aeatDriftWithFixture($sourceRoot, $runtimeSources, $check);
        ++$passed;
        echo "PASS {$name}\n";
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, "FAIL {$name}: {$error->getMessage()}\n");
    }
};

$test('real CLI preserves the original 86 failures and writes a private, non-authorizing report', static function (string $root): void {
    $run = aeatDriftRun($root);
    $report = $run['report'];
    aeatDriftAssert($run['exit'] === 0 && $run['stderr'] === '', 'Inspection did not complete cleanly');
    aeatDriftAssert($report['ok'] === true && $report['diagnostic_complete'] === true, 'Completed inspection not recorded');
    aeatDriftAssert($report['status'] === 'SCHEMA_DRIFT_INSPECTED', 'Unresolved drift must remain visible');
    aeatDriftAssert($report['total_failed_checks'] === 86, 'Original 86 failed checks were lost');
    aeatDriftAssert($report['migration_ledger']['registered_rows'] === 60, 'Registry fixture not read');
    aeatDriftAssert($report['migration_ledger']['missing_registration_count'] === 85, 'Missing registrations changed');
    aeatDriftAssert($report['worker_schema_gate']['failed_check_count'] === 86, 'Worker gate failure was obscured');
    aeatDriftAssert($report['worker_schema_gate']['passed'] === false, 'Historical gate incorrectly passed');
    aeatDriftAssert($report['reconciliation_plan']['bootstrap_provenance']['actual_ledger_exact_match'] === true,
        'Exact bootstrap provenance not recognized');
    aeatDriftAssert($report['trigger_inventory']['counts']['MISSING'] === 16, 'Missing static triggers not reported');
    aeatDriftAssert($report['seed_state']['status'] === 'EXISTING_STATE_MATCHES_TAIL', 'Existing chain tail not observed');
    aeatDriftAssert($report['seed_state']['full_chain_integrity_verified'] === false, 'Tail match became full chain proof');
    aeatDriftAssert($report['seed_registration']['2026_06_02_000001_seed_sif_core.sql'] === 'REGISTRATION_MISSING',
        'Missing seed registration was conflated with its physical state');
    foreach (['ready_to_send', 'auto_apply_allowed', 'schema_ready', 'operational_contract_verified'] as $key) {
        aeatDriftAssert($report[$key] === false, 'Diagnostic incorrectly authorized: ' . $key);
    }
    aeatDriftAssert((fileperms($run['target']) & 0777) === 0600, 'Private report must be mode 0600');
    aeatDriftAssert(in_array('SYNTHETIC_CANONICAL_AUDIT', $run['trace'], true), 'Canonical audit fixture was skipped');
    aeatDriftAssert(in_array('READ_STATE_AND_TAIL', $run['trace'], true), 'Physical state read was skipped');
});

$test('non-DEV environment blocks before obtaining a database object', static function (string $root): void {
    $run = aeatDriftRun($root, ['SIF_ENV' => 'preproduction']);
    aeatDriftAssert($run['exit'] === 1, 'Non-DEV invocation must fail');
    aeatDriftAssert($run['report']['error_code'] === 'SIF_DRIFT_CONFIG_UNAVAILABLE', 'Wrong environment failure category');
    aeatDriftAssert(!in_array('SYNTHETIC_CONNECTION_ONLY', $run['trace'], true), 'Non-DEV invocation reached DB factory');
});

$test('configured non-DEV environment also blocks before the database object', static function (string $root): void {
    $run = aeatDriftRun($root, ['AEAT_FIXTURE_CONFIG_ENV' => 'production']);
    aeatDriftAssert($run['exit'] === 1, 'Configured production invocation must fail');
    aeatDriftAssert(!in_array('SYNTHETIC_CONNECTION_ONLY', $run['trace'], true), 'Configuration mismatch reached DB factory');
});

$test('wrong database blocks before reading migration or fiscal data', static function (string $root): void {
    $run = aeatDriftRun($root, ['AEAT_FIXTURE_DB' => 'sif_pre']);
    aeatDriftAssert($run['exit'] === 1, 'Wrong database must fail');
    aeatDriftAssert($run['report']['error_code'] === 'SIF_DRIFT_DB_OR_LEDGER_UNAVAILABLE', 'Wrong database failure category');
    foreach (['READ_TABLES', 'READ_MIGRATION_LEDGER', 'READ_STATE_AND_TAIL'] as $event) {
        aeatDriftAssert(!in_array($event, $run['trace'], true), 'Wrong database continued beyond identity check');
    }
});

$test('arguments are rejected before configuration or private report creation', static function (string $root): void {
    $run = aeatDriftRun($root, [], ['--apply']);
    aeatDriftAssert($run['exit'] === 1, 'Unexpected argument must fail');
    aeatDriftAssert($run['report'] === null && $run['trace'] === [], 'Argument rejection read configuration or wrote a report');
    aeatDriftAssert(str_contains($run['stderr'], 'SIF_MIGRATION_DRIFT_CLI_ONLY'), 'Argument rejection reason missing');
});

$test('missing bootstrap source produces a redacted partial inspection with the 86 failures intact', static function (string $root): void {
    unlink($root . '/database/bootstrap/sif_dev_full_2026-10-11.sql');
    $run = aeatDriftRun($root);
    aeatDriftAssert($run['exit'] === 1, 'Missing source must not produce success exit');
    aeatDriftAssert($run['report']['status'] === 'PARTIAL_INSPECTION', 'Missing source not reported as partial');
    aeatDriftAssert($run['report']['diagnostic_complete'] === false, 'Missing source incorrectly marked complete');
    aeatDriftAssert($run['report']['total_failed_checks'] === 86, 'Earlier historical failures lost after source error');
    aeatDriftAssert($run['report']['ready_to_send'] === false && $run['report']['auto_apply_allowed'] === false,
        'Partial report authorized operation');
});

$test('unreadable trigger metadata is partial and never leaks exception details', static function (string $root): void {
    $run = aeatDriftRun($root, ['AEAT_FIXTURE_TRIGGER_READ' => 'error']);
    aeatDriftAssert($run['exit'] === 1, 'Unreadable trigger metadata must not produce success exit');
    aeatDriftAssert($run['report']['status'] === 'PARTIAL_INSPECTION', 'Unreadable metadata not reported as partial');
    aeatDriftAssert($run['report']['trigger_inventory']['status'] === 'READ_UNAVAILABLE', 'Trigger read failure hidden');
    aeatDriftAssert($run['report']['total_failed_checks'] === 86, 'Original failures obscured');
    aeatDriftAssert($run['report']['ready_to_send'] === false, 'Unreadable metadata authorized sending');
});

foreach ($runtimeSources as $path => $bytes) {
    if (file_get_contents($sourceRoot . '/' . $path) !== $bytes) {
        ++$failed;
        fwrite(STDERR, "FAIL diagnostic runtime source changed during the integration test\n");
        break;
    }
}
echo "Migration drift CLI offline: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
