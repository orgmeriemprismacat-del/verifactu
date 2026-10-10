<?php

declare(strict_types=1);

// Destructive regression suite: requires an EMPTY, dedicated local sif_test* DB.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$databaseDir = dirname(__DIR__) . '/database';
$repair = '2026_10_04_000034_prepare_course_change_event_legacy.sql';
$orchestration = '2026_10_04_000035_add_course_change_orchestration.sql';
$archive = 'course_change_event_legacy_20260915';
$runner = new MigrationRunner($databaseDir);
$temporaryDirs = [];
$db = null;
$ownsEmptyDatabase = false;
$lockName = null;
$passed = 0;
$failed = 0;

$tables = static fn (PDO $db): array => $db->query(
    'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()'
)->fetchAll(PDO::FETCH_COLUMN);
$clear = static function (PDO $db) use ($tables): void {
    $db->exec('SET FOREIGN_KEY_CHECKS=0');
    try {
        foreach ($tables($db) as $table) {
            $db->exec('DROP TABLE `' . str_replace('`', '``', $table) . '`');
        }
    } finally {
        $db->exec('SET FOREIGN_KEY_CHECKS=1');
    }
};
$ledger = static fn (PDO $db): array => $db->query(
    'SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE'
)->fetchAll(PDO::FETCH_KEY_PAIR);
$subset = static function (callable $include) use ($runner, &$temporaryDirs): MigrationRunner {
    $dir = sys_get_temp_dir() . '/sif-course-change-migrations-' . bin2hex(random_bytes(8));
    if (!mkdir($dir . '/migrations', 0700, true)) {
        throw new RuntimeException('Cannot create isolated migration fixtures');
    }
    $temporaryDirs[] = $dir;
    foreach ($runner->files() as $file) {
        if ($include(basename($file)) && !copy($file, $dir . '/migrations/' . basename($file))) {
            throw new RuntimeException('Cannot copy migration fixture');
        }
    }
    return new MigrationRunner($dir);
};
$beforeRepair = static function (PDO $db) use ($subset, $repair): void {
    $subset(static fn (string $name): bool => strcmp($name, $repair) < 0)->migrate($db);
};
$legacyRows = static function (PDO $db): array {
    $db->exec("INSERT INTO operational_event
        (UUID_OPERATIONAL_EVENT, OPERATION_TYPE, SOURCE_TYPE, REASON_CODE,
         ACTOR_TYPE, SOURCE_CHANNEL, CORRELATION_ID, OCCURRED_AT)
        VALUES ('11111111-1111-4111-8111-111111111111', 'COURSE_CHANGE', 'TEST',
                'MIGRATION_FIXTURE', 'TEST', 'CLI', 'migration-regression', NOW(6))");
    $db->exec("INSERT INTO course_change_event
        (UUID_CHANGE, UUID_OPERATIONAL_EVENT, SOURCE_ENROLLMENT_ID, TARGET_ENROLLMENT_ID,
         SOURCE_COURSE_ID, TARGET_COURSE_ID, ORIGINAL_AMOUNT, TARGET_AMOUNT,
         MANAGEMENT_FEE, DIFFERENCE_AMOUNT, DISCOUNT_SNAPSHOT_JSON,
         ECONOMIC_DECISION, FISCAL_DECISION)
        VALUES ('22222222-2222-4222-8222-222222222222',
                '11111111-1111-4111-8111-111111111111', 101, 102, 201, 202,
                150.00, 120.00, 5.00, -25.00, '{\"synthetic\":true}', 'KEEP', 'NONE')");
    return $db->query('SELECT * FROM course_change_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
};
$assertReady = static function (PDO $db) use ($runner): void {
    $checks = $runner->inspect($db);
    $missing = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
    Assert::same([], $missing);
    Assert::same(count($runner->files()), (int) $db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn());
};
$cases = [];
$cases['empty database reaches the complete current schema'] = static function (PDO $db) use ($runner, $assertReady, $archive): void {
    $runner->migrate($db);
    $assertReady($db);
    Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM {$archive}")->fetchColumn());
};
$cases['repeat preserves data and the migration ledger'] = static function (PDO $db) use ($runner, $ledger, $assertReady): void {
    $runner->migrate($db);
    $before = $ledger($db);
    $db->exec('UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER=42 WHERE ID=1');
    $runner->migrate($db);
    Assert::same($before, $ledger($db));
    Assert::same(42, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID=1')->fetchColumn());
    $assertReady($db);
};
$cases['upgrade preserves historical bytes and inbound foreign keys'] = static function (PDO $db) use ($beforeRepair, $legacyRows, $ledger, $runner, $assertReady, $archive): void {
    $beforeRepair($db);
    $rows = $legacyRows($db);
    $before = $ledger($db);
    $db->exec('CREATE TABLE test_legacy_reference (ID INT PRIMARY KEY, UUID_CHANGE CHAR(36) NOT NULL,
        FOREIGN KEY (UUID_CHANGE) REFERENCES course_change_event(UUID_CHANGE)) ENGINE=InnoDB
        DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $db->exec("INSERT INTO test_legacy_reference VALUES (1, '22222222-2222-4222-8222-222222222222')");
    $runner->migrate($db);
    Assert::same($rows, $db->query("SELECT * FROM {$archive} ORDER BY ID")->fetchAll(PDO::FETCH_ASSOC));
    Assert::same($before, array_intersect_key($ledger($db), $before));
    Assert::same($archive, $db->query("SELECT REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='test_legacy_reference' AND COLUMN_NAME='UUID_CHANGE'")->fetchColumn());
    $invalid = Assert::throws(PDOException::class, static fn () => $db->exec(
        "INSERT INTO test_legacy_reference VALUES (2, '99999999-9999-4999-8999-999999999999')"
    ));
    Assert::same(1452, $invalid->errorInfo[1]);
    $assertReady($db);
};
$cases['recovers the baseline failure after partial orchestration DDL'] = static function (PDO $db) use ($subset, $repair, $orchestration, $ledger, $runner, $assertReady): void {
    $broken = $subset(static fn (string $name): bool => $name !== $repair);
    $error = Assert::throws(PDOException::class, static fn () => $broken->migrate($db));
    Assert::same(3734, $error->errorInfo[1]);
    Assert::stringContainsString('fk_course_change_economic_event', $error->getMessage());
    $before = $ledger($db);
    Assert::same(false, isset($before[$orchestration]));
    Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='course_change_enrollment_lock'")->fetchColumn());
    $runner->migrate($db);
    Assert::same($before, array_intersect_key($ledger($db), $before));
    $assertReady($db);
};
$cases['recovers a committed rename before the ledger was written'] = static function (PDO $db) use ($beforeRepair, $legacyRows, $runner, $assertReady, $databaseDir, $repair, $archive): void {
    $beforeRepair($db);
    $rows = $legacyRows($db);
    $db->exec((string) file_get_contents($databaseDir . '/migrations/' . $repair));
    $runner->migrate($db);
    Assert::same($rows, $db->query("SELECT * FROM {$archive} ORDER BY ID")->fetchAll(PDO::FETCH_ASSOC));
    $assertReady($db);
};
$cases['already canonical schema is not renamed when repair is unrecorded'] = static function (PDO $db) use ($runner, $repair, $archive, $assertReady): void {
    $runner->migrate($db);
    $before = $db->query('SHOW CREATE TABLE course_change_event')->fetch(PDO::FETCH_NUM)[1];
    $db->exec("DROP TABLE {$archive}");
    $stmt = $db->prepare('DELETE FROM sif_schema_migration WHERE MIGRATION_FILE=?');
    $stmt->execute([$repair]);
    $runner->migrate($db);
    Assert::same($before, $db->query('SHOW CREATE TABLE course_change_event')->fetch(PDO::FETCH_NUM)[1]);
    Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$archive}'")->fetchColumn());
    $assertReady($db);
};
$cases['archive collision preserves both tables and blocks readiness'] = static function (PDO $db) use ($beforeRepair, $legacyRows, $runner, $archive): void {
    $beforeRepair($db);
    $rows = $legacyRows($db);
    $db->exec("CREATE TABLE {$archive} (ID INT PRIMARY KEY, SENTINEL VARCHAR(50) NOT NULL)");
    $db->exec("INSERT INTO {$archive} VALUES (1, 'preserve-existing-archive')");
    $error = Assert::throws(PDOException::class, static fn () => $runner->migrate($db));
    Assert::same(3734, $error->errorInfo[1]);
    Assert::same($rows, $db->query('SELECT * FROM course_change_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC));
    Assert::same('preserve-existing-archive', $db->query("SELECT SENTINEL FROM {$archive}")->fetchColumn());
    Assert::same(false, $runner->inspect($db)['course_change_event_columns']);
};
$cases['modified historical ledger rejects upgrade before any rename'] = static function (PDO $db) use ($beforeRepair, $legacyRows, $runner, $archive): void {
    $beforeRepair($db);
    $rows = $legacyRows($db);
    $db->exec("UPDATE sif_schema_migration SET SHA256=REPEAT('0',64) ORDER BY MIGRATION_FILE LIMIT 1");
    $error = Assert::throws(RuntimeException::class, static fn () => $runner->migrate($db));
    Assert::stringContainsString('missing or has changed', $error->getMessage());
    Assert::same($rows, $db->query('SELECT * FROM course_change_event ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC));
    Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$archive}'")->fetchColumn());
};

try {
    $db = TestDatabase::connect();
    $lockName = 'sif_tests:' . $db->query('SELECT DATABASE()')->fetchColumn();
    $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Another suite is using this database.');
    }
    if ($tables($db) !== []) {
        throw new RuntimeException('Migration regressions require an EMPTY dedicated test database; nothing was removed.');
    }
    $ownsEmptyDatabase = true;
    foreach ($cases as $name => $case) {
        $clear($db);
        try {
            $case($db);
            ++$passed;
            echo "[PASS] {$name}\n";
        } catch (Throwable $error) {
            ++$failed;
            echo "[FAIL] {$name}: {$error->getMessage()}\n";
        }
    }
} catch (Throwable $error) {
    ++$failed;
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $error->getMessage() . "\n");
} finally {
    if ($ownsEmptyDatabase && $db instanceof PDO) {
        $clear($db);
    }
    if ($db instanceof PDO && $lockName !== null) {
        $unlock = $db->prepare('SELECT RELEASE_LOCK(?)');
        $unlock->execute([$lockName]);
    }
    foreach ($temporaryDirs as $dir) {
        foreach (glob($dir . '/migrations/*.sql') ?: [] as $file) {
            unlink($file);
        }
        rmdir($dir . '/migrations');
        rmdir($dir);
    }
}
echo "Course-change migration regressions: {$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed !== count($cases) ? 1 : 0);
