<?php

declare(strict_types=1);

/**
 * Real DEV TEST known-drift policy with an in-memory PDO double.
 * No MySQL connections, no additional schema, no SOAP, no DDL/DML.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Database\AeatDevTestKnownDriftGate;
use Prisma\Sif\Database\MigrationRunner;

final class AeatBridgeStubStatement extends PDOStatement
{
    public function __construct(private array $result) {}
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode !== PDO::FETCH_KEY_PAIR) {
            throw new RuntimeException('Fixture only returns KEY_PAIR');
        }
        return $this->result;
    }
}
final class AeatBridgeStubDatabase extends PDO
{
    public function __construct(private array $ledger, private array $seeds = []) {}
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        if (str_contains($query, 'FROM sif_schema_migration')) {
            return new AeatBridgeStubStatement($this->ledger);
        }
        if (str_contains($query, 'FROM sif_seed_migration')) {
            return new AeatBridgeStubStatement($this->seeds);
        }
        throw new RuntimeException('Unexpected SQL in no-database test');
    }
    public function exec(string $statement): int|false
    {
        throw new RuntimeException('NO_SQL_WRITE_ALLOWED');
    }
    public function beginTransaction(): bool
    {
        throw new RuntimeException('NO_TRANSACTION_ALLOWED');
    }
}
$runner = new MigrationRunner(dirname(__DIR__) . '/database');
$files = $runner->files();
$csv = fopen(dirname(__DIR__, 2) . '/documentacio/07-operacio-i-desplegaments/'
    . 'PAY-DEV-AEAT-MIGRATION-DRIFT-V3-85-FILES-2026-11-12.csv', 'rb');
if ($csv === false) throw new RuntimeException('Missing V3 source inventory');
$headers = fgetcsv($csv);
if (!is_array($headers)) throw new RuntimeException('Invalid V3 CSV header');
$pending = [];
while (($data = fgetcsv($csv)) !== false) {
    if (count($data) !== count($headers)) throw new RuntimeException('Invalid V3 CSV');
    $record = array_combine($headers, $data);
    if (!is_array($record) || ($record['registration_observed'] ?? null) !== 'ABSENT') {
        throw new RuntimeException('V3 source is no longer the observed baseline');
    }
    $pending[] = $record['migration_file'];
}
fclose($csv);
$pending[] = '2026_11_12_000001_uc010_reject_null_payload_hash.sql';
$pending[] = '2026_11_12_000002_uc090_reviewer_action_capacity.sql';
sort($pending, SORT_STRING);
if (count($files) !== 147 || count($pending) !== 87) {
    throw new RuntimeException('Source inventory changed: update the known-drift policy before testing');
}
$ledger = $checks = [];
foreach ($files as $path) {
    $name = basename($path);
    $checks['migration:' . $name] = !in_array($name, $pending, true);
    if ($checks['migration:' . $name]) {
        $ledger[$name] = hash_file('sha256', $path);
    }
}
$checks['seed:2026_06_02_000001_seed_sif_core.sql'] = false;
$checks['seed_ledger_no_unknown_files'] = true;
$checks['migration_ledger_no_unknown_files'] = true;
$checks['sif_seed_migration_table'] = true;
$checks['factura_registres_table'] = true;
if (count($ledger) !== 60) throw new RuntimeException('Baseline ledger fixture invalid');
$gate = new AeatDevTestKnownDriftGate();
$passed = 0;
$run = static function (string $name, bool $expectPass, array $ledgerRows,
    array $seedRows, array $observed) use ($gate, $runner, &$passed): void {
    $ok = false;
    try {
        $gate->assertKnownLedgerDrift(new AeatBridgeStubDatabase($ledgerRows, $seedRows),
            $runner, $observed);
        $ok = true;
    } catch (RuntimeException) {}
    if ($ok !== $expectPass) {
        throw new RuntimeException('FAIL: ' . $name);
    }
    $passed++;
};

$run('exact_current_dev_drift', true, $ledger, [], $checks);
$run('ledger_row_missing', false, array_slice($ledger, 1, null, true), [], $checks);
$modified = $checks;
$modified['factura_registres_table'] = false;
$run('real_schema_discrepancy', false, $ledger, [], $modified);
$modified = $checks;
$modified['migration_ledger_no_unknown_files'] = false;
$run('unknown_ledger_file', false, $ledger, [], $modified);
$modified = $checks;
$registeredName = array_key_first($ledger);
$modified['migration:' . $registeredName] = false;
$run('registered_sha_mismatch', false, $ledger, [], $modified);
$run('seed_retroactively_claimed', false, $ledger,
    ['2026_06_02_000001_seed_sif_core.sql' => str_repeat('a', 64)], $checks);
$modified = $checks;
$modified['migration:unreviewed-new-source.sql'] = false;
$run('unreviewed_new_pending_sql', false, $ledger, [], $modified);
$modified = $checks;
unset($modified['migration:' . $pending[0]]);
$run('missing_source_check', false, $ledger, [], $modified);
$modified = $checks;
$registeredWithPending = $ledger;
$registeredWithPending[$pending[0]] = str_repeat('b',64);
$run('pending_retroregistration', false, $registeredWithPending, [], $modified);

// Verify Git object pinning in a separate temporary file tree. No DB is ever
// opened and no file inside the checked-in migration directory is modified.
$fixture = sys_get_temp_dir() . '/prisma-aeat-test-source-' . bin2hex(random_bytes(8));
if (!mkdir($fixture, 0700)) {
    throw new RuntimeException('Cannot create offline source fixture');
}
try {
    $dir = $fixture . '/migrations';
    if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create migration fixture');
    foreach ($files as $path) {
        if (!copy($path, $dir . '/' . basename($path))) {
            throw new RuntimeException('Cannot prepare migration fixture source');
        }
    }
    $fixtureRunner = new MigrationRunner($fixture);
    $gate->assertKnownLedgerDrift(new AeatBridgeStubDatabase($ledger, []),
        $fixtureRunner, $checks);
    $passed++; // Exact copied source bytes are accepted.
    $target = $dir . '/' . $pending[0];
    if (file_put_contents($target, "\n-- deliberate offline test mutation\n", FILE_APPEND) === false) {
        throw new RuntimeException('Unable to mutate disposable fixture');
    }
    $ok = false;
    try {
        $gate->assertKnownLedgerDrift(new AeatBridgeStubDatabase($ledger, []),
            $fixtureRunner, $checks);
        $ok = true;
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'DEV_TEST_PENDING_SOURCE_BLOB_CHANGED') {
            throw new RuntimeException('Unexpected source mutation result: '.$e->getMessage());
        }
    }
    if ($ok) throw new RuntimeException('Changed pending SQL source unexpectedly accepted');
    $passed++;
} finally {
    foreach (glob($fixture . '/migrations/*.sql') ?: [] as $path) unlink($path);
    if (is_dir($fixture . '/migrations')) rmdir($fixture . '/migrations');
    if (is_dir($fixture)) rmdir($fixture);
}

$originalEnv = getenv('SIF_ENV');
$originalToggle = getenv('SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED');
try {
    putenv('SIF_ENV=development');
    putenv('SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED=1');
    if (!AeatDevTestKnownDriftGate::enabled(['env'=>'development','aeat'=>['mode'=>'test']])) {
        throw new RuntimeException('DEV_TEST_MODE_NOT_AVAILABLE_WHEN_EXPLICIT');
    }
    foreach ([
        ['env'=>'production','aeat'=>['mode'=>'production']],
        ['env'=>'preproduction','aeat'=>['mode'=>'test']],
        ['env'=>'development','aeat'=>['mode'=>'production']],
    ] as $config) {
        if (AeatDevTestKnownDriftGate::enabled($config)) {
            throw new RuntimeException('DEV_ONLY_GATE_ESCAPED');
        }
    }
    $passed++;
    putenv('SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED=0');
    if (AeatDevTestKnownDriftGate::enabled(['env'=>'development','aeat'=>['mode'=>'test']])) {
        throw new RuntimeException('DEV_TEST_GATE_MUST_DEFAULT_OFF');
    }
    $passed++;
} finally {
    $originalEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $originalEnv);
    $originalToggle === false ? putenv('SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED')
        : putenv('SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED=' . $originalToggle);
}

$worker = file_get_contents(dirname(__DIR__) . '/scripts/run-aeat-worker.php');
$preflight = file_get_contents(dirname(__DIR__) . '/scripts/preflight-aeat-worker.php');
$manifest = json_decode((string) file_get_contents(dirname(__DIR__)
    . '/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
if (!is_string($worker) || !is_string($preflight)) throw new RuntimeException('Missing scripts');
if (substr_count($worker, 'AeatDevTestKnownDriftGate') < 2
    || substr_count($preflight, 'AeatDevTestKnownDriftGate') < 2
    || strpos($worker, 'new MigrationRunner(') >= strpos($worker, 'new SerialWorker(')
    || strpos($preflight, 'new MigrationRunner(') >= strpos($preflight, 'new FiscalQueueMetricsRepository(')
    || !in_array('src/Database/AeatDevTestKnownDriftGate.php', $manifest['sifFiles'] ?? [], true)) {
    throw new RuntimeException('CLI gate or deployment manifest missing');
}
$passed++;
echo "AEAT DEV known drift bridge offline: {$passed} PASS, 0 FAIL; NO MYSQL / NO SOAP\n";
