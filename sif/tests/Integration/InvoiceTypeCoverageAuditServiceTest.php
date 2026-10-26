<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Service\HistoricalInvoiceMigrationService;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Service\InvoiceTypeCoverageAuditService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class InvoiceTypeCoverageAuditServiceTest
{
    public function testReportsF3AbsentWhenThereAreNoF3Invoices(): void
    {
        $db = TestDatabase::fresh();
        $this->importHistorical($db, 'A2024/000001', 'F1');

        $result = (new InvoiceTypeCoverageAuditService())->audit($db);

        Assert::same(1, $result['total_invoices']);
        Assert::same(1, $result['counts_by_type']['F1']);
        Assert::same(0, $result['f3_count']);
        Assert::same(true, $result['f3_absent']);
        Assert::same([], $result['f3_examples']);
    }

    public function testDetectsF3WithoutChangingAnyInvoice(): void
    {
        $db = TestDatabase::fresh();
        $this->importHistorical($db, 'A2024/000001', 'F1');
        $this->importHistorical($db, 'A2024/000002', 'F1');
        $db->exec(
            "UPDATE factura SET TIPUS_FACTURA = 'F3' WHERE NUM_VISIBLE = 'A2024/000002'"
        );

        $before = (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn();
        $result = (new InvoiceTypeCoverageAuditService())->audit($db);
        $after = (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn();

        Assert::same(2, $before);
        Assert::same($before, $after);
        Assert::same(1, $result['f3_count']);
        Assert::same(false, $result['f3_absent']);
        Assert::same(1, count($result['f3_examples']));
        Assert::same('A2024/000002', $result['f3_examples'][0]['NUM_VISIBLE']);
        Assert::same('NO_VERIFACTU', $result['f3_examples'][0]['ESTAT_AEAT']);
    }

    private function importHistorical(\PDO $db, string $visible, string $type): void
    {
        $service = new HistoricalInvoiceMigrationService(
            new TransactionRunner($db),
            new HistoricalInvoicePayloadBuilder(),
            new HistoricalInvoiceMigrationRepository(new UuidGenerator())
        );

        $service->importHistoricalInvoice([
            'legacy_id' => (int) substr($visible, -6),
            'relations' => [[
                'source_type' => 'HISTORIC_WEB_FACTURES',
                'source_id' => (int) substr($visible, -6),
                'relation_type' => 'HISTORIC_LINK',
            ]],
            'num_visible' => $visible,
            'type' => $type,
            'issue_date' => '2024-01-15 10:00:00',
            'payment_status' => 'PAID',
            'billing' => [
                'name' => 'Audit Test',
                'nif' => '12345678Z',
                'country' => 'ES',
            ],
            'totals' => [
                'import_base' => '10.00',
                'discount' => '0.00',
                'taxable_base' => '10.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '10.00',
            ],
            'lines' => [[
                'concept' => 'Historic audit row',
                'quantity' => '1.00',
                'unit_price' => '10.00',
                'base' => '10.00',
                'total' => '10.00',
            ]],
        ]);
    }
}
