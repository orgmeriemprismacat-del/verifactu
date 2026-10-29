<?php

declare(strict_types=1);

// Synthetic fixtures only; no migration ledger, DROP/TRUNCATE or fiscal service.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\Uc010MigrationSafetyGuard;

$socket = getenv('PRISMA_UC010_RECOVERY_MYSQL_SOCKET');
$expected = getenv('PRISMA_UC010_RECOVERY_SERVER_UUID');
if (!is_string($socket) || $socket === '') { fwrite(STDERR, "SKIP: isolated recovery socket required\n"); exit(77); }
if (!is_string($expected) || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $expected) !== 1) {
    throw new RuntimeException('Explicit recovery lab server UUID required');
}
$dsn = 'mysql:unix_socket=' . $socket . ';charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false];
$admin = new PDO($dsn, 'root', '', $options);
if ($admin->query('SELECT VERSION()')->fetchColumn() !== '8.0.40'
    || $admin->query('SELECT @@server_uuid')->fetchColumn() !== $expected) {
    throw new RuntimeException('Wrong isolated recovery lab identity');
}

final class RecoveryReadOnlyNativePdo extends PDO
{
    public int $reads = 0;
    public int $writes = 0;
    private function selectOnly(string $sql): void
    {
        if (preg_match('/^SELECT\b/', ltrim($sql)) !== 1) {
            ++$this->writes;
            throw new LogicException('Recovery planner attempted non-SELECT');
        }
        ++$this->reads;
    }
    public function prepare(string $query, array $options=[]): PDOStatement|false
    { $this->selectOnly($query); return parent::prepare($query, $options); }
    public function query(string $query, ?int $fetchMode=null, mixed ...$args): PDOStatement|false
    { $this->selectOnly($query); return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args); }
    public function exec(string $statement): int|false
    { ++$this->writes; throw new LogicException('Recovery planner must not exec'); }
}

const RECOVERY_USOC = '2026_10_02_000033_allow_usoc_course_change_execution.sql';
const RECOVERY_VERSION = '2026_10_04_000001_harden_uc010_version_governance.sql';
const RECOVERY_STATE = '2026_10_04_000002_harden_uc010_singleton_state.sql';
$database = dirname(__DIR__) . '/database/migrations/';
$guard = new Uc010MigrationSafetyGuard();
$prefix = 'migration_lab_uc010recovery_' . bin2hex(random_bytes(4));
$results = [];
$assertions = 0;

function recoveryCheck(bool $ok, string $label): void
{
    global $assertions;
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$assertions;
}

function recoveryExec(PDO $db, string $sql): void
{
    // UPDATE/DELETE event words inside CREATE TRIGGER are not row DML.
    if (preg_match('/\b(?:DROP|TRUNCATE|GRANT|REVOKE|REPLACE)\b/i', $sql) === 1
        || preg_match('/(?:^|;)\s*(?:UPDATE|DELETE)\b/i', $sql) === 1) {
        throw new LogicException('Forbidden SQL in recovery lab');
    }
    $db->exec($sql);
}

function recoveryBase(string $suffix): array
{
    global $admin, $prefix, $dsn, $options;
    $schema = $prefix . '_' . $suffix;
    recoveryCheck(preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D', $schema) === 1, 'new lab name');
    $admin->exec('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $db = new PDO($dsn . ';dbname=' . $schema, 'root', '', $options);
    recoveryExec($db, 'CREATE TABLE usoc_lifecycle_execution (ID INT PRIMARY KEY,OPERATION VARCHAR(30) NOT NULL)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    recoveryExec($db, "CREATE TABLE sif_version (UUID_VERSION CHAR(36) NOT NULL UNIQUE,
        STATUS VARCHAR(30) NOT NULL DEFAULT 'DRAFT') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    recoveryExec($db, "CREATE TABLE sif_version_activation (ID BIGINT AUTO_INCREMENT PRIMARY KEY,
        STATUS VARCHAR(30) NOT NULL DEFAULT 'ACTIVATED') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    recoveryExec($db, 'CREATE TABLE sif_version_state (ID TINYINT NOT NULL PRIMARY KEY,ACTIVE_UUID_VERSION CHAR(36) NULL,
        LOCK_VERSION BIGINT NOT NULL DEFAULT 0,UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ON UPDATE CURRENT_TIMESTAMP(6)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    recoveryExec($db, 'INSERT INTO sif_version_state (ID,ACTIVE_UUID_VERSION,LOCK_VERSION) VALUES(1,NULL,0)');
    return [$db, new RecoveryReadOnlyNativePdo($dsn . ';dbname=' . $schema, 'root', '', $options), $schema];
}

function recoveryRows(PDO $db): array
{
    $rows=[];
    foreach (['usoc_lifecycle_execution','sif_version','sif_version_activation','sif_version_state'] as $table) {
        $rows[$table] = $db->query('SELECT * FROM ' . $table)->fetchAll(PDO::FETCH_ASSOC);
    }
    return $rows;
}

function recoveryCase(string $label, string $file, ?callable $fixture=null, ?string $review=null): void
{
    global $guard, $database, $results;
    [$db,$readonly,$schema] = recoveryBase(str_pad((string)count($results), 2, '0', STR_PAD_LEFT));
    if ($fixture !== null) $fixture($db);
    $before = recoveryRows($db);
    $schemaBefore = $db->query('SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION')->fetchAll(PDO::FETCH_ASSOC);
    $error = null;
    try {
        $sql = $guard->firstBlockRecoverySql($readonly, $database . $file);
        recoveryCheck($review === null, 'expected review ' . $label);
        recoveryCheck(!preg_match('/\b(?:DROP|TRUNCATE)\b/', $sql), 'no destructive recovery SQL');
        recoveryCheck(!preg_match('/(?:^|;)\s*(?:UPDATE|INSERT|DELETE|REPLACE)\b/', $sql), 'no row DML');
        recoveryExec($db, $sql);
        $guard->assertAfterFirstBlockRecovery($readonly, $database . $file);
        recoveryCheck($guard->firstBlockRecoverySql($readonly, $database . $file) === 'DO 0', 'exact postflight replay');
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
        if ($review === null || !str_contains($error, $review)) throw $exception;
        recoveryCheck($db->query('SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION')->fetchAll(PDO::FETCH_ASSOC) === $schemaBefore,
            'review leaves schema columns untouched');
    }
    recoveryCheck(($review === null) === ($error === null), 'expected case outcome');
    recoveryCheck(recoveryRows($db) === $before, 'all original synthetic rows preserved');
    recoveryCheck($readonly->writes === 0 && $readonly->reads > 0, 'planner and postflight SELECT only');
    recoveryCheck((int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME IN ('sif_schema_migration','sif_seed_migration')")->fetchColumn() === 0, 'adapter never creates ledger');
    $results[] = ['label'=>$label,'passed'=>true,'read_only_queries'=>$readonly->reads,
        'write_attempts'=>$readonly->writes,'review_expected'=>$review !== null,'rows_preserved'=>true];
    echo 'PASS ' . $label . "\n";
}

try {
    recoveryCase('missing final USOC CHECK is added', RECOVERY_USOC);
    recoveryCase('missing version objects are additive', RECOVERY_VERSION);
    recoveryCase('singleton missing objects without pointer UPDATE', RECOVERY_STATE);
    recoveryCase('snapshot generated column and index retained', RECOVERY_VERSION, static function(PDO $db): void {
        recoveryExec($db, "ALTER TABLE sif_version ADD COLUMN ACTIVE_UNIQUE_GUARD TINYINT GENERATED ALWAYS AS
            (CASE WHEN STATUS='ACTIVE' THEN 1 ELSE NULL END) STORED,
            ADD UNIQUE KEY uq_sif_version_single_active (ACTIVE_UNIQUE_GUARD)");
    });
    recoveryCase('partial exact column resumes index and checks', RECOVERY_VERSION, static function(PDO $db): void {
        recoveryExec($db, "ALTER TABLE sif_version ADD COLUMN ACTIVE_UNIQUE_GUARD TINYINT GENERATED ALWAYS AS
            (CASE WHEN STATUS='ACTIVE' THEN 1 ELSE NULL END) STORED");
    });
    recoveryCase('partial exact CHECK resumes remaining objects', RECOVERY_VERSION, static function(PDO $db): void {
        recoveryExec($db, "ALTER TABLE sif_version ADD CONSTRAINT chk_sif_version_status_uc010
            CHECK(STATUS IN ('DRAFT','ACTIVE','SUPERSEDED'))");
    });
    recoveryCase('old USOC CHECK needs forbidden widening and remains review', RECOVERY_USOC, static function(PDO $db): void {
        recoveryExec($db, "ALTER TABLE usoc_lifecycle_execution ADD CONSTRAINT chk_usoc_lifecycle_operation
            CHECK(OPERATION='CANCELLATION')");
    }, 'existing CHECK');
    recoveryCase('unenforced final CHECK remains review', RECOVERY_USOC, static function(PDO $db): void {
        recoveryExec($db, "ALTER TABLE usoc_lifecycle_execution ADD CONSTRAINT chk_usoc_lifecycle_operation
            CHECK(OPERATION IN ('CANCELLATION','COURSE_CHANGE')) NOT ENFORCED");
    }, 'existing CHECK');
    recoveryCase('schema CHECK name collision remains review', RECOVERY_USOC, static function(PDO $db): void {
        recoveryExec($db, 'CREATE TABLE alien_table(ID INT,CONSTRAINT chk_usoc_lifecycle_operation CHECK(ID>0))');
    }, 'existing CHECK');
    recoveryCase('wrong generated literal is not normalized', RECOVERY_VERSION, static function(PDO $db): void {
        recoveryExec($db, "ALTER TABLE sif_version ADD COLUMN ACTIVE_UNIQUE_GUARD TINYINT GENERATED ALWAYS AS
            (CASE WHEN STATUS='active' THEN 1 ELSE NULL END) STORED");
    }, 'generated column definition differs');
    recoveryCase('wrong composite ACTIVE index remains review', RECOVERY_VERSION, static function(PDO $db): void {
        recoveryExec($db, "ALTER TABLE sif_version ADD COLUMN ACTIVE_UNIQUE_GUARD TINYINT GENERATED ALWAYS AS
            (CASE WHEN STATUS='ACTIVE' THEN 1 ELSE NULL END) STORED,
            ADD UNIQUE KEY uq_sif_version_single_active (ACTIVE_UNIQUE_GUARD,UUID_VERSION)");
    }, 'unique index definition differs');
    recoveryCase('divergent existing immutable trigger remains review', RECOVERY_VERSION, static function(PDO $db): void {
        recoveryExec($db, "CREATE TRIGGER trg_sif_version_activation_no_update BEFORE UPDATE ON sif_version_activation
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='different original trigger'");
    }, 'trigger definition differs');
    recoveryCase('nonempty governance is not adopted', RECOVERY_STATE, static function(PDO $db): void {
        recoveryExec($db, "INSERT INTO sif_version(UUID_VERSION,STATUS) VALUES('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee','DRAFT')");
    }, 'empty version and activation history');
    recoveryCase('valid existing USOC execution history remains review', RECOVERY_USOC, static function(PDO $db): void {
        recoveryExec($db, "INSERT INTO usoc_lifecycle_execution VALUES(76,'CANCELLATION')");
    }, 'requires empty USOC execution history');
    recoveryCase('incompatible existing USOC operation remains review', RECOVERY_USOC, static function(PDO $db): void {
        recoveryExec($db, "INSERT INTO usoc_lifecycle_execution VALUES(77,'UNSUPPORTED')");
    }, 'requires empty USOC execution history');
    [$db,$readonly] = recoveryBase('sequence');
    $before = recoveryRows($db);
    foreach ([RECOVERY_USOC,RECOVERY_VERSION,RECOVERY_STATE] as $file) {
        recoveryExec($db, $guard->firstBlockRecoverySql($readonly, $database . $file));
        $guard->assertAfterFirstBlockRecovery($readonly, $database . $file);
    }
    foreach ([RECOVERY_USOC,RECOVERY_VERSION,RECOVERY_STATE] as $file) {
        recoveryCheck($guard->firstBlockRecoverySql($readonly, $database . $file) === 'DO 0', 'whole block replay');
    }
    recoveryCheck(recoveryRows($db) === $before && $readonly->writes === 0, 'whole block preserves state');
    $results[] = ['label'=>'whole additive block and replay','passed'=>true,'write_attempts'=>0,'rows_preserved'=>true];
    echo "PASS whole additive block and replay\n";
    $report = ['format'=>'PRISMA_UC010_FIRST_BLOCK_ADDITIVE_RECOVERY_NATIVE_V1','mysql'=>'8.0.40',
        'cases'=>$results,'passed'=>count($results),'failed'=>0,'assertions'=>$assertions,
        'runtime_source_sha256'=>hash_file('sha256', dirname(__DIR__) . '/src/Database/Uc010MigrationSafetyGuard.php'),
        'test_source_sha256'=>hash_file('sha256', __FILE__),
        'canonical_sources_sha256'=>array_map(static fn(string $name):string=>hash_file('sha256',$database.$name),
            [RECOVERY_USOC,RECOVERY_VERSION,RECOVERY_STATE]),
        'only_new_lab_schemas'=>true,'manual_ledger_changes'=>false,'seed_payloads_executed'=>0,
        'drop_truncate_executed'=>false,'canonical_update_executed'=>false,'fiscal_services_called'=>false,
        'actual_snapshot_restored'=>false,'application_allowed'=>false];
    $output = getenv('PRISMA_UC010_RECOVERY_EVIDENCE');
    if (is_string($output) && $output !== '') {
        $file = fopen($output,'x');
        if ($file === false) throw new RuntimeException('Evidence output must be new');
        chmod($output,0600); fwrite($file,json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n"); fclose($file);
    }
    echo 'RESULT ' . count($results) . ' PASS / 0 FAIL; ' . $assertions . " assertions\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL ' . $error->getMessage() . "\n");
    exit(1);
}
