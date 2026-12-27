<?php

namespace Prisma\Sif\Tests\Database;

use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\Uc010MigrationSafetyGuard;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\ScriptRunner;
use Prisma\Sif\Tests\Support\TestDatabase;

final class MigrationInfrastructureTest
{
    private function runner(): MigrationRunner
    {
        return new MigrationRunner(dirname(__DIR__, 2) . '/database');
    }

    public function testAllMigrationsAreAppliedAndRepeatDoesNotResetData(): void
    {
        $db = TestDatabase::fresh();
        $runner = $this->runner();
        $declaredTables = [];
        foreach ($runner->files() as $file) {
            $sql = (string) file_get_contents($file);
            preg_match_all('/CREATE TABLE IF NOT EXISTS\s+(\w+)/i', $sql, $matches);
            foreach ($matches[1] as $table) {
                $declaredTables[$table] = true;
            }
        }
        Assert::same(count($declaredTables), count($runner->expectedSchema()));
        Assert::same(count($runner->files()), (int) $db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn());
        Assert::same(false, in_array(false, $runner->inspect($db), true));
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_import_item' AND COLUMN_NAME='ROW_NUMBER'")->fetchColumn());
        $db->exec("UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER=42 WHERE ID=1");
        $messages = $runner->migrate($db);
        Assert::same(count($runner->files()), count($messages));
        foreach ($messages as $message) {
            Assert::stringContainsString('Skipped ', $message);
        }
        Assert::same(42, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID=1')->fetchColumn());
        TestDatabase::fresh();
    }

    public function testDocumentaryDenialMigrationRetainsForeignKeyAndOriginalLedgerHash(): void
    {
        $db = TestDatabase::fresh();
        $file = '2026_11_12_000117_documentary_administrative_denial.sql';
        $ledger = $db->prepare('SELECT SHA256 FROM sif_schema_migration WHERE MIGRATION_FILE=?');
        $ledger->execute([$file]);
        Assert::same(hash_file('sha256', dirname(__DIR__, 2) . '/database/migrations/' . $file), $ledger->fetchColumn());
        $foreignKeys = $db->query("SELECT CONSTRAINT_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME='discount_evidence_work' AND COLUMN_NAME='UUID_EVIDENCE'
            AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll(\PDO::FETCH_ASSOC);
        Assert::same(1, count($foreignKeys));
        Assert::same('discount_evidence', $foreignKeys[0]['REFERENCED_TABLE_NAME']);
        Assert::same('UUID_EVIDENCE', $foreignKeys[0]['REFERENCED_COLUMN_NAME']);
        Assert::same(true, in_array($foreignKeys[0]['CONSTRAINT_NAME'],
            ['fk_uc116_work_evidence', 'fk_uc116_work_evidence_nullable'], true));
        Assert::same('YES', $db->query("SELECT IS_NULLABLE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='discount_evidence_work' AND COLUMN_NAME='UUID_EVIDENCE'")->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='discount_evidence_work'
            AND INDEX_NAME='uq_uc116_case_review' AND NON_UNIQUE=0 AND COLUMN_NAME='CASE_REVIEW_KEY'")->fetchColumn());
        $this->runner()->migrate($db);
        $ledger->execute([$file]);
        Assert::same(hash_file('sha256', dirname(__DIR__, 2) . '/database/migrations/' . $file), $ledger->fetchColumn());
    }

    public function testMigrationRunnerRejectsConcurrentMigrationConnections(): void
    {
        $db = TestDatabase::fresh();
        $otherConnection = TestDatabase::connect();
        $schema = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        $lockName = 'sif:schema-migrate:' . substr(hash('sha256', $schema), 0, 32);
        $acquire = $otherConnection->prepare('SELECT GET_LOCK(?, 0)');
        $release = $otherConnection->prepare('SELECT RELEASE_LOCK(?)');
        $acquire->execute([$lockName]);
        Assert::same(1, (int) $acquire->fetchColumn());

        try {
            $error = Assert::throws(
                \RuntimeException::class,
                fn () => $this->runner()->migrate($db)
            );
            Assert::stringContainsString('Another migration is running', $error->getMessage());
        } finally {
            $release->execute([$lockName]);
            Assert::same(1, (int) $release->fetchColumn());
        }

        $this->runner()->migrate($db);
        Assert::same(false, in_array(false, $this->runner()->inspect($db), true));
    }

    public function testUc010ReadOnlyMigrationGuardRejectsAlreadyAppliedStatusUpgrade(): void
    {
        $db = TestDatabase::fresh();
        $guard = new Uc010MigrationSafetyGuard();

        // An already-applied unique index without a ledger entry must not
        // be interpreted as a safe fresh migration on rerun.
        $indexError = Assert::throws(
            \RuntimeException::class,
            static fn () => $guard->assertBefore(
                $db,
                '2026_10_08_000002_harden_uc010_single_activation.sql'
            )
        );
        Assert::stringContainsString('unique index already exists', $indexError->getMessage());

        // The legacy singleton gate is read-only and accepts the reset test state.
        $guard->assertBefore($db, '2026_10_08_000011_normalize_uc010_legacy_active_lock.sql');

        // A partially applied status upgrade must not be retried after the
        // CHECK constraint already exists but its ledger entry is absent.
        $error = Assert::throws(
            \RuntimeException::class,
            static fn () => $guard->assertBefore(
                $db,
                '2026_10_08_000003_normalize_uc010_declaration_status.sql'
            )
        );
        Assert::stringContainsString('constraint already exists', $error->getMessage());
        Assert::same(false, in_array(false, $this->runner()->inspect($db), true));
    }

    public function testUc010InterruptedTriggerMigrationsRejectUnrecordedDdl(): void
    {
        $db = TestDatabase::fresh();
        $guard = new Uc010MigrationSafetyGuard();

        // The schema is already fully migrated. Replaying any migration
        // which originally created one of these triggers without a ledger
        // entry must be rejected before its DROP TRIGGER statement executes.
        foreach ([
            '2026_10_08_000001_harden_uc010_declaration_immutability.sql',
            '2026_10_08_000004_harden_uc010_state_pointer.sql',
            '2026_10_08_000010_harden_uc010_activation_chain.sql',
            '2026_10_08_000012_harden_uc010_activation_trace_immutability.sql',
        ] as $file) {
            $error = Assert::throws(
                \RuntimeException::class,
                static fn () => $guard->assertBefore($db, $file)
            );
            Assert::stringContainsString('trigger exists without migration ledger', $error->getMessage());
        }

        Assert::same(false, in_array(false, $this->runner()->inspect($db), true));
    }

    public function testUc010ReplacementTriggerMigrationsRejectPartiallyUpgradedBodies(): void
    {
        $db = TestDatabase::fresh();
        $guard = new Uc010MigrationSafetyGuard();

        foreach ([
            '2026_10_08_000005_harden_uc010_version_state_machine.sql'
                => 'trigger exists without migration ledger',
            '2026_10_08_000006_harden_uc010_authoritative_inserts.sql'
                => 'trigger exists without migration ledger',
            '2026_10_08_000007_harden_uc010_authoritative_clock.sql'
                => 'trigger already upgraded without migration ledger',
            '2026_10_08_000009_harden_uc010_state_lock_version.sql'
                => 'trigger already upgraded without migration ledger',
        ] as $file => $expected) {
            $error = Assert::throws(
                \RuntimeException::class,
                static fn () => $guard->assertBefore($db, $file)
            );
            Assert::stringContainsString($expected, $error->getMessage());
        }
        Assert::same(false, in_array(false, $this->runner()->inspect($db), true));
    }

    public function testAlteredMigrationHashBlocksRunnerAndReadiness(): void
    {
        $db = TestDatabase::fresh();
        $runner = $this->runner();
        $file = basename($runner->files()[0]);
        $original = hash_file('sha256', $runner->files()[0]);
        $stmt = $db->prepare('UPDATE sif_schema_migration SET SHA256=? WHERE MIGRATION_FILE=?');
        try {
            $stmt->execute([str_repeat('0', 64), $file]);
            Assert::same(false, $runner->inspect($db)['migration:' . $file]);
            Assert::throws(\RuntimeException::class, static fn () => $runner->migrate($db));

            // A ledger failure must release the session-scoped migration lock
            // so that a different connection can investigate or retry safely.
            $observer = TestDatabase::connect();
            $schema = (string) $db->query('SELECT DATABASE()')->fetchColumn();
            $lockName = 'sif:schema-migrate:' . substr(hash('sha256', $schema), 0, 32);
            $probe = $observer->prepare('SELECT GET_LOCK(?, 0)');
            $unlock = $observer->prepare('SELECT RELEASE_LOCK(?)');
            $probe->execute([$lockName]);
            Assert::same(1, (int) $probe->fetchColumn());
            $unlock->execute([$lockName]);
            Assert::same(1, (int) $unlock->fetchColumn());
        } finally {
            $stmt->execute([$original, $file]);
        }
    }

    public function testAlteredSeedHashBlocksRunnerAndReadiness(): void
    {
        $db = TestDatabase::fresh();
        $runner = $this->runner();
        $seedFiles = $runner->seedFiles();
        Assert::same(true, $seedFiles !== []);

        $file = basename($seedFiles[0]);
        $original = hash_file('sha256', $seedFiles[0]);
        Assert::same(
            count($seedFiles),
            (int) $db->query('SELECT COUNT(*) FROM sif_seed_migration')->fetchColumn()
        );

        $stmt = $db->prepare('UPDATE sif_seed_migration SET SHA256=? WHERE SEED_FILE=?');
        try {
            $stmt->execute([str_repeat('0', 64), $file]);
            Assert::same(false, $runner->inspect($db)['seed:' . $file]);
            Assert::throws(\RuntimeException::class, static fn () => $runner->migrate($db));
        } finally {
            $stmt->execute([$original, $file]);
        }
    }

    public function testMissingExtensionTableAndAddedColumnBlockReadiness(): void
    {
        $db = TestDatabase::fresh();
        $runner = $this->runner();
        $db->exec('RENAME TABLE academic_reconciliation_item TO test_hidden_academic_item');
        try {
            Assert::same(false, $runner->inspect($db)['academic_reconciliation_item_table']);
        } finally {
            $db->exec('RENAME TABLE test_hidden_academic_item TO academic_reconciliation_item');
        }
        $db->exec('ALTER TABLE fiscal_queue RENAME COLUMN NEXT_RETRY_AT TO TEST_HIDDEN_RETRY');
        try {
            Assert::same(false, $runner->inspect($db)['fiscal_queue_columns']);
        } finally {
            $db->exec('ALTER TABLE fiscal_queue RENAME COLUMN TEST_HIDDEN_RETRY TO NEXT_RETRY_AT');
        }
    }

    public function testTpvCanonicalSeptemberContractIsNotOverwrittenByLaterCreate(): void
    {
        $db = TestDatabase::fresh();
        $runner = $this->runner();
        $expected = $runner->expectedSchema();

        // The second CREATE TABLE IF NOT EXISTS is NOT an ALTER and does not
        // remove historical resolution columns or the invoice/payment FKs.
        Assert::same(true, in_array('RESOLVED_AT', $expected['reconciliation_item'], true));
        Assert::same(true, in_array('RESOLVED_BY', $expected['reconciliation_item'], true));
        $checks = $runner->inspect($db);
        foreach ([
            'reconciliation_run_canonical_types',
            'reconciliation_item_canonical_types',
            'reconciliation_item_canonical_foreign_keys',
            'reconciliation_run_canonical_unique_keys',
            'reconciliation_item_canonical_unique_key',
        ] as $check) {
            Assert::same(true, $checks[$check]);
        }

        $db->exec('ALTER TABLE reconciliation_item DROP FOREIGN KEY fk_reconciliation_item_invoice');
        try {
            Assert::same(
                false,
                $runner->inspect($db)['reconciliation_item_canonical_foreign_keys']
            );
        } finally {
            $db->exec(
                'ALTER TABLE reconciliation_item ADD CONSTRAINT fk_reconciliation_item_invoice
                 FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA)'
            );
        }
        Assert::same(true, $runner->inspect($db)['reconciliation_item_canonical_foreign_keys']);
    }

    public function testFreshClearsExtensionDataAndRestoresSeedAndForeignKeys(): void
    {
        $db = TestDatabase::fresh();
        $db->exec("INSERT INTO redsys_payment_intent (UUID_INTENT, DS_ORDER, SOURCE_TYPE, EXPECTED_AMOUNT, SNAPSHOT_JSON) VALUES (UUID(), 'TEST-CLEANUP', 'TEST', 1.00, '{}')");
        $db->exec('UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER=17 WHERE ID=1');
        $db = TestDatabase::fresh();
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID=1')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn());
        $error = Assert::throws(\PDOException::class, static fn () => $db->exec("INSERT INTO payment_allocation (UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO) VALUES (UUID(), UUID(), 1, 'INVOICE_PAYMENT')"));
        Assert::same(1452, $error->errorInfo[1]);
    }

    public function testDatabaseGuardRejectsProductionAndMisleadingDsn(): void
    {
        foreach ([
            ['env'=>'production', 'db'=>['dsn'=>'mysql:host=localhost;dbname=sif_test']],
            ['env'=>'local', 'db'=>['dsn'=>'mysql:host=localhost;dbname=sif_test']],
            ['env'=>'test', 'db'=>['dsn'=>'mysql:host=test-server;dbname=production']],
            ['env'=>'test', 'db'=>['dsn'=>'mysql:host=localhost;dbname=sif_test_production;dbname=production']],
        ] as $config) {
            Assert::throws(\RuntimeException::class, static fn () => TestDatabase::assertSafeTestConfig($config));
        }
        TestDatabase::assertSafeTestConfig(['env'=>'test', 'db'=>['dsn'=>'mysql:host=localhost;dbname=sif_test']]);
    }

    public function testMigrationCliAllowsDevelopmentAndStillBlocksProduction(): void
    {
        $db = TestDatabase::fresh();
        $db->exec('UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER=91 WHERE ID=1');

        $development = ScriptRunner::run('scripts/run-migrations.php', ['SIF_ENV' => 'development']);
        Assert::same(0, $development['exit_code']);
        Assert::stringContainsString('Skipped ', $development['stdout']);
        Assert::same(91, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID=1')->fetchColumn());

        $production = ScriptRunner::run('scripts/run-migrations.php', ['SIF_ENV' => 'production']);
        Assert::same(1, $production['exit_code']);
        Assert::stringContainsString(
            'Migrations require CLI and SIF_ENV=development, local, test or preproduction.',
            $production['stderr']
        );
        Assert::same(91, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID=1')->fetchColumn());

        TestDatabase::fresh();
    }

    public function testRunnerRejectsConcurrentSuiteAndProductionBeforeResettingData(): void
    {
        $db = TestDatabase::fresh();
        $db->exec('UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER=73 WHERE ID=1');
        try {
            // The parent suite holds the advisory lock throughout its execution.
            $result = ScriptRunner::run('tests/run-tests.php');
            Assert::same(1, $result['exit_code']);
            Assert::stringContainsString('Another test suite is using this database.', $result['stderr']);
            $result = ScriptRunner::run('tests/run-tests.php', ['SIF_ENV' => 'production']);
            Assert::same(1, $result['exit_code']);
            Assert::stringContainsString('Destructive test actions require SIF_ENV=test.', $result['stderr']);
            Assert::same(73, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID=1')->fetchColumn());
        } finally {
            TestDatabase::fresh();
        }
    }
}

