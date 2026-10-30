<?php

declare(strict_types=1);

// Synthetic files and PDO doubles only. No MySQL, credentials or network.
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';

use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\StructureMigrationPlan;
use Prisma\Sif\Tests\Support\Assert;

final class StructurePlanStatement extends PDOStatement
{
    public function __construct(private array $rows = [], private mixed $value = 0)
    {
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        return $this->value;
    }
    public function execute(?array $params = null): bool
    {
        Assert::same([], $params ?? []);
        return true;
    }
    public function errorCode(): ?string
    {
        return '00000';
    }
}

final class StructurePlanReadOnlyPdo extends PDO
{
    public array $queries = [];
    public int $writeAttempts = 0;
    public string $schema = 'migration_lab_structure_plan';
    public string $uuid = '00000000-0000-4000-8000-000000000111';
    public bool $seedLedgerPresent = false;
    public function __construct(public array $ledger)
    {
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        Assert::matchesRegularExpression('/^SELECT\b/i', ltrim($query));
        $this->queries[] = $query;
        if (str_contains($query, 'SELECT DATABASE()')) {
            return new StructurePlanStatement([], $this->schema);
        }
        if (str_contains($query, 'SELECT @@server_uuid')) {
            return new StructurePlanStatement([], $this->uuid);
        }
        if (str_contains($query, 'SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration')) {
            return new StructurePlanStatement($this->ledger);
        }
        if (str_contains($query, 'SELECT SEED_FILE, SHA256 FROM sif_seed_migration')) {
            return new StructurePlanStatement([]);
        }
        if (str_contains($query, 'COUNT(*) FROM information_schema.TABLES')) {
            return new StructurePlanStatement([], str_contains($query, "TABLE_NAME = 'sif_schema_migration'")
                ? 1 : (int) $this->seedLedgerPresent);
        }
        if (str_contains($query, 'SELECT TABLE_NAME FROM information_schema.TABLES')) {
            return new StructurePlanStatement($this->seedLedgerPresent
                ? ['sif_schema_migration', 'sif_seed_migration'] : ['sif_schema_migration']);
        }
        if (str_contains($query, 'information_schema.')) {
            return new StructurePlanStatement([]);
        }
        throw new LogicException('Unexpected read-only query');
    }
    public function exec(string $statement): int|false
    {
        ++$this->writeAttempts;
        throw new LogicException('Planning must never exec SQL');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        // Qualified reads now prepare SELECT as well as query it. Preserve
        // the old fixture values and reject every attempted write operation.
        if (preg_match('/^SELECT\b/i', ltrim($query)) === 1) {
            $statement = $this->query($query);
            if (str_contains($query, 'SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration')) {
                $rows = [];
                foreach ($this->ledger as $name => $hash) {
                    $rows[] = ['MIGRATION_FILE' => $name, 'SHA256' => $hash];
                }
                return new StructurePlanStatement($rows);
            }
            return $statement;
        }
        ++$this->writeAttempts;
        throw new LogicException('Planning must not prepare an execution');
    }
}

$directory = sys_get_temp_dir() . '/sif-structure-plan-' . bin2hex(random_bytes(8));
mkdir($directory . '/migrations', 0700, true);
mkdir($directory . '/seeds', 0700);
$base = '2026_09_01_000001_baseline.sql';
$pure = '2026_10_01_000001_add_table.sql';
$mixed = '2026_10_02_000001_mixed.sql';
file_put_contents($directory . '/migrations/' . $base, 'CREATE TABLE baseline (ID INT);');
file_put_contents($directory . '/migrations/' . $pure, 'CREATE TABLE extra_table (ID INT);');
file_put_contents($directory . '/migrations/' . $mixed, 'CREATE TABLE another_table (ID INT); INSERT INTO another_table VALUES(1);');
file_put_contents($directory . '/seeds/2026_01_01_seed.sql', 'INSERT INTO baseline VALUES(1);');

function fixtureRecord(string $directory, string $name, int $step, bool $mixed): array
{
    return [
        'step' => $step, 'migration_file' => $name,
        'canonical_path' => 'sif/database/migrations/' . $name,
        'sha256' => hash_file('sha256', $directory . '/migrations/' . $name),
        'existing_create_names' => [], 'already_present_added_columns' => [],
        'missing_alter_targets' => [], 'data_write_targets' => $mixed ? ['another_table'] : [],
        'foreign_key_collation_issues' => [], 'prohibited_in_current_task' => $mixed,
        'requires_review' => $mixed,
    ];
}
function fixturePlan(array $records, int $applied = 1): array
{
    return [
        'release' => '4bd-2026-10-29', 'source_sif_sha256' => str_repeat('a', 64),
        'source_applied_count' => $applied, 'pending_migration_count' => count($records),
        'canonical_files_sha_verified' => true,
        'preexisting_schema_and_destructive_migration_reviews' => array_column(
            array_values(array_filter($records, static fn (array $r): bool => $r['requires_review'])), 'migration_file'),
        'prohibited_in_current_task' => array_column(
            array_values(array_filter($records, static fn (array $r): bool => $r['prohibited_in_current_task'])), 'migration_file'),
        'canonical_runner' => 'sif/src/Database/MigrationRunner.php', 'required_db' => 'sif_dev',
        'application_allowed' => false, 'files' => $records,
    ];
}

$runner = new MigrationRunner($directory);
$planner = new StructureMigrationPlan($runner);
$plan = fixturePlan([fixtureRecord($directory, $pure, 1, false), fixtureRecord($directory, $mixed, 2, true)]);
$passed = 0;
$failed = 0;
$test = static function (string $name, callable $callback) use (&$passed, &$failed): void {
    try {
        $callback();
        ++$passed;
        echo "PASS {$name}\n";
    } catch (Throwable $exception) {
        ++$failed;
        echo "FAIL {$name}: {$exception->getMessage()}\n";
    }
};

try {
    $test('offline canonical composition never grants execution or seeds', static function () use ($planner, $plan, $mixed): void {
        $result = $planner->fromReviewedPlan($plan);
        Assert::same(false, $result['application_allowed']);
        Assert::same(false, $result['ledger_adoption_allowed']);
        Assert::same(false, $result['live_target_checked']);
        Assert::same(false, $result['sql_writes_performed']);
        Assert::same(false, $result['seeds_executed']);
        Assert::same(1, count($result['canonical_seed_files_excluded']));
        Assert::same('ADDITIVE_CANDIDATE_NOT_AUTHORIZED', $result['files'][0]['classification']);
        Assert::same('CANONICAL_REVIEW_REQUIRED', $result['files'][1]['classification']);
        Assert::same($mixed, $result['files'][1]['migration_file']);
    });
    $test('pending migration source drift requires a new reviewed inventory', static function () use ($planner, $plan, $directory, $pure): void {
        $file = $directory . '/migrations/' . $pure;
        $bytes = file_get_contents($file);
        file_put_contents($file, $bytes . '\n-- changed');
        try {
            Assert::throws(RuntimeException::class, static fn () => $planner->fromReviewedPlan($plan));
        } finally {
            file_put_contents($file, $bytes);
        }
    });
    $test('mixed-file flags cannot be downgraded to a safe candidate', static function () use ($planner, $plan): void {
        $forged = $plan;
        $forged['files'][1]['prohibited_in_current_task'] = false;
        $forged['files'][1]['requires_review'] = false;
        Assert::throws(InvalidArgumentException::class, static fn () => $planner->fromReviewedPlan($forged));
    });
    $test('the reviewed plan cannot request application', static function () use ($planner, $plan): void {
        $forged = $plan;
        $forged['application_allowed'] = true;
        Assert::throws(InvalidArgumentException::class, static fn () => $planner->fromReviewedPlan($forged));
    });
    $test('a stale summary cannot hide a pending review', static function () use ($planner, $plan): void {
        $forged = $plan;
        $forged['preexisting_schema_and_destructive_migration_reviews'] = [];
        Assert::throws(InvalidArgumentException::class, static fn () => $planner->fromReviewedPlan($forged));
    });
    $test('a canonical inventory extension invalidates the old plan', static function () use ($planner, $plan, $directory): void {
        $file = $directory . '/migrations/2026_10_03_000001_extra.sql';
        file_put_contents($file, 'CREATE TABLE new_table (ID INT);');
        try {
            Assert::throws(RuntimeException::class, static fn () => $planner->fromReviewedPlan($plan));
        } finally {
            unlink($file);
        }
    });
    $test('live inspection reuses canonical readiness and runtime checks without writes', static function () use ($planner, $plan, $directory, $base): void {
        $db = new StructurePlanReadOnlyPdo([$base => hash_file('sha256', $directory . '/migrations/' . $base)]);
        $result = $planner->inspect($db, $plan, $db->schema, $db->uuid);
        Assert::same(true, $result['live_target_checked']);
        Assert::same(false, $result['application_allowed']);
        Assert::same([], $result['canonical_readiness']['errors']);
        Assert::same(['BOUNDED_STRUCTURE_REVIEW_REQUIRED'], $result['blockers']);
        Assert::same(false, $result['canonical_runtime_inspection']['all_reported_checks_pass']);
        Assert::same(0, $db->writeAttempts);
        Assert::same(true, count($db->queries) > 5);
    });
    $test('actual ledger changes invalidate the snapshot reviewed plan', static function () use ($planner, $plan, $directory, $base, $pure): void {
        $db = new StructurePlanReadOnlyPdo([
            $base => hash_file('sha256', $directory . '/migrations/' . $base),
            $pure => hash_file('sha256', $directory . '/migrations/' . $pure),
        ]);
        $result = $planner->inspect($db, $plan, $db->schema, $db->uuid);
        Assert::same(true, in_array('LIVE_LEDGER_DIFFERS_FROM_REVIEWED_SOURCE_PLAN', $result['blockers'], true));
        Assert::same(false, $result['application_allowed']);
        Assert::same(0, $db->writeAttempts);
    });
    $test('unknown ledger entries stay blocked by the existing inspector', static function () use ($planner, $plan, $directory, $base): void {
        $db = new StructurePlanReadOnlyPdo([
            $base => hash_file('sha256', $directory . '/migrations/' . $base), 'unknown.sql' => str_repeat('0', 64),
        ]);
        $result = $planner->inspect($db, $plan, $db->schema, $db->uuid);
        Assert::same(true, in_array('CANONICAL_READINESS_GUARD_BLOCKED', $result['blockers'], true));
        Assert::same(0, $db->writeAttempts);
    });
    $test('applied migration SHA drift stays blocked by the existing inspector', static function () use ($planner, $plan, $base): void {
        $db = new StructurePlanReadOnlyPdo([$base => str_repeat('0', 64)]);
        $result = $planner->inspect($db, $plan, $db->schema, $db->uuid);
        Assert::same(true, in_array('CANONICAL_READINESS_GUARD_BLOCKED', $result['blockers'], true));
        Assert::stringContainsString('Migration SHA256 mismatch', implode(' ', $result['canonical_readiness']['errors']));
        Assert::same(false, $result['application_allowed']);
        Assert::same(0, $db->writeAttempts);
    });
    $test('a wrong server UUID is rejected before ledger inspection', static function () use ($planner, $plan): void {
        $db = new StructurePlanReadOnlyPdo([]);
        Assert::throws(RuntimeException::class, static fn () => $planner->inspect(
            $db, $plan, $db->schema, '00000000-0000-4000-8000-000000000222'
        ));
        Assert::same(2, count($db->queries));
        Assert::same(0, $db->writeAttempts);
    });
    $test('an unregistered seed table is rejected by the existing first-pending guard', static function () use ($directory, $base): void {
        $root = $directory . '/guard-case';
        mkdir($root . '/migrations', 0700, true);
        mkdir($root . '/seeds', 0700);
        $name = '2026_10_08_000008_add_seed_migration_ledger.sql';
        file_put_contents($root . '/migrations/' . $base, 'CREATE TABLE baseline (ID INT);');
        file_put_contents($root . '/migrations/' . $name, 'CREATE TABLE IF NOT EXISTS sif_seed_migration (SEED_FILE VARCHAR(255));');
        try {
            $record = fixtureRecord($root, $name, 1, false);
            $record['existing_create_names'] = ['sif_seed_migration'];
            $record['requires_review'] = true;
            $reviewed = fixturePlan([$record]);
            $db = new StructurePlanReadOnlyPdo([$base => hash_file('sha256', $root . '/migrations/' . $base)]);
            $db->seedLedgerPresent = true;
            $result = (new StructureMigrationPlan(new MigrationRunner($root)))->inspect(
                $db, $reviewed, $db->schema, $db->uuid
            );
            Assert::same(true, in_array('CANONICAL_READINESS_GUARD_BLOCKED', $result['blockers'], true));
            Assert::stringContainsString('Seed ledger table exists without migration ledger entry',
                implode(' ', $result['canonical_readiness']['errors']));
            Assert::same(false, $result['ledger_adoption_allowed']);
            Assert::same(0, $db->writeAttempts);
        } finally {
            unlink($root . '/migrations/' . $base);
            unlink($root . '/migrations/' . $name);
            rmdir($root . '/migrations');
            rmdir($root . '/seeds');
            rmdir($root);
        }
    });
    $test('the historical146-file plan cannot authorize the current148-file inventory', static function (): void {
        $root = dirname(__DIR__, 2);
        $file = $root . '/documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/sif-pending-reviewed-2026-10-29.json';
        $reviewed = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        try {
            (new StructureMigrationPlan(new MigrationRunner(dirname(__DIR__) . '/database')))->fromReviewedPlan($reviewed);
            throw new LogicException('A historical plan cannot adopt a new canonical file');
        } catch (RuntimeException $error) {
            Assert::same('REVIEWED_SIF_PLAN_CANONICAL_INVENTORY_DRIFT', $error->getMessage());
        }
    });
    $test('the regenerated current148-file plan preserves58baseline and90pending sources', static function (): void {
        $root = dirname(__DIR__, 2);
        $file = $root . '/scripts/migration/structure-2026-10-29/sif_dev/pending_current90.json';
        $reviewed = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $result = (new StructureMigrationPlan(new MigrationRunner(dirname(__DIR__) . '/database')))->fromReviewedPlan($reviewed);
        Assert::same(58, $result['source_applied_count']);
        Assert::same(90, $result['pending_count']);
        Assert::same(148, count($result['canonical_files_sha256']));
        Assert::same(false, $result['application_allowed']);
    });
} finally {
    foreach (glob($directory . '/migrations/*.sql') ?: [] as $file) {
        unlink($file);
    }
    foreach (glob($directory . '/seeds/*.sql') ?: [] as $file) {
        unlink($file);
    }
    rmdir($directory . '/migrations');
    rmdir($directory . '/seeds');
    rmdir($directory);
}
echo "RESULT {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
