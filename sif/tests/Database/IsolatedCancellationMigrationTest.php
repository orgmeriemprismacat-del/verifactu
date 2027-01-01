<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Database;

use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class IsolatedCancellationMigrationTest
{
    public function testTestSchemaRetainsTablesTriggersViewsAndOriginalHashes(): void
    {
        $db = TestDatabase::connect();
        $schema = $db->query('SELECT DATABASE()')->fetchColumn();
        $runner = new MigrationRunner(dirname(__DIR__, 2) . '/database');
        $runner->migrate($db);
        Assert::same($schema, $db->query('SELECT DATABASE()')->fetchColumn());
        $ledger = $db->query('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration')->fetchAll(\PDO::FETCH_KEY_PAIR);
        foreach ($runner->files() as $file) {
            Assert::same(hash_file('sha256', $file), $ledger[basename($file)]);
        }
        foreach (['manual_invoice_independent_bank_audit', 'manual_invoice_independent_pending_audit',
            'enrollment_fund_movement_fiscal_attribution', 'enrollment_fund_movement_logical_lot'] as $object) {
            $db->query("SELECT * FROM $object LIMIT 0")->closeCursor();
        }
        $count = $db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS
            WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME IN (
                'historical_fiscal_provenance_insert_guard','historical_fiscal_raw_reversal_guard',
                'historical_compensation_binding_insert_guard','historical_compensation_binding_update_guard',
                'historical_compensation_binding_delete_guard','historical_consumption_scope_insert_guard',
                'historical_consumption_scope_update_guard','historical_consumption_scope_delete_guard'
            )")->fetchColumn();
        Assert::same(8, (int) $count);
    }

    public function testRejectsForeignSchemasAndChangedClientScripts(): void
    {
        $adapt = new \ReflectionMethod(MigrationRunner::class, 'isolatedTestSql');
        $name = '2026_11_16_000201_manual_independent_invoice_bank_audit_dev.sql';
        $sql = file_get_contents(dirname(__DIR__, 2) . '/database/migrations/' . $name);
        foreach (['sif_dev', 'sif_pre', 'factures', 'sif_testing'] as $schema) {
            Assert::throws(\RuntimeException::class, fn () => $adapt->invoke(null, $schema, $name, $sql));
        }
        Assert::throws(\RuntimeException::class, fn () => $adapt->invoke(null, 'sif_test', $name, $sql . ' '));
        Assert::throws(\RuntimeException::class, fn () => $adapt->invoke(null, 'sif_test', 'unknown.sql', $sql));
    }
}
