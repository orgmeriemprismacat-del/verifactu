<?php

declare(strict_types=1);

// Opt-in integration test. Creates NEW migration_lab_* schemas only and keeps
// them for inspection. Never runs MigrationRunner, seeds, DROP or TRUNCATE.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\SifUnregisteredDashboardSchemaGuard;

$socket = getenv('PRISMA_DASHBOARD_GUARD_MYSQL_SOCKET');
if (!is_string($socket) || $socket === '') {
    fwrite(STDERR, "SKIP: set PRISMA_DASHBOARD_GUARD_MYSQL_SOCKET to an isolated MySQL socket\n");
    exit(77);
}
$user = getenv('PRISMA_DASHBOARD_GUARD_MYSQL_USER') ?: 'root';
$password = getenv('PRISMA_DASHBOARD_GUARD_MYSQL_PASSWORD') ?: '';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
$dsn = 'mysql:unix_socket=' . $socket . ';charset=utf8mb4';
$admin = new PDO($dsn, $user, $password, $options);
$version = (string) $admin->query('SELECT VERSION()')->fetchColumn();
$partialRevokes = $admin->query('SELECT @@partial_revokes')->fetchColumn();
if (preg_match('/^8\.(0|4)\./', $version) !== 1) throw new RuntimeException('This fixture qualifies MySQL 8.0/8.4 only');

final class ReadOnlyDashboardGuardPdo extends PDO
{
    public int $selects = 0;
    public int $attemptedWrites = 0;
    private function requireSelect(string $sql): void
    {
        if (preg_match('/^SELECT\b/i', ltrim($sql)) !== 1) {
            ++$this->attemptedWrites;
            throw new LogicException('Dashboard guard attempted a non-SELECT statement');
        }
        ++$this->selects;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->requireSelect($query);
        return parent::prepare($query, $options);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        $this->requireSelect($query);
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
    }
    public function exec(string $statement): int|false
    {
        ++$this->attemptedWrites;
        throw new LogicException('Dashboard guard must never exec');
    }
}

$metadata = json_decode((string) file_get_contents(__DIR__ . '/Fixtures/unregistered-dashboard-metadata-2026-10-28.json'), true, 512, JSON_THROW_ON_ERROR);
$canonicalPath = dirname(__DIR__, 2) . '/' . $metadata['provenance']['canonical_migration'];
$canonical = (string) file_get_contents($canonicalPath);
if (!hash_equals($metadata['provenance']['canonical_migration_sha256'], hash('sha256', $canonical))) {
    throw new RuntimeException('Canonical SQL changed: fixture construction needs review');
}

// A closed, pinned fixture transformation of the original CREATE statements.
// This models the known initial schema, which has none of the eight CHECKs;
// it does not execute a CHECK removal against an existing database.
$checks = [
    'chk_sif_panel_notification_severity', 'chk_sif_panel_notification_status',
    'chk_sif_panel_target_channel', 'chk_sif_panel_target_type', 'chk_sif_panel_target_all',
    'chk_sif_panel_user_state_channel', 'chk_sif_dashboard_alert_operator', 'chk_sif_dashboard_alert_severity',
];
$removed = [];
$lines = explode("\n", $canonical);
foreach ($lines as $i => $line) {
    if (preg_match('/^    CONSTRAINT (chk_sif_[a-z_]+) CHECK \(.+\),?$/D', $line, $match) === 1) {
        $removed[] = $match[1];
        unset($lines[$i]);
    }
}
if ($removed !== $checks) throw new LogicException('Initial-state fixture CHECK list changed');
$initial = str_replace(",\n) ENGINE=", "\n) ENGINE=", implode("\n", $lines));

function replaceFixture(string $sql, string $before, string $after): string
{
    if (substr_count($sql, $before) !== 1) throw new LogicException('Fixture replacement is not unique');
    return str_replace($before, $after, $sql);
}

/** All metadata and row counts are measured outside the guard connection. */
function dashboardSnapshot(PDO $db): array
{
    $result = [];
    foreach ([
        'tables' => 'SELECT TABLE_NAME,ENGINE,TABLE_COLLATION,CREATE_OPTIONS FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME',
        'columns' => 'SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,COLLATION_NAME,GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION',
        'indexes' => 'SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE,COLLATION,IS_VISIBLE,EXPRESSION FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX',
        'fk' => 'SELECT k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION,k.COLUMN_NAME,k.REFERENCED_TABLE_SCHEMA,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.UPDATE_RULE,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.TABLE_SCHEMA=DATABASE() ORDER BY k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION',
        'checks' => "SELECT TABLE_NAME,CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND CONSTRAINT_TYPE='CHECK' ORDER BY TABLE_NAME,CONSTRAINT_NAME",
        'triggers' => 'SELECT EVENT_OBJECT_TABLE,TRIGGER_NAME,ACTION_TIMING,EVENT_MANIPULATION,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY EVENT_OBJECT_TABLE,TRIGGER_NAME',
    ] as $key => $sql) $result[$key] = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    $result['rows'] = [];
    foreach ($result['tables'] as $table) {
        $name = $table['TABLE_NAME'];
        if (preg_match('/^sif_(panel_notification(?:_target|_user_state)?|dashboard_(user_preference|alert_rule))$/D', $name) !== 1) {
            throw new RuntimeException('Unexpected fixture table');
        }
        $result['rows'][$name] = (int) $db->query('SELECT COUNT(*) FROM `' . $name . '`')->fetchColumn();
    }
    $result['ledger_tables'] = (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('sif_schema_migration','sif_seed_migration')")->fetchColumn();
    return $result;
}

$runPrefix = 'migration_lab_dashguard_' . bin2hex(random_bytes(5));
$cases = [];
$firstSchema = null;
function nativeCase(string $label, ?string $fixtureSql, ?string $expectedError, ?string $extraSql = null): string
{
    global $admin, $dsn, $user, $password, $options, $runPrefix, $cases;
    $schema = $runPrefix . '_' . str_pad((string) count($cases), 2, '0', STR_PAD_LEFT);
    if (preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D', $schema) !== 1) throw new LogicException('Unsafe lab schema name');
    $admin->exec('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
    $db = new PDO($dsn . ';dbname=' . $schema, $user, $password, $options);
    if ((string) $db->query('SELECT DATABASE()')->fetchColumn() !== $schema) throw new RuntimeException('Lab schema mismatch');
    if ($fixtureSql !== null) $db->exec($fixtureSql);
    if ($extraSql !== null) $db->exec($extraSql);
    $before = dashboardSnapshot($db);
    if ($before['ledger_tables'] !== 0 || array_sum($before['rows']) !== 0) throw new RuntimeException('Fixture must contain no ledger or business rows');
    $readonly = new ReadOnlyDashboardGuardPdo($dsn . ';dbname=' . $schema, $user, $password, $options);
    $caught = null;
    try {
        (new SifUnregisteredDashboardSchemaGuard())->assertBefore($readonly);
        if ($expectedError === null) (new SifUnregisteredDashboardSchemaGuard())->assertBefore($readonly);
    } catch (RuntimeException $error) {
        $caught = $error->getMessage();
    }
    $after = dashboardSnapshot($db);
    $same = $before === $after;
    $passed = $same && $readonly->attemptedWrites === 0 && $readonly->selects > 0
        && ($expectedError === null ? $caught === null : is_string($caught) && str_contains($caught, $expectedError));
    $cases[] = ['label' => $label, 'schema' => $schema, 'passed' => $passed,
        'expected_error' => $expectedError, 'actual_error' => $caught, 'selects' => $readonly->selects,
        'attempted_writes' => $readonly->attemptedWrites, 'catalog_and_counts_unchanged' => $same,
        'table_count' => count($before['tables']), 'business_rows' => array_sum($before['rows']),
        'ledger_tables' => $before['ledger_tables'],
        'snapshot_sha256_before' => hash('sha256', json_encode($before, JSON_THROW_ON_ERROR)),
        'snapshot_sha256_after' => hash('sha256', json_encode($after, JSON_THROW_ON_ERROR))];
    echo ($passed ? 'PASS ' : 'FAIL ') . $label . "\n";
    if (!$passed) throw new RuntimeException('Unexpected native guard result: ' . json_encode(end($cases), JSON_THROW_ON_ERROR));
    return $schema;
}

try {
    nativeCase('zero tables remain a fresh candidate', null, null);
    $firstSchema = nativeCase('canonical columns and indexes with initial zero CHECKs; read-only replay', $initial, null);
    $inherited = preg_replace('/\b(CHAR\([0-9]+\)|VARCHAR\([0-9]+\))(?= (?:NOT NULL|NULL))/', '$1 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $initial, -1, $textColumns);
    if ($textColumns !== 30 || substr_count((string) $inherited, 'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci') !== 5) throw new LogicException('Inherited-default fixture changed');
    $inherited = str_replace('DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci', $inherited);
    nativeCase('inherited table defaults preserve explicit canonical column collations', $inherited, null);
    nativeCase('same-name short VARCHAR blocks before any registration', replaceFixture($initial, 'TITLE VARCHAR(180)', 'TITLE VARCHAR(179)'), 'column definition drift');
    nativeCase('nullable drift blocks', replaceFixture($initial, 'TITLE VARCHAR(180) NOT NULL', 'TITLE VARCHAR(180) NULL'), 'column definition drift');
    nativeCase('literal default drift blocks', replaceFixture($initial, "SEVERITY VARCHAR(20) NOT NULL DEFAULT 'HIGH'", "SEVERITY VARCHAR(20) NOT NULL DEFAULT 'LOW'"), 'column definition drift');
    nativeCase('character set drift blocks', replaceFixture($initial, 'TITLE VARCHAR(180) NOT NULL', 'TITLE VARCHAR(180) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL'), 'column definition drift');
    nativeCase('timestamp precision drift blocks', replaceFixture($initial, 'PUBLISHED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)', 'PUBLISHED_AT DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)'), 'column definition drift');
    nativeCase('prefix index blocks', replaceFixture($initial, 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID)', 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID(20))'), 'index physical definition drift');
    nativeCase('invisible index blocks', replaceFixture($initial, 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID)', 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID) INVISIBLE'), 'index physical definition drift');
    nativeCase('descending index blocks', replaceFixture($initial, 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID)', 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID DESC)'), 'index physical definition drift');
    nativeCase('functional index blocks', replaceFixture($initial, 'KEY idx_sif_panel_notification_correlation (CORRELATION_ID)', 'KEY idx_sif_panel_notification_correlation ((LOWER(CORRELATION_ID)))'), 'index physical definition drift');
    $targetFk = "CONSTRAINT fk_sif_panel_target_notification\n        FOREIGN KEY (UUID_NOTIFICATION) REFERENCES sif_panel_notification(UUID_NOTIFICATION)";
    nativeCase('FK DELETE CASCADE blocks', replaceFixture($initial, $targetFk, $targetFk . ' ON DELETE CASCADE'), 'foreign-key scope/rule drift');
    nativeCase('FK UPDATE CASCADE blocks', replaceFixture($initial, $targetFk, $targetFk . ' ON UPDATE CASCADE'), 'foreign-key scope/rule drift');
    nativeCase('cross-schema FK blocks', replaceFixture($initial, $targetFk, str_replace('REFERENCES sif_panel_notification', 'REFERENCES `' . $firstSchema . '`.sif_panel_notification', $targetFk)), 'foreign-key scope/rule drift');
    nativeCase('extra FK on another dashboard table blocks', replaceFixture($initial, 'KEY idx_sif_dashboard_alert_metric (ENABLED, METRIC_CODE)', 'KEY idx_sif_dashboard_alert_metric (ENABLED, METRIC_CODE), CONSTRAINT unexpected_dashboard_fk FOREIGN KEY (UUID_RULE) REFERENCES sif_panel_notification(UUID_NOTIFICATION)'), 'foreign-key drift');
    nativeCase('unknown dashboard trigger blocks', $initial, 'unexpected triggers', 'CREATE TRIGGER unexpected_dashboard_fixture BEFORE INSERT ON sif_dashboard_alert_rule FOR EACH ROW SET @dashboard_guard_fixture = 1');
    nativeCase('canonical CHECKs without ledger remain blocked', $canonical, 'CHECKs requiring manual clause reconciliation');
    $failed = false;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    $failed = true;
}
echo json_encode(['mysql_version' => $version, 'partial_revokes' => $partialRevokes, 'canonical_sql_sha256' => hash('sha256', $canonical),
    'guard_sha256' => hash_file('sha256', dirname(__DIR__) . '/src/Database/SifUnregisteredDashboardSchemaGuard.php'),
    'fixture_sha256' => hash_file('sha256', __DIR__ . '/Fixtures/unregistered-dashboard-metadata-2026-10-28.json'),
    'cases' => $cases, 'cleanup' => 'Schemas retained; no DROP/TRUNCATE executed',
    'runner_migrate_called' => false, 'seed_or_ledger_writes' => false], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
echo 'RESULT ' . count(array_filter($cases, static fn (array $c): bool => $c['passed'])) . ' PASS / ' . (int) $failed . " FAIL\n";
exit($failed ? 1 : 0);
