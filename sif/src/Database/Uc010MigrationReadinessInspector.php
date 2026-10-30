<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * Read-only inventory and first-pending-migration gate for a chosen MySQL DB.
 * This is not a deployment authorization and never executes migration SQL.
 */
final class Uc010MigrationReadinessInspector
{
    public function __construct(private ?Uc010MigrationSafetyGuard $guard = null)
    {
        $this->guard ??= new Uc010MigrationSafetyGuard();
    }

    /** @param list<string> $files Paths to ordered, checked-in migration SQL. */
    public function inspect(\PDO $db, array $files, string $expectedSchema, string $expectedServerUuid): array
    {
        if (preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $expectedSchema) !== 1) {
            throw new \InvalidArgumentException('An explicit expected MySQL schema name is required.');
        }
        if (preg_match('/^[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}$/D', $expectedServerUuid) !== 1) {
            throw new \InvalidArgumentException('An explicit MySQL server UUID is required.');
        }
        $actualSchema = trim((string) $db->query('SELECT DATABASE()')->fetchColumn());
        if ($actualSchema !== $expectedSchema) {
            throw new \RuntimeException('Connected MySQL schema does not match --expected-schema.');
        }

        $actualServerUuid = strtolower(trim((string) $db->query('SELECT @@server_uuid')->fetchColumn()));
        if (!hash_equals(strtolower($expectedServerUuid), $actualServerUuid)) {
            throw new \RuntimeException('Connected MySQL server UUID does not match --expected-server-uuid.');
        }

        $exists = MigrationReadOnlyPdo::count($db,
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sif_schema_migration'"
        );
        $applied = [];
        if ($exists !== 0 && $exists !== 1) {
            throw new \RuntimeException('Migration ledger existence count is not qualified');
        }
        if ($exists === 1) {
            foreach (MigrationReadOnlyPdo::rows($db, 'SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration') as $row) {
                if (array_keys($row) !== ['MIGRATION_FILE', 'SHA256']
                    || !is_string($row['MIGRATION_FILE']) || !is_string($row['SHA256'])
                    || preg_match('/^[A-Za-z0-9_-]+\.sql$/D', $row['MIGRATION_FILE']) !== 1
                    || preg_match('/^[a-f0-9]{64}$/D', $row['SHA256']) !== 1
                    || isset($applied[$row['MIGRATION_FILE']])) {
                    throw new \RuntimeException('Migration ledger rows are not qualified');
                }
                $applied[$row['MIGRATION_FILE']] = $row['SHA256'];
            }
        }

        $inventory = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (!is_file($file) || !str_ends_with($name, '.sql') || isset($inventory[$name])) {
                throw new \RuntimeException('Invalid or duplicate migration file in local inventory.');
            }
            $hash = hash_file('sha256', $file);
            if (!is_string($hash)) {
                throw new \RuntimeException('Cannot hash local migration SQL.');
            }
            $inventory[$name] = $hash;
        }
        if ($inventory === []) {
            throw new \RuntimeException('No migration SQL files available.');
        }
        ksort($inventory, SORT_STRING);

        $errors = [];
        foreach ($applied as $name => $hash) {
            if (!isset($inventory[$name])) {
                $errors[] = 'Unknown migration in DB ledger: ' . $name;
            } elseif (!hash_equals($inventory[$name], (string) $hash)) {
                $errors[] = 'Migration SHA256 mismatch: ' . $name;
            }
        }
        $pending = array_keys(array_diff_key($inventory, $applied));
        $next = $pending[0] ?? null;
        if ($errors === [] && $next !== null) {
            try {
                // Inspect ONLY the next pending file. Guards of later files
                // require schema objects that earlier migrations may create.
                $this->guard->assertBefore($db, $next);
                if (WebInvoiceRelationOutboxMigrationGuard::handles($next)) {
                    (new WebInvoiceRelationOutboxMigrationGuard())->assertBefore($db, $next);
                }
            } catch (\Throwable $exception) {
                $errors[] = $exception->getMessage();
            }
        }

        return [
            'ok' => $errors === [],
            'status' => $errors !== [] ? 'BLOCKED' : ($next === null ? 'LEDGER_COMPLETE_SCHEMA_UNVERIFIED' : 'READY_FOR_MANUAL_REVIEW'),
            'environment_schema' => $actualSchema,
            'server_uuid' => $actualServerUuid,
            'migration_count' => count($inventory),
            'applied_count' => count($applied),
            'pending_count' => count($pending),
            'next_pending' => $next,
            'pending_migrations' => $pending,
            'errors' => $errors,
            'sql_writes_performed' => false,
            'production_authorized' => false,
            'note' => 'Only the first pending file was preflighted. Backup/restore, exclusive writer, DDL recovery and MySQL integration tests remain mandatory.',
        ];
    }
}
