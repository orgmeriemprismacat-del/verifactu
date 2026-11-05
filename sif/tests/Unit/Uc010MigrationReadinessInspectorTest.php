<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Database\Uc010MigrationReadinessInspector;

final class Uc010ReadinessStubStatement extends \PDOStatement
{
    private bool $fetched = false;
    public function __construct(private mixed $value, private ?string $afterFetchState = null) {}

    public function execute(?array $params = null): bool { return true; }
    public function errorCode(): ?string { return $this->fetched && $this->afterFetchState !== null ? $this->afterFetchState : '00000'; }

    public function fetchColumn(int $column = 0): mixed
    {
        $this->fetched = true;
        return $this->value;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $this->fetched = true;
        if ($mode === \PDO::FETCH_ASSOC && is_array($this->value) && !array_is_list($this->value)) {
            $rows=[];
            foreach ($this->value as $name=>$sha) $rows[]=['MIGRATION_FILE'=>$name,'SHA256'=>$sha];
            return $rows;
        }
        return $this->value;
    }
}

final class Uc010ReadinessStubPdo extends \PDO
{
    public array $queries = [];

    public function __construct(private array $expected) {}

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        $step = array_shift($this->expected);
        if (!is_array($step) || !str_contains($query, $step[0])) {
            throw new \RuntimeException('Unexpected preflight query: ' . $query);
        }
        $this->queries[] = $query;
        return new Uc010ReadinessStubStatement($step[1], $step[2] ?? null);
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return $this->query($query);
    }

    public function verifyReadOnly(): void
    {
        if ($this->expected !== []) {
            throw new \RuntimeException('Unconsumed expected preflight SELECT queries');
        }
        foreach ($this->queries as $sql) {
            if (preg_match('/^\s*SELECT\s/i', $sql) !== 1) {
                throw new \RuntimeException('Preflight attempted a non-read-only SQL statement');
            }
        }
    }
}

final class Uc010MigrationReadinessInspectorTest
{
    private const SERVER_UUID = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
    private function fixture(array $names, callable $run): void
    {
        $dir = sys_get_temp_dir() . '/uc010-readiness-' . bin2hex(random_bytes(8));
        if (!mkdir($dir, 0700)) {
            throw new \RuntimeException('Cannot create private migration fixture');
        }
        try {
            $files = [];
            foreach ($names as $name) {
                $path = $dir . '/' . $name;
                file_put_contents($path, '-- isolated read-only fixture ' . $name . "\nSELECT 1;\n");
                $files[] = $path;
            }
            $run($files);
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }

    private function same(mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException('Expected ' . var_export($expected, true) . '; received ' . var_export($actual, true));
        }
    }

    public function testSchemaMismatchBlocksBeforeLedgerInspection(): void
    {
        $this->fixture(['2026_10_08_000008_add_seed_migration_ledger.sql'], function (array $files): void {
            $db = new Uc010ReadinessStubPdo([['SELECT DATABASE()', 'another_db']]);
            try {
                (new Uc010MigrationReadinessInspector())->inspect($db, $files, 'sif_test', self::SERVER_UUID);
                throw new \LogicException('Expected schema mismatch');
            } catch (\RuntimeException $e) {
                if (!str_contains($e->getMessage(), 'does not match')) {
                    throw $e;
                }
            }
            $db->verifyReadOnly();
        });
    }

    public function testMissingExpectedSchemaIsRejectedWithoutSql(): void
    {
        $db = new Uc010ReadinessStubPdo([]);
        try {
            (new Uc010MigrationReadinessInspector())->inspect($db, [], 'bad-name;DROP', self::SERVER_UUID);
            throw new \LogicException('Expected explicit schema validation');
        } catch (\InvalidArgumentException $e) {
            $this->same(true, str_contains($e->getMessage(), 'explicit expected'));
        }
        $db->verifyReadOnly();
    }

    public function testServerUuidMismatchBlocksBeforeLedgerInspection(): void
    {
        $this->fixture(['2026_10_08_000008_add_seed_migration_ledger.sql'], function (array $files): void {
            $db = new Uc010ReadinessStubPdo([
                ['SELECT DATABASE()', 'sif_test'],
                ['SELECT @@server_uuid', '11111111-2222-4333-8444-555555555555'],
            ]);
            try {
                (new Uc010MigrationReadinessInspector())->inspect($db, $files, 'sif_test', self::SERVER_UUID);
                throw new \LogicException('Expected server UUID mismatch');
            } catch (\RuntimeException $e) {
                if (!str_contains($e->getMessage(), 'server UUID does not match')) {
                    throw $e;
                }
            }
            $db->verifyReadOnly();
        });
    }

    public function testCleanSeedLedgerMigrationCanBeReviewed(): void
    {
        $this->fixture(['2026_10_08_000008_add_seed_migration_ledger.sql'], function (array $files): void {
            $db = new Uc010ReadinessStubPdo([
                ['SELECT DATABASE()', 'sif_test'],
                ['SELECT @@server_uuid', self::SERVER_UUID],
                ['information_schema.TABLES', 0],
                ['information_schema.TABLES', 0],
            ]);
            $out = (new Uc010MigrationReadinessInspector())->inspect($db, $files, 'sif_test', self::SERVER_UUID);
            $this->same('READY_FOR_MANUAL_REVIEW', $out['status']);
            $this->same(1, $out['pending_count']);
            $this->same(false, $out['production_authorized']);
            $this->same(false, $out['sql_writes_performed']);
            $db->verifyReadOnly();
        });
    }

    public function testInterruptedSeedLedgerIsBlocked(): void
    {
        $this->fixture(['2026_10_08_000008_add_seed_migration_ledger.sql'], function (array $files): void {
            $db = new Uc010ReadinessStubPdo([
                ['SELECT DATABASE()', 'sif_test'],
                ['SELECT @@server_uuid', self::SERVER_UUID],
                ['information_schema.TABLES', 1],
                ['SELECT MIGRATION_FILE', []],
                ['information_schema.TABLES', 1],
            ]);
            $out = (new Uc010MigrationReadinessInspector())->inspect($db, $files, 'sif_test', self::SERVER_UUID);
            $this->same('BLOCKED', $out['status']);
            $this->same(true, str_contains(implode(' ', $out['errors']), 'Seed ledger table exists'));
            $db->verifyReadOnly();
        });
    }

    public function testUnknownLedgerEntryBlocksWithoutRunningGuard(): void
    {
        $this->fixture(['2026_10_08_000008_add_seed_migration_ledger.sql'], function (array $files): void {
            $db = new Uc010ReadinessStubPdo([
                ['SELECT DATABASE()', 'sif_test'],
                ['SELECT @@server_uuid', self::SERVER_UUID],
                ['information_schema.TABLES', 1],
                ['SELECT MIGRATION_FILE', ['unknown.sql' => str_repeat('a', 64)]],
            ]);
            $out = (new Uc010MigrationReadinessInspector())->inspect($db, $files, 'sif_test', self::SERVER_UUID);
            $this->same('BLOCKED', $out['status']);
            $this->same(true, str_contains(implode(' ', $out['errors']), 'Unknown migration'));
            $db->verifyReadOnly();
        });
    }

    public function testLedgerHashMismatchBlocksWithoutRunningGuard(): void
    {
        $this->fixture(['2026_10_08_000008_add_seed_migration_ledger.sql'], function (array $files): void {
            $db = new Uc010ReadinessStubPdo([
                ['SELECT DATABASE()', 'sif_test'],
                ['SELECT @@server_uuid', self::SERVER_UUID],
                ['information_schema.TABLES', 1],
                ['SELECT MIGRATION_FILE', [basename($files[0]) => str_repeat('0', 64)]],
            ]);
            $out = (new Uc010MigrationReadinessInspector())->inspect($db, $files, 'sif_test', self::SERVER_UUID);
            $this->same('BLOCKED', $out['status']);
            $this->same(true, str_contains(implode(' ', $out['errors']), 'SHA256 mismatch'));
            $db->verifyReadOnly();
        });
    }

    public function testAllMigrationsAppliedGivesNoPendingSql(): void
    {
        $this->fixture(['2026_10_08_000008_add_seed_migration_ledger.sql'], function (array $files): void {
            $db = new Uc010ReadinessStubPdo([
                ['SELECT DATABASE()', 'sif_test'],
                ['SELECT @@server_uuid', self::SERVER_UUID],
                ['information_schema.TABLES', 1],
                ['SELECT MIGRATION_FILE', [basename($files[0]) => hash_file('sha256', $files[0])]],
            ]);
            $out = (new Uc010MigrationReadinessInspector())->inspect($db, $files, 'sif_test', self::SERVER_UUID);
            $this->same('LEDGER_COMPLETE_SCHEMA_UNVERIFIED', $out['status']);
            $this->same(0, $out['pending_count']);
            $db->verifyReadOnly();
        });
    }

    public function testOnlyFirstPendingIsPreflighted(): void
    {
        $this->fixture([
            '2026_10_08_000008_add_seed_migration_ledger.sql',
            '2026_10_08_000010_harden_uc010_activation_chain.sql',
        ], function (array $files): void {
            $db = new Uc010ReadinessStubPdo([
                ['SELECT DATABASE()', 'sif_test'],
                ['SELECT @@server_uuid', self::SERVER_UUID],
                ['information_schema.TABLES', 0],
                ['information_schema.TABLES', 0],
            ]);
            $out = (new Uc010MigrationReadinessInspector())->inspect($db, $files, 'sif_test', self::SERVER_UUID);
            $this->same(2, $out['pending_count']);
            $this->same('2026_10_08_000008_add_seed_migration_ledger.sql', $out['next_pending']);
            $db->verifyReadOnly();
        });
    }
    public function testFailedOrMalformedLedgerExistenceCannotBecomeAnEmptyLedger(): void
    {
        foreach ([false, null, true, 0.0, '0junk', '1junk'] as $bad) {
            $this->fixture(['2026_10_08_000008_add_seed_migration_ledger.sql'], function (array $files) use ($bad): void {
                $db=new Uc010ReadinessStubPdo([
                    ['SELECT DATABASE()', 'sif_test'], ['SELECT @@server_uuid', self::SERVER_UUID],
                    ['information_schema.TABLES', $bad],
                ]);
                try {
                    (new Uc010MigrationReadinessInspector())->inspect($db,$files,'sif_test',self::SERVER_UUID);
                    throw new \LogicException('Unqualified count was treated as absent ledger');
                } catch (\RuntimeException $e) {
                    $this->same(true,str_contains($e->getMessage(),'Commercial count unavailable'));
                }
                $db->verifyReadOnly();
            });
        }
    }

    public function testFailedOrMalformedLedgerRowsCannotMaskAppliedMigrations(): void
    {
        $this->fixture(['2026_10_08_000008_add_seed_migration_ledger.sql'], function (array $files): void {
            $row=['MIGRATION_FILE'=>basename($files[0]),'SHA256'=>hash_file('sha256',$files[0])];
            $cases=[
                [[], 'HY000'],
                [[$row,$row], null],
                [[['MIGRATION_FILE'=>$row['MIGRATION_FILE']]], null],
                [[['MIGRATION_FILE'=>$row['MIGRATION_FILE'],'SHA256'=>false]], null],
                [[['MIGRATION_FILE'=>$row['MIGRATION_FILE'],'SHA256'=>'malformed']], null],
                [[['MIGRATION_FILE'=>false,'SHA256'=>$row['SHA256']]], null],
                [[['MIGRATION_FILE'=>'../escape.sql','SHA256'=>$row['SHA256']]], null],
                [[['SHA256'=>$row['SHA256'],'MIGRATION_FILE'=>$row['MIGRATION_FILE']]], null],
            ];
            foreach ($cases as [$rows,$state]) {
                $db=new Uc010ReadinessStubPdo([
                    ['SELECT DATABASE()', 'sif_test'], ['SELECT @@server_uuid', self::SERVER_UUID],
                    ['information_schema.TABLES', 1], ['SELECT MIGRATION_FILE', $rows, $state],
                ]);
                try {
                    (new Uc010MigrationReadinessInspector())->inspect($db,$files,'sif_test',self::SERVER_UUID);
                    throw new \LogicException('Unqualified ledger rows were accepted');
                } catch (\RuntimeException $e) {
                    $this->same(true,str_starts_with($e->getMessage(),'Migration '));
                }
                $db->verifyReadOnly();
            }
        });
    }

}
