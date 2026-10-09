<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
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
            'payment_status' => 'PAID',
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
