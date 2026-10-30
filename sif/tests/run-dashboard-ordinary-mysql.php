<?php

declare(strict_types=1);

// Opt-in component test: REAL MySQL metadata/data, READ-ONLY canonical-ledger
// TEST DOUBLE. This does not qualify MigrationRunner's real ledger integration.
// Every fixture is a NEW migration_lab_* schema, retained for inspection.
// No DROP/TRUNCATE, real ledger writes, grants, seed or fiscal operation.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\SifBaselineCheckContractManifest;
use Prisma\Sif\Database\SifUnregisteredDashboardSchemaGuard;

$socket = getenv('PRISMA_DASHBOARD_GUARD_MYSQL_SOCKET');
if (!is_string($socket) || $socket === '') {
    fwrite(STDERR, "SKIP: set PRISMA_DASHBOARD_GUARD_MYSQL_SOCKET to an isolated MySQL socket\n");
    exit(77);
}
$expectedUuid = getenv('PRISMA_DASHBOARD_GUARD_SERVER_UUID');
if (!is_string($expectedUuid)
    || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $expectedUuid) !== 1) {
    throw new RuntimeException('Explicit isolated server UUID required');
}
$user = getenv('PRISMA_DASHBOARD_GUARD_MYSQL_USER') ?: 'root';
$password = getenv('PRISMA_DASHBOARD_GUARD_MYSQL_PASSWORD') ?: '';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
$dsn = 'mysql:unix_socket=' . $socket . ';charset=utf8mb4';
$admin = new PDO($dsn, $user, $password, $options);
if ($admin->query('SELECT VERSION()')->fetchColumn() !== '8.0.40'
    || $admin->query('SELECT @@server_uuid')->fetchColumn() !== $expectedUuid
    || (string) $admin->query('SELECT @@skip_networking')->fetchColumn() !== '1') {
    throw new RuntimeException('Reviewed socket-only MySQL8.0.40 lab identity mismatch');
}


// This private append-only intent receipt is NOT the migration ledger.
function ordinaryDashboardIntentLog(): mixed
{
    umask(0077);
    $path = getenv('PRISMA_DASHBOARD_SCHEMA_INTENTS');
    if (!is_string($path) || !str_starts_with($path, '/')
        || realpath(dirname($path)) !== dirname($path) || is_link($path) || file_exists($path)) {
        throw new RuntimeException('New absolute private schema-intent path required before DDL');
    }
    for ($directory = dirname($path); ; $directory = dirname($directory)) {
        if (file_exists($directory . '/.git')) throw new RuntimeException('Schema intents must remain outside Git');
        if ($directory === dirname($directory)) break;
    }
    $stream = fopen($path, 'x+b');
    if (!is_resource($stream) || !chmod($path, 0600)
        || (fstat($stream)['mode'] & 0777) !== 0600) {
        throw new RuntimeException('Private schema-intent receipt unavailable before DDL');
    }
    return $stream;
}
function ordinaryDashboardWriteIntent(string $schema): void
{
    global $schemaIntents, $expectedUuid;
    $line = json_encode(['schema' => $schema, 'server_uuid' => $expectedUuid,
        'component' => 'dashboard-ordinary-component'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    if (!flock($schemaIntents, LOCK_EX)) throw new RuntimeException('Cannot lock schema-intent receipt');
    try {
        if (fseek($schemaIntents, 0, SEEK_END) !== 0) throw new RuntimeException('Cannot append schema intent');
        $written = 0;
        while ($written < strlen($line)) {
            $bytes = fwrite($schemaIntents, substr($line, $written));
            if (!is_int($bytes) || $bytes < 1) throw new RuntimeException('Cannot persist schema intent');
            $written += $bytes;
        }
        if (!fflush($schemaIntents) || !function_exists('fsync') || !fsync($schemaIntents)) {
            throw new RuntimeException('Cannot sync schema intent before DDL');
        }
    } finally {
        flock($schemaIntents, LOCK_UN);
    }
}
$schemaIntents = ordinaryDashboardIntentLog();

/** The only emulated inventory; no SQL write method or real ledger table. */
final class OrdinaryDashboardLedgerDouble
{
    public array $rows = [];
    public int $reads = 0;
}
final class OrdinaryDashboardLedgerStatement extends PDOStatement
{
    public function __construct(private OrdinaryDashboardLedgerDouble $ledger) {}
    public function execute(?array $params = null): bool
    {
        if ($params !== []) throw new LogicException('Unexpected ledger parameters');
        ++$this->ledger->reads;
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode !== PDO::FETCH_ASSOC) throw new LogicException('Ledger must be an associative row list');
        return $this->ledger->rows;
    }
    public function errorCode(): ?string { return '00000'; }
}
/** Optional SELECT-only projection to model disappearance without CHECK DROP. */
final class OrdinaryDashboardProjectionStatement extends PDOStatement
{
    public function __construct(private PDOStatement $inner, private Closure $projection) {}
    public function execute(?array $params = null): bool { return $this->inner->execute($params); }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    { return ($this->projection)($this->inner->fetchAll($mode, ...$args)); }
    public function errorCode(): ?string { return $this->inner->errorCode(); }
}
final class OrdinaryDashboardReadOnlyPdo extends PDO
{
    public int $selects = 0;
    public int $attemptedWrites = 0;
    public ?Closure $checkProjection = null;
    public function __construct(string $dsn, string $user, string $password, array $options,
        public OrdinaryDashboardLedgerDouble $ledger)
    { parent::__construct($dsn, $user, $password, $options); }
    private function requireSelect(string $sql): void
    {
        if (preg_match('/^SELECT\b/i', ltrim($sql)) !== 1) {
            ++$this->attemptedWrites;
            throw new LogicException('Ordinary dashboard guard attempted a non-SELECT statement');
        }
        ++$this->selects;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->requireSelect($query);
        if ($query === 'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE') {
            return new OrdinaryDashboardLedgerStatement($this->ledger);
        }
        $statement = parent::prepare($query, $options);
        if ($this->checkProjection !== null
            && str_starts_with($query, 'SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.CONSTRAINT_TYPE,t.ENFORCED,c.CHECK_CLAUSE')) {
            if (!$statement instanceof PDOStatement) throw new RuntimeException('Native CHECK SELECT prepare failed');
            return new OrdinaryDashboardProjectionStatement($statement, $this->checkProjection);
        }
        return $statement;
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        $this->requireSelect($query);
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
    }
    public function exec(string $statement): int|false
    {
        ++$this->attemptedWrites;
        throw new LogicException('Ordinary dashboard guard must never execute DDL/DML');
    }
}

function ordinaryAssert(bool $ok, string $message): void
{ if (!$ok) throw new RuntimeException($message); }
function ordinaryReject(Closure $action, string $fragment): string
{
    try { $action(); } catch (RuntimeException $error) {
        ordinaryAssert(str_contains($error->getMessage(), $fragment), 'Wrong review reason: ' . $error->getMessage());
        return $error->getMessage();
    }
    throw new RuntimeException('Expected REVIEW: ' . $fragment);
}

$manifest = SifBaselineCheckContractManifest::load();
$known = $manifest['source_files_sha256'];
$source25 = dirname(__DIR__) . '/database/migrations/' . SifUnregisteredDashboardSchemaGuard::MIGRATION;
$source88 = dirname(__DIR__) . '/database/migrations/' . SifUnregisteredDashboardSchemaGuard::RECONCILIATION_MIGRATION;
$canonical = (string) file_get_contents($source25);
ordinaryAssert(hash_equals('fce9f310d1233f3931589b50bb0addf7fc6456bcc71b619d9c7786c20569c33a', hash('sha256', $canonical)), 'Source25 SHA changed');
$checkNames = [
    'chk_sif_panel_notification_severity', 'chk_sif_panel_notification_status',
    'chk_sif_panel_target_channel', 'chk_sif_panel_target_type', 'chk_sif_panel_target_all',
    'chk_sif_panel_user_state_channel', 'chk_sif_dashboard_alert_operator', 'chk_sif_dashboard_alert_severity',
];
// Closed fixture transformation BEFORE CREATE; no live constraint removal.
$removed = [];
$lines = explode("\n", $canonical);
foreach ($lines as $i => $line) {
    if (preg_match('/^    CONSTRAINT (chk_sif_[a-z_]+) CHECK \(.+\),?$/D', $line, $match) === 1) {
        $removed[] = $match[1];
        unset($lines[$i]);
    }
}
ordinaryAssert($removed === $checkNames, 'Initial zero-CHECK fixture transformation changed');
$initial = str_replace(",\n) ENGINE=", "\n) ENGINE=", implode("\n", $lines));
$tables = ['sif_panel_notification', 'sif_panel_notification_target', 'sif_panel_notification_user_state',
    'sif_dashboard_user_preference', 'sif_dashboard_alert_rule'];
$runPrefix = 'migration_lab_dash23_' . bin2hex(random_bytes(5));
$cases = [];
$fixtures = [];

function ordinaryLedgerThrough(string $file, bool $include = false): OrdinaryDashboardLedgerDouble
{
    global $known;
    $ledger = new OrdinaryDashboardLedgerDouble();
    foreach ($known as $name => $hash) {
        if (strcmp($name, basename($file)) < 0 || ($include && $name === basename($file))) {
            $ledger->rows[] = ['MIGRATION_FILE' => $name, 'SHA256' => $hash];
        }
    }
    return $ledger;
}
function ordinaryRegisterDouble(OrdinaryDashboardLedgerDouble $ledger, string $file): void
{
    global $known;
    $name = basename($file);
    $ledger->rows[] = ['MIGRATION_FILE' => $name, 'SHA256' => $known[$name]];
    usort($ledger->rows, static fn(array $a, array $b): int => strcmp($a['MIGRATION_FILE'], $b['MIGRATION_FILE']));
}
function ordinaryPopulate(PDO $db): void
{
    $notice = '00000000-0000-0000-0000-000000000001';
    $db->exec("INSERT INTO sif_panel_notification (UUID_NOTIFICATION,EVENT_KEY,SOURCE_COMPONENT,CATEGORY,TITLE,SUMMARY) VALUES ('$notice','LAB-EVENT','LAB','LAB','fixture','fixture')");
    $db->exec("INSERT INTO sif_panel_notification_target (ID,UUID_NOTIFICATION,CHANNEL,TARGET_TYPE,TARGET_KEY) VALUES (41,'$notice','SIF_PANEL','ALL','*')");
    $db->exec("INSERT INTO sif_panel_notification_user_state (ID,UUID_NOTIFICATION,CHANNEL,ACTOR_SOURCE,ACTOR_ID) VALUES (53,'$notice','SIF_PANEL','LAB','1')");
    $db->exec("INSERT INTO sif_dashboard_user_preference (ID,ACTOR_SOURCE,ACTOR_ID,SETTINGS_JSON) VALUES (67,'LAB','1','{}')");
    $db->exec("INSERT INTO sif_dashboard_alert_rule (UUID_RULE,RULE_CODE,METRIC_CODE,COMPARISON_OPERATOR,THRESHOLD_VALUE,CREATED_BY) VALUES ('00000000-0000-0000-0000-000000000002','LAB-RULE','LAB-METRIC','>=',1,'LAB')");
}
function ordinaryFixture(?string $profile, string $source, bool $registered = false): array
{
    global $admin, $dsn, $user, $password, $options, $runPrefix, $fixtures, $canonical, $initial, $tables;
    $schema = $runPrefix . '_' . str_pad((string) count($fixtures), 2, '0', STR_PAD_LEFT);
    ordinaryAssert(preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D', $schema) === 1, 'Unsafe lab name');
    ordinaryDashboardWriteIntent($schema);
    $admin->exec('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
    $db = new PDO($dsn . ';dbname=' . $schema, $user, $password, $options);
    if ($profile !== null) {
        ordinaryAssert(in_array($profile, ['CANONICAL', 'LEGACY'], true), 'Unknown fixture profile');
        $db->exec($profile === 'CANONICAL' ? $canonical : $initial);
        if ($profile === 'LEGACY') foreach ($tables as $table) if ($table !== 'sif_dashboard_user_preference') {
            // DEFAULT only: existing text columns retain unicode_ci exactly.
            $db->exec('ALTER TABLE `' . $table . '` DEFAULT COLLATE utf8mb4_0900_ai_ci');
        }
        ordinaryPopulate($db);
    }
    $ledger = ordinaryLedgerThrough($source, $registered);
    $read = new OrdinaryDashboardReadOnlyPdo($dsn . ';dbname=' . $schema, $user, $password, $options, $ledger);
    $fixtures[] = ['schema' => $schema, 'read' => $read, 'ledger' => $ledger];
    return [$db, $read, $ledger, new SifUnregisteredDashboardSchemaGuard()];
}
function ordinarySnapshot(PDO $db): array
{
    $result = ['tables' => [], 'checks' => [], 'rows' => [], 'auto_increment' => []];
    $rows = $db->query('SELECT TABLE_NAME,AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $name = $row['TABLE_NAME'];
        ordinaryAssert(in_array($name, $GLOBALS['tables'], true), 'Unexpected fixture table, ledger or fiscal side effect');
        $result['tables'][$name] = $db->query('SHOW CREATE TABLE `' . $name . '`')->fetch(PDO::FETCH_NUM)[1];
        $result['rows'][$name] = $db->query('SELECT * FROM `' . $name . '` ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
        $result['auto_increment'][$name] = $row['AUTO_INCREMENT'];
    }
    $result['checks'] = $db->query("SELECT TABLE_NAME,CONSTRAINT_NAME,ENFORCED FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_TYPE='CHECK' ORDER BY TABLE_NAME,CONSTRAINT_NAME")->fetchAll(PDO::FETCH_ASSOC);
    return $result;
}
function ordinaryExecute(PDO $db, string $sql): void
{
    ordinaryAssert(preg_match('/^(?:CREATE TABLE IF NOT EXISTS |ALTER TABLE `[a-z_]+` ADD CONSTRAINT `chk_sif_[a-z_]+` CHECK )/D', $sql) === 1, 'Unapproved generated action');
    ordinaryAssert(preg_match('/\b(?:DROP|TRUNCATE|INSERT|DELETE|REPLACE|GRANT|REVOKE)\b/i', $sql) !== 1, 'Forbidden generated effect');
    $db->exec($sql);
}
function ordinaryNegative(string $label, string $fragment, ?Closure $setup = null, string $profile = 'LEGACY',
    bool $registered = false, ?string $file = null): void
{
    global $source88, $cases;
    $file ??= $source88;
    [$db, $read, $ledger, $guard] = ordinaryFixture($profile, $file, $registered);
    if ($setup !== null) $setup($db, $read, $ledger, $guard);
    $before = ordinarySnapshot($db);
    $reason = ordinaryReject(static fn() => $guard->ordinaryExecutionStatements($read, $file), $fragment);
    ordinaryAssert(ordinarySnapshot($db) === $before, 'Negative guard changed native state: ' . $label);
    $cases[] = ['case' => $label, 'status' => 'PASS', 'review_reason' => $reason];
}

// SAME guard object observes every CREATE prefix and the eventual fake record.
[$db, $read, $ledger, $guard] = ordinaryFixture(null, $source25);
for ($i = 0; $i < 5; ++$i) {
    $actions = $guard->ordinaryExecutionStatements($read, $source25);
    ordinaryAssert(count($actions) === 5 - $i, 'Fresh25 CREATE resume count differs');
    ordinaryReject(static fn() => $guard->assertAfterOrdinary($read, $source25), 'complete physical postcondition absent');
    ordinaryExecute($db, $actions[0]);
}
$guard->assertAfterOrdinary($read, $source25);
ordinaryRegisterDouble($ledger, $source25);
$guard->assertRegisteredOrdinary($read, $source25);
ordinaryAssert($guard->ordinaryExecutionStatements($read, $source25) === [], 'Fresh25 replay is not empty');
ordinaryAssert(count(ordinarySnapshot($db)['checks']) === 8, 'Fresh25 lacks canonical eight CHECKs');
$cases[] = ['case' => 'fresh25_five_create_chunks_resume_after_registered_same_guard', 'status' => 'PASS'];

[$db, $read, $ledger, $guard] = ordinaryFixture('LEGACY', $source25);
$before = ordinarySnapshot($db);
ordinaryAssert($guard->ordinaryExecutionStatements($read, $source25) === [], 'Legacy25 must defer all eight CHECKs');
$guard->assertAfterOrdinary($read, $source25);
ordinaryRegisterDouble($ledger, $source25);
$guard->assertRegisteredOrdinary($read, $source25);
ordinaryAssert(ordinarySnapshot($db) === $before, 'Legacy25 no-op changed native state');
$cases[] = ['case' => 'legacy25_zero_ddl_and_zero_checks_preserved', 'status' => 'PASS'];

[$db, $read, $ledger, $guard] = ordinaryFixture('LEGACY', $source88);
$before = ordinarySnapshot($db);
for ($i = 0; $i < 8; ++$i) {
    $actions = $guard->ordinaryExecutionStatements($read, $source88);
    ordinaryAssert(count($actions) === 8 - $i, 'Legacy88 ADD resume count differs');
    ordinaryReject(static fn() => $guard->assertAfterOrdinary($read, $source88), 'complete physical postcondition absent');
    ordinaryExecute($db, $actions[0]);
}
$guard->assertAfterOrdinary($read, $source88);
ordinaryRegisterDouble($ledger, $source88);
$guard->assertRegisteredOrdinary($read, $source88);
ordinaryAssert($guard->ordinaryExecutionStatements($read, $source88) === [], 'Registered88 replay must be empty');
$after = ordinarySnapshot($db);
ordinaryAssert(count($after['checks']) === 8 && $after['rows'] === $before['rows']
    && $after['auto_increment'] === $before['auto_increment'], 'Legacy88 changed original rows or auto_increment');
$cases[] = ['case' => 'legacy88_eight_add_interrupt_resume_after_registered_replay_same_guard', 'status' => 'PASS'];

[$db, $read, $ledger, $guard] = ordinaryFixture('CANONICAL', $source88);
$before = ordinarySnapshot($db);
ordinaryAssert($guard->ordinaryExecutionStatements($read, $source88) === [], 'Canonical88 should need no ADD');
$guard->assertAfterOrdinary($read, $source88);
ordinaryRegisterDouble($ledger, $source88);
$guard->assertRegisteredOrdinary($read, $source88);
ordinaryAssert(ordinarySnapshot($db) === $before, 'Canonical88 changed native state');
$cases[] = ['case' => 'canonical88_no_ddl_after_and_registered', 'status' => 'PASS'];

ordinaryNegative('unknown_table_collation', 'default collation profile differs', static function (PDO $db): void {
    $db->exec('ALTER TABLE sif_panel_notification DEFAULT COLLATE utf8mb4_general_ci');
});
ordinaryNegative('mixed_known_table_collation_profiles', 'default collation profile differs', static function (PDO $db): void {
    $db->exec('ALTER TABLE sif_panel_notification DEFAULT COLLATE utf8mb4_unicode_ci');
});
ordinaryNegative('nonempty_create_options', 'table metadata differs', static function (PDO $db): void {
    $db->exec('ALTER TABLE sif_panel_notification ROW_FORMAT=DYNAMIC');
});
ordinaryNegative('nonempty_table_comment', 'table metadata differs', static function (PDO $db): void {
    $db->exec("ALTER TABLE sif_panel_notification COMMENT='LAB-DRIFT'");
});
ordinaryNegative('nonempty_column_comment', 'column definition drift', static function (PDO $db): void {
    $db->exec("ALTER TABLE sif_panel_notification MODIFY TITLE VARCHAR(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'LAB-DRIFT'");
});
ordinaryNegative('same_name_different_check_clause', 'CHECK clause, name, scope or enforcement differs', static function (PDO $db): void {
    $db->exec("ALTER TABLE sif_panel_notification ADD CONSTRAINT chk_sif_panel_notification_severity CHECK (SEVERITY <> 'IMPOSSIBLE')");
});
ordinaryNegative('same_name_check_not_enforced', 'CHECK clause, name, scope or enforcement differs', static function (PDO $db): void {
    $db->exec("ALTER TABLE sif_panel_notification ADD CONSTRAINT chk_sif_panel_notification_severity CHECK (SEVERITY IN ('INFO','LOW','MEDIUM','HIGH','CRITICAL')) NOT ENFORCED");
});
ordinaryNegative('invalid_legacy_notification_row', 'contains invalid rows', static function (PDO $db): void {
    $db->exec("UPDATE sif_panel_notification SET SEVERITY='LAB-INVALID'");
});
ordinaryNegative('invalid_legacy_target_row', 'contains invalid rows', static function (PDO $db): void {
    $db->exec("UPDATE sif_panel_notification_target SET TARGET_KEY='LAB-INVALID'");
});
ordinaryNegative('invalid_legacy_user_state_row', 'contains invalid rows', static function (PDO $db): void {
    $db->exec("UPDATE sif_panel_notification_user_state SET CHANNEL='LAB-INVALID'");
});
ordinaryNegative('invalid_legacy_alert_row', 'contains invalid rows', static function (PDO $db): void {
    $db->exec("UPDATE sif_dashboard_alert_rule SET COMPARISON_OPERATOR='?'");
});
ordinaryNegative('registered88_missing_checks', 'registered CHECK contract regressed', null, 'LEGACY', true);
ordinaryNegative('predecessor87_missing', 'canonical predecessor absent or changed', static function (PDO $db, OrdinaryDashboardReadOnlyPdo $read, OrdinaryDashboardLedgerDouble $ledger): void {
    array_pop($ledger->rows);
});
ordinaryNegative('predecessor25_missing', 'canonical predecessor absent or changed', static function (PDO $db, OrdinaryDashboardReadOnlyPdo $read, OrdinaryDashboardLedgerDouble $ledger): void {
    $ledger->rows = array_values(array_filter($ledger->rows, static fn(array $row): bool => $row['MIGRATION_FILE'] !== SifUnregisteredDashboardSchemaGuard::MIGRATION));
});
ordinaryNegative('predecessor25_wrong_hash', 'canonical ledger SHA differs', static function (PDO $db, OrdinaryDashboardReadOnlyPdo $read, OrdinaryDashboardLedgerDouble $ledger): void {
    foreach ($ledger->rows as &$row) if ($row['MIGRATION_FILE'] === SifUnregisteredDashboardSchemaGuard::MIGRATION) $row['SHA256'] = str_repeat('0', 64);
    unset($row);
});
ordinaryNegative('duplicate_actual_ledger_row', 'canonical ledger row differs', static function (PDO $db, OrdinaryDashboardReadOnlyPdo $read, OrdinaryDashboardLedgerDouble $ledger): void {
    $ledger->rows[] = $ledger->rows[0];
});
ordinaryNegative('unknown_actual_successor', 'unknown or changed successor source', static function (PDO $db, OrdinaryDashboardReadOnlyPdo $read, OrdinaryDashboardLedgerDouble $ledger): void {
    $ledger->rows[] = ['MIGRATION_FILE' => '2026_10_31_999999_unknown.sql', 'SHA256' => str_repeat('0', 64)];
}, 'CANONICAL', true);

[$db, $read, $ledger, $guard] = ordinaryFixture('CANONICAL', $source88, true);
$guard->assertRegisteredOrdinary($read, $source88);
$ledger->rows = array_values(array_filter($ledger->rows, static fn(array $row): bool => $row['MIGRATION_FILE'] !== basename($source88)));
$before = ordinarySnapshot($db);
$reason = ordinaryReject(static fn() => $guard->assertRegisteredOrdinary($read, $source88), 'actual source record absent');
ordinaryAssert(ordinarySnapshot($db) === $before, 'Deleted-record check changed native state');
$cases[] = ['case' => 'actual88_record_deleted_after_runner_snapshot', 'status' => 'PASS', 'review_reason' => $reason];

[$db, $read, $ledger, $guard] = ordinaryFixture('LEGACY', $source88);
$actions = $guard->ordinaryExecutionStatements($read, $source88);
ordinaryExecute($db, $actions[0]);
ordinaryExecute($db, $actions[1]);
ordinaryAssert(count($guard->ordinaryExecutionStatements($read, $source88)) === 6, 'Two ADDs not observed');
// Projection changes ONLY the visible SELECT row list, never physical CHECKs.
$read->checkProjection = static fn(array $rows): array => array_values(array_filter($rows,
    static fn(array $row): bool => $row['CONSTRAINT_NAME'] !== 'chk_sif_panel_notification_status'));
$before = ordinarySnapshot($db);
$reason = ordinaryReject(static fn() => $guard->ordinaryExecutionStatements($read, $source88), 'physical progress regressed');
ordinaryAssert(ordinarySnapshot($db) === $before, 'Projection regression changed physical metadata');
$cases[] = ['case' => 'same_guard_check_name_count_regression_readonly_projection', 'status' => 'PASS', 'review_reason' => $reason,
    'evidence_limit' => 'CHECK SELECT projection; native constraints remain physically present'];

[$db, $read, $ledger, $guard] = ordinaryFixture('LEGACY', $source88);
$guard->ordinaryExecutionStatements($read, $source88);
foreach ($tables as $table) if ($table !== 'sif_dashboard_user_preference') {
    $db->exec('ALTER TABLE `' . $table . '` DEFAULT COLLATE utf8mb4_unicode_ci');
}
$before = ordinarySnapshot($db);
$reason = ordinaryReject(static fn() => $guard->ordinaryExecutionStatements($read, $source88), 'physical progress regressed');
ordinaryAssert(ordinarySnapshot($db) === $before, 'Profile regression guard changed native metadata');
$cases[] = ['case' => 'same_guard_table_profile_regression', 'status' => 'PASS', 'review_reason' => $reason];

$selects = $ledgerReads = 0;
foreach ($fixtures as $fixture) {
    ordinaryAssert($fixture['read']->attemptedWrites === 0, 'Guard attempted a write');
    $selects += $fixture['read']->selects;
    $ledgerReads += $fixture['ledger']->reads;
}
echo json_encode(['status' => 'PASS', 'mysql_version' => '8.0.40', 'server_uuid' => $expectedUuid,
    'case_count' => count($cases), 'cases' => $cases,
    'schemas_retained' => array_column($fixtures, 'schema'), 'guard_selects' => $selects,
    'fake_ledger_selects' => $ledgerReads, 'guard_attempted_writes' => 0,
    'actual_ledger_tables_or_writes' => 0, 'scope' => 'REAL_MYSQL_PHYSICAL_METADATA_DATA_WITH_READONLY_CANONICAL_LEDGER_TEST_DOUBLE',
    'limits' => ['Does not exercise real canonical ledger insertion or MigrationRunner integration',
        'One CHECK disappearance case uses SELECT-only projection; no physical DROP'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
