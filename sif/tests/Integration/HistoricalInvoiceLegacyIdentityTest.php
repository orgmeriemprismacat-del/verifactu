<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight;
use Prisma\Sif\Service\HistoricalInvoiceMigrationService;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class HistoricalInvoiceLegacyIdentityTest
{
    public function testExactRetryKeepsOneLegacyClaim(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $first = $service->importHistoricalInvoice($this->input());
        $second = $service->importHistoricalInvoice($this->input());

        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM historical_invoice_legacy_coverage'
        )->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM fact_rels WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'"
        )->fetchColumn());
    }

    public function testSecondInvoiceForSameLegacyIdRollsBack(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $service->importHistoricalInvoice($this->input());

        $second = $this->input();
        $second['num_visible'] = 'A2024/000124';
        $second['idempotency_key'] = 'HISTORIC|SECOND-FOR-SAME-LEGACY';
        $exception = Assert::throws(
            SifException::class,
            fn (): array => $service->importHistoricalInvoice($second),
            409
        );

        Assert::stringContainsString('legacy invoice origin', $exception->getMessage());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM historical_invoice_legacy_coverage')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
    }

    public function testMismatchedHistoricRelationIsRejectedBeforeInsert(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        $input['relations'] = [[
            'source_type' => 'HISTORIC_WEB_FACTURES',
            'source_id' => 9999,
            'relation_type' => 'HISTORIC_LINK',
        ]];

        Assert::throws(
            SifException::class,
            fn (): array => $this->service($db)->importHistoricalInvoice($input),
            422
        );
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testMissingHistoricRelationIsRejectedBeforeInsert(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        $input['relations'] = [[
            'source_type' => 'INSCRIPCIO',
            'source_id' => 8123,
            'relation_type' => 'ORIGIN',
        ]];

        Assert::throws(
            SifException::class,
            fn (): array => $this->service($db)->importHistoricalInvoice($input),
            422
        );
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testDuplicateHistoricRelationIsRejectedBeforeInsert(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        $relation = [
            'source_type' => 'HISTORIC_WEB_FACTURES',
            'source_id' => 9123,
            'relation_type' => 'HISTORIC_LINK',
        ];
        $input['relations'] = [$relation, $relation];

        Assert::throws(
            SifException::class,
            fn (): array => $this->service($db)->importHistoricalInvoice($input),
            422
        );
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testPreflightReportsDuplicateHistoricalRelation(): void
    {
        $db = TestDatabase::fresh();
        $this->service($db)->importHistoricalInvoice($this->input());
        $preflight = new HistoricalInvoiceLegacyCoveragePreflight();
        $clean = $preflight->inspect($db);

        Assert::same(true, $clean['read_only']);
        Assert::same('APPLIED', $clean['schema_state']);
        Assert::same(0, $clean['blocking_count']);

        $db->exec(
            "INSERT INTO fact_rels (UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, VISIBLE_ALUMNE)
             SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, VISIBLE_ALUMNE
             FROM fact_rels WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES' LIMIT 1"
        );
        $violations = $preflight->inspect($db);
        Assert::same(1, $violations['blocking_group_counts']['duplicate_relation_rows']);
        Assert::same(false, $violations['ready_for_schema_migration']);
    }

    public function testPreflightDetectsNoncanonicalHistoricalRelationTokens(): void
    {
        $db = TestDatabase::fresh();
        $this->service($db)->importHistoricalInvoice($this->input());
        $db->exec("UPDATE fact_rels
                   SET SOURCE_TYPE = 'historic_web_factures', RELATION_TYPE = 'historic_link'
                   WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'");
        $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
        Assert::same(1, $report['blocking_group_counts']['noncanonical_historical_relation_tokens']);
        Assert::same(false, $report['ready_for_schema_migration']);
    }

    public function testPreflightDetectsNoncanonicalHistoricalLineOrigins(): void
    {
        $db = TestDatabase::fresh();
        $this->service($db)->importHistoricalInvoice($this->input());
        $db->exec("UPDATE factura_linia
                   SET SOURCE_TYPE = 'historic_web_factures'
                   WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'");
        $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
        Assert::same(1, $report['blocking_group_counts']['noncanonical_historical_line_tokens']);
        Assert::same(false, $report['ready_for_schema_migration']);
    }

    public function testPreflightFlagsInvalidHistoricalSourceId(): void
    {
        $db = TestDatabase::fresh();
        $this->service($db)->importHistoricalInvoice($this->input());
        $db->exec("UPDATE fact_rels SET SOURCE_ID = 0
                   WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'");
        $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
        Assert::same(1, $report['blocking_group_counts']['invalid_source_id']);
        Assert::same(false, $report['ready_for_schema_migration']);
    }

    public function testLegacyIdAliasesRemainCompatible(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        unset($input['legacy_id']);
        $input['id_factura_web'] = '0009123';

        $first = $this->service($db)->importHistoricalInvoice($input);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(9123, (int) $db->query(
            'SELECT SOURCE_ID FROM historical_invoice_legacy_coverage LIMIT 1'
        )->fetchColumn());
    }

    public function testConflictingLegacyIdAliasesAreRejected(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input();
        $input['source_id'] = 9999;

        Assert::throws(
            SifException::class,
            fn (): array => $this->service($db)->importHistoricalInvoice($input),
            422
        );
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testPreflightDetectsMissingLegacyClaim(): void
    {
        $db = TestDatabase::fresh();
        $this->service($db)->importHistoricalInvoice($this->input());
        $db->exec('DELETE FROM historical_invoice_legacy_coverage');
        $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);

        Assert::same(1, $report['blocking_group_counts']['unclaimed_legacy_sources']);
        Assert::same(false, $report['ready_for_schema_migration']);
    }

    public function testPreflightDetectsTamperedLegacyClaim(): void
    {
        $db = TestDatabase::fresh();
        $this->service($db)->importHistoricalInvoice($this->input());
        $db->exec(
            "UPDATE historical_invoice_legacy_coverage
             SET IDEMPOTENCY_KEY = 'HISTORIC|INVALID-CLAIM'"
        );
        $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);

        Assert::same(1, $report['blocking_group_counts']['claim_relation_or_payload_mismatch']);
        Assert::same(false, $report['ready_for_schema_migration']);
    }

    public function testPreflightDetectsMigrationLedgerHashMismatch(): void
    {
        $db = TestDatabase::fresh();
        $migration = '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';
        $get = $db->prepare(
            'SELECT SHA256 FROM sif_schema_migration WHERE MIGRATION_FILE = ?'
        );
        $get->execute([$migration]);
        $original = $get->fetchColumn();
        Assert::same(64, strlen((string) $original));

        $set = $db->prepare(
            'UPDATE sif_schema_migration SET SHA256 = ? WHERE MIGRATION_FILE = ?'
        );
        try {
            $set->execute([str_repeat('0', 64), $migration]);
            $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
            Assert::same('LEDGER_HASH_MISMATCH', $report['schema_state']);
            Assert::same(false, $report['ready_for_schema_migration']);
        } finally {
            // TestDatabase::fresh() validates the ledger before every test.
            $set->execute([$original, $migration]);
        }
    }

    public function testPreflightDetectsPartialTableWithoutMigrationLedger(): void
    {
        $db = TestDatabase::fresh();
        $migration = '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';
        $get = $db->prepare(
            'SELECT SHA256 FROM sif_schema_migration WHERE MIGRATION_FILE = ?'
        );
        $get->execute([$migration]);
        $original = $get->fetchColumn();
        Assert::same(64, strlen((string) $original));

        $delete = $db->prepare(
            'DELETE FROM sif_schema_migration WHERE MIGRATION_FILE = ?'
        );
        $restore = $db->prepare(
            'INSERT INTO sif_schema_migration (MIGRATION_FILE, SHA256) VALUES (?, ?)'
        );
        try {
            $delete->execute([$migration]);
            $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
            Assert::same('PARTIAL_TABLE_WITHOUT_LEDGER', $report['schema_state']);
            Assert::same(false, $report['ready_for_schema_migration']);
        } finally {
            $restore->execute([$migration, $original]);
        }
    }

    public function testMigrationSqlDoesNotHideDuplicateLegacyRows(): void
    {
        $path = dirname(__DIR__, 2)
            . '/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';
        $sql = file_get_contents($path);
        Assert::same(true, is_string($sql));
        Assert::same(true, str_contains($sql, 'UNIQUE KEY uq_historical_invoice_legacy_source'));
        Assert::same(true, str_contains($sql, 'FROM fact_rels AS fr'));
        // One duplicate origin must fail the UNIQUE insert, not be deduplicated.
        Assert::same(false, preg_match('/SELECT\\s+DISTINCT\\s+/i', $sql) === 1);
        Assert::same(false, preg_match('/INSERT\\s+IGNORE\\s+/i', $sql) === 1);
        Assert::same(true, str_contains($sql, 'LEFT JOIN factura AS f'));
        Assert::same(false, str_contains($sql, 'fr.SOURCE_ID IS NOT NULL'));

    }

    public function testPreflightDetectsOrphanLegacyClaim(): void
    {
        $db = TestDatabase::fresh();
        $this->service($db)->importHistoricalInvoice($this->input());
        $original = (string) $db->query(
            'SELECT UUID_FACTURA FROM historical_invoice_legacy_coverage'
        )->fetchColumn();
        $orphan = '00000000-0000-4000-8000-000000000001';
        $db->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $update = $db->prepare(
                'UPDATE historical_invoice_legacy_coverage SET UUID_FACTURA = ?'
            );
            $update->execute([$orphan]);
            $db->exec('SET FOREIGN_KEY_CHECKS = 1');

            $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
            Assert::same(1, $report['blocking_group_counts']['claim_relation_or_payload_mismatch']);
            Assert::same(false, $report['ready_for_schema_migration']);
        } finally {
            // Restore the synthetic fixture even if assertions fail.
            $db->exec('SET FOREIGN_KEY_CHECKS = 0');
            try {
                $restore = $db->prepare(
                    'UPDATE historical_invoice_legacy_coverage SET UUID_FACTURA = ?'
                );
                $restore->execute([$original]);
            } finally {
                $db->exec('SET FOREIGN_KEY_CHECKS = 1');
            }
        }
    }

    public function testPreflightBlocksHistoricalInvoiceWithMissingOriginRelation(): void
    {
        $db = TestDatabase::fresh();
        $this->service($db)->importHistoricalInvoice($this->input());
        $db->exec(
            "DELETE FROM fact_rels WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'"
        );
        $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);

        Assert::same(1, $report['blocking_group_counts']['historic_invoice_missing_legacy_origin']);
        Assert::same(false, $report['ready_for_schema_migration']);
    }

    public function testLegacyClaimsRejectHistoricalInvoiceReclassifiedToVerifactu(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $service->importHistoricalInvoice($this->input());
        $db->exec("UPDATE factura SET ESTAT_AEAT = 'PENDING'
            WHERE SOURCE_CHANNEL = 'MIGRACIO' AND ESTAT_FACTURA = 'HISTORICAL'");

        $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
        Assert::same('APPLIED', $report['schema_state']);
        Assert::same(1, $report['blocking_group_counts']['nonhistorical_target']);
        Assert::same(1, $report['blocking_group_counts']['claim_relation_or_payload_mismatch']);
        Assert::same(false, HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($report));

        // Repeat of a source invoice cannot silently traverse this mismatch.
        Assert::throws(SifException::class, function () use ($service): void {
            $service->importHistoricalInvoice($this->input());
        }, 503);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM historical_invoice_legacy_coverage')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
    }

    private function service(\PDO $db): HistoricalInvoiceMigrationService
    {
        return new HistoricalInvoiceMigrationService(
            new TransactionRunner($db),
            new HistoricalInvoicePayloadBuilder(),
            new HistoricalInvoiceMigrationRepository(new UuidGenerator())
        );
    }

    private function input(): array
    {
        return [
            'num_visible' => 'A2024/000123',
            'issue_date' => '2024-03-15 10:00:00',
            'legacy_id' => 9123,
            'payment_status' => 'UNKNOWN',
            'billing' => [
                'name' => 'Client Historic',
                'nif' => '12345678Z',
                'country' => 'ES',
            ],
            'totals' => [
                'import_base' => '100.00',
                'discount' => '0.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '100.00',
            ],
            'lines' => [[
                'concept' => 'Factura historica',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'import_base' => '100.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '100.00',
                'source_type' => 'HISTORIC_WEB_FACTURES',
                'source_id' => 9123,
            ]],
        ];
    }
}
