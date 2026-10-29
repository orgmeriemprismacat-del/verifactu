<?php

namespace Prisma\Sif\Database;

final class MigrationRunner
{
    public function __construct(private string $databaseDir) {}

    public function files(): array
    {
        $files = glob($this->databaseDir . '/migrations/*.sql') ?: [];
        sort($files, SORT_STRING);
        if ($files === []) {
            throw new \RuntimeException('No migration files found.');
        }
        return $files;
    }

    public function seedFiles(): array
    {
        $files = glob($this->databaseDir . '/seeds/*.sql') ?: [];
        sort($files, SORT_STRING);
        return $files;
    }

    public function migrate(\PDO $db): array
    {
        // The advisory lock is scoped to one MySQL schema, not to an
        // application worker or deployment process.
        $database = trim((string) $db->query('SELECT DATABASE()')->fetchColumn());
        if ($database === '') {
            throw new \RuntimeException('Migration requires an explicitly selected MySQL schema.');
        }

        $lockName = 'sif:schema-migrate:' . substr(hash('sha256', $database), 0, 32);
        $acquire = $db->prepare('SELECT GET_LOCK(?, 0)');
        $acquire->execute([$lockName]);
        if ((int) $acquire->fetchColumn() !== 1) {
            throw new \RuntimeException('Another migration is running on this MySQL schema.');
        }

        try {
            return $this->migrateLocked($db);
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
            // MySQL session locks, rather than DDL transactions, serialize
            // migration runners; they do not roll back a failed DDL file.
        }
    }

    private function migrateLocked(\PDO $db): array
    {
        $db->exec('CREATE TABLE IF NOT EXISTS sif_schema_migration (
            MIGRATION_FILE VARCHAR(255) NOT NULL PRIMARY KEY,
            SHA256 CHAR(64) NOT NULL,
            APPLIED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $applied = $db->query('SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $files = $this->files();
        // Validate the entire ledger before running any pending DDL.
        foreach ($applied as $name => $hash) {
            $path = $this->databaseDir . '/migrations/' . $name;
            if (!in_array($path, $files, true) || !hash_equals($hash, hash_file('sha256', $path))) {
                throw new \RuntimeException("Applied migration {$name} is missing or has changed; create a new additive migration instead.");
            }
        }
        $tablesBefore = $db->query(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
        )->fetchAll(\PDO::FETCH_COLUMN);
        if (in_array('sif_seed_migration', $tablesBefore, true)) {
            $this->validateSeedLedger($db);
        }

        $record = $db->prepare('INSERT INTO sif_schema_migration (MIGRATION_FILE, SHA256) VALUES (?, ?)');
        $messages = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (isset($applied[$name])) {
                $messages[] = "Skipped {$name} (already applied)";
                continue;
            }
            // Reject known unsafe legacy UC-010 states before any irreversible DDL.
            // This read-only guard cannot make MySQL multi-statement DDL atomic.
            (new Uc010MigrationSafetyGuard())->assertBefore($db, $name);
            // UC-011 is an exceptional backfill: a successful DDL is not
            // evidence that the previous legacy identity relations were sound.
            // Fail BEFORE CREATE TABLE/INSERT so a partial DDL cannot occur
            // while known duplicates or unbound historical invoices exist.
            if ($name === '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql') {
                $uc011 = (new \Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight())
                    ->inspect($db);
                if ($uc011['ready_for_schema_migration'] !== true) {
                    throw new \RuntimeException(
                        'UC-011 legacy identity migration blocked by read-only preflight: '
                        . $uc011['schema_state']
                        . ', blocking groups: ' . $uc011['blocking_count']
                    );
                }
            }
            // The DEV snapshot already contains five SIF panel tables created
            // outside the migration ledger. CREATE IF NOT EXISTS must not hide
            // a divergent schema and then falsely mark the file as applied.
            if ($name === SifUnregisteredDashboardSchemaGuard::MIGRATION) {
                (new SifUnregisteredDashboardSchemaGuard())->assertBefore($db);
            }
            // MySQL DDL commits implicitly: never mark a partially failed file as applied.
            if (WebInvoiceRelationOutboxMigrationGuard::handles($name)) {
                (new WebInvoiceRelationOutboxMigrationGuard())->assertBefore($db, $name);
            }
            // The immutable fund-scope ALTER must inherit the parent invoice
            // UUID collation, rather than a divergent legacy table default.
            // The guard validates before/after; only this runner records SHA.
            if ($name === UsocFundScopeMigrationGuard::MIGRATION) {
                $fundScope = new UsocFundScopeMigrationGuard();
                $db->exec($fundScope->executionSql($db, $file));
                $fundScope->assertAfter($db);
            } else {
                $db->exec((string) file_get_contents($file));
            }
            if (WebInvoiceRelationOutboxMigrationGuard::handles($name)) {
                (new WebInvoiceRelationOutboxMigrationGuard())->assertAfter($db);
            }
            $record->execute([$name, hash_file('sha256', $file)]);
            $messages[] = "Migrated {$name}";
        }
        $this->seed($db);
        return $messages;
    }

    public function seed(\PDO $db, bool $force = false): void
    {
        $this->assertSeedLedgerAvailable($db);
        $this->validateSeedLedger($db);
        $applied = $db->query(
            'SELECT SEED_FILE, SHA256 FROM sif_seed_migration'
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        $files = $this->seedFiles();

        $record = $db->prepare(
            'INSERT INTO sif_seed_migration (SEED_FILE, SHA256) VALUES (?, ?)'
        );
        foreach ($files as $file) {
            $name = basename($file);
            if (!$force && isset($applied[$name])) {
                continue;
            }

            $db->exec((string) file_get_contents($file));
            if (!isset($applied[$name])) {
                $record->execute([$name, hash_file('sha256', $file)]);
                $applied[$name] = hash_file('sha256', $file);
            }
        }
    }

    private function validateSeedLedger(\PDO $db): void
    {
        $this->assertSeedLedgerAvailable($db);
        $applied = $db->query(
            'SELECT SEED_FILE, SHA256 FROM sif_seed_migration'
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        $files = $this->seedFiles();

        foreach ($applied as $name => $hash) {
            $path = $this->databaseDir . '/seeds/' . $name;
            if (!in_array($path, $files, true) || !hash_equals($hash, hash_file('sha256', $path))) {
                throw new \RuntimeException(
                    "Applied seed {$name} is missing or has changed; create a new additive seed instead."
                );
            }
        }
    }

    private function assertSeedLedgerAvailable(\PDO $db): void
    {
        $exists = (int) $db->query(
            "SELECT COUNT(*)
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'sif_seed_migration'"
        )->fetchColumn();

        if ($exists !== 1) {
            throw new \RuntimeException('Seed migration ledger is not available.');
        }
    }

    /** Schema names come exclusively from checked-in SQL, never from user input. */
    public function expectedSchema(): array
    {
        $schema = [];
        foreach ($this->files() as $file) {
            $sql = (string) file_get_contents($file);
            preg_match_all('/CREATE TABLE IF NOT EXISTS\s+(\w+)\s*\((.*?)\)\s*ENGINE=/si', $sql, $tables, PREG_SET_ORDER);
            foreach ($tables as $table) {
                preg_match_all('/^\s*`?(\w+)`?\s+(?:BIGINT|INT|TINYINT|CHAR|VARCHAR|DECIMAL|DATE|DATETIME|JSON|TEXT|LONGTEXT)\b/mi', $table[2], $columns);
                // The September TPV tables define the canonical physical schema;
                // October's CREATE IF NOT EXISTS is not a migration of their shape.
                if (isset($schema[$table[1]]) &&
                    in_array($table[1], ['reconciliation_run', 'reconciliation_item'], true)) {
                    continue;
                }
                $schema[$table[1]] = $columns[1];
            }
            preg_match_all('/ALTER TABLE\s+(\w+)\s+(.*?);/si', $sql, $alters, PREG_SET_ORDER);
            foreach ($alters as $alter) {
                preg_match_all('/ADD COLUMN\s+(\w+)/i', $alter[2], $columns);
                $schema[$alter[1]] = array_merge($schema[$alter[1]] ?? [], $columns[1]);
            }
        }
        return $schema;
    }

    /** Read-only verification of every migration hash, table and declared column. */
    public function inspect(\PDO $db): array
    {
        $checks = [];
        $tables = $db->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchAll(\PDO::FETCH_COLUMN);
        $ledger = in_array('sif_schema_migration', $tables, true)
            ? $db->query('SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration')->fetchAll(\PDO::FETCH_KEY_PAIR) : [];
        $expectedFiles = [];
        foreach ($this->files() as $file) {
            $name = basename($file);
            $expectedFiles[] = $name;
            $checks['migration:' . $name] = isset($ledger[$name]) && hash_equals(hash_file('sha256', $file), $ledger[$name]);
        }
        $checks['migration_ledger_no_unknown_files'] = array_diff(array_keys($ledger), $expectedFiles) === [];
        $pendingFiles = array_values(array_diff($expectedFiles, array_keys($ledger)));
        if (isset($pendingFiles[0]) && WebInvoiceRelationOutboxMigrationGuard::handles($pendingFiles[0])) {
            try {
                (new WebInvoiceRelationOutboxMigrationGuard())->assertBefore($db, $pendingFiles[0]);
                $checks['next_web_outbox_bootstrap_preflight'] = true;
            } catch (\Throwable) {
                $checks['next_web_outbox_bootstrap_preflight'] = false;
            }
        }

        $checks['sif_seed_migration_table'] = in_array('sif_seed_migration', $tables, true);
        $seedLedger = $checks['sif_seed_migration_table']
            ? $db->query('SELECT SEED_FILE, SHA256 FROM sif_seed_migration')->fetchAll(\PDO::FETCH_KEY_PAIR)
            : [];
        $expectedSeedFiles = [];
        foreach ($this->seedFiles() as $file) {
            $name = basename($file);
            $expectedSeedFiles[] = $name;
            $checks['seed:' . $name] = isset($seedLedger[$name])
                && hash_equals(hash_file('sha256', $file), $seedLedger[$name]);
        }
        $checks['seed_ledger_no_unknown_files'] =
            array_diff(array_keys($seedLedger), $expectedSeedFiles) === [];

        $columns = $db->query('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()')->fetchAll(\PDO::FETCH_GROUP | \PDO::FETCH_COLUMN);
        foreach ($this->expectedSchema() as $table => $expectedColumns) {
            $checks[$table . '_table'] = in_array($table, $tables, true);
            $checks[$table . '_columns'] = array_diff($expectedColumns, $columns[$table] ?? []) === [];
        }
        // Canonical contracts: preserve resolution history, FK integrity and
        // original length/nullability even if the later CREATE declares otherwise.
        $specs = [
            'reconciliation_run' => [
                'ID' => ['bigint', 'NO'],
                'RECONCILIATION_TYPE' => ['varchar(50)', 'NO'],
                'IDEMPOTENCY_KEY' => ['varchar(140)', 'NO'],
                'STARTED_BY' => ['varchar(120)', 'YES'],
                'CORRELATION_ID' => ['varchar(120)', 'NO'],
            ],
            'reconciliation_item' => [
                'ID' => ['bigint', 'NO'],
                'SOURCE_REFERENCE' => ['varchar(120)', 'YES'],
                'RESOLVED_BY' => ['varchar(120)', 'YES'],
                'RESOLVED_AT' => ['datetime(6)', 'YES'],
            ],
        ];
        $rows = $db->query(
            "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME IN ('reconciliation_run','reconciliation_item')"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $actual = [];
        foreach ($rows as $row) {
            $actual[$row['TABLE_NAME']][$row['COLUMN_NAME']] = [
                strtolower((string) $row['COLUMN_TYPE']),
                (string) $row['IS_NULLABLE'],
            ];
        }
        foreach ($specs as $table => $columnsSpec) {
            $key = $table . '_canonical_types';
            $checks[$key] = true;
            foreach ($columnsSpec as $name => $type) {
                if (($actual[$table][$name] ?? null) !== $type) {
                    $checks[$key] = false;
                }
            }
        }
        $fkRows = $db->query(
            "SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME='reconciliation_item'
               AND REFERENCED_TABLE_NAME IS NOT NULL"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $actualFks = [];
        foreach ($fkRows as $row) {
            $actualFks[$row['COLUMN_NAME']] = [
                $row['REFERENCED_TABLE_NAME'], $row['REFERENCED_COLUMN_NAME'],
            ];
        }
        $checks['reconciliation_item_canonical_foreign_keys'] =
            ($actualFks['UUID_RUN'] ?? null) === ['reconciliation_run', 'UUID_RUN']
            && ($actualFks['UUID_FACTURA'] ?? null) === ['factura', 'UUID_FACTURA']
            && ($actualFks['UUID_PAYMENT'] ?? null) === ['payment_transaction', 'UUID_PAYMENT'];

        $indexRows = $db->query(
            "SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME IN ('reconciliation_run','reconciliation_item')
             ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $unique = [];
        foreach ($indexRows as $row) {
            if ((int) $row['NON_UNIQUE'] === 0) {
                $unique[$row['TABLE_NAME']][$row['INDEX_NAME']][] = $row['COLUMN_NAME'];
            }
        }
        $runUniques = array_values($unique['reconciliation_run'] ?? []);
        $itemUniques = array_values($unique['reconciliation_item'] ?? []);
        $checks['reconciliation_run_canonical_unique_keys'] =
            in_array(['UUID_RUN'], $runUniques, true)
            && in_array(['IDEMPOTENCY_KEY'], $runUniques, true);
        $checks['reconciliation_item_canonical_unique_key'] =
            in_array(['UUID_ITEM'], $itemUniques, true);
        // Ledger presence is not proof that FK/CHECK/UUID metadata remained
        // intact after the migration. Postflight is SELECT-only, including the
        // exact contract used for interrupted-DDL recovery.
        if (isset($ledger[UsocFundScopeMigrationGuard::MIGRATION])) {
            try {
                (new UsocFundScopeMigrationGuard())->assertAfter($db);
                $checks['uc090_fund_uuid_scope_physical_contract'] = true;
            } catch (\RuntimeException $error) {
                $checks['uc090_fund_uuid_scope_physical_contract'] = false;
            }
        }
        return $checks;
    }
}

