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
            // MySQL DDL commits implicitly: never mark a partially failed file as applied.
            $db->exec((string) file_get_contents($file));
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
        return $checks;
    }
}

