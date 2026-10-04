<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Repository\{FiscalRecordRepository, ManualPaymentInvoiceRepository};
use Prisma\Sif\Service\{
    AeatFiscalCorrectionService,
    AeatInvoiceRecordMapper,
    FiscalRecordPayloadBuilder,
    FiscalRecordService
};
use Prisma\Sif\Tests\Support\{AeatFixtures, Assert, Fixtures, TestDatabase};

final class AeatFiscalCorrectionServiceTest
{
    public function testSubsanationRebuildsOfficialFieldsFromPersistedInvoice(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice($this->officialPayload(
            'AEAT|CORRECTION|SUBSANATE'
        ));

        $service = $this->service($db);
        $result = $service->subsanateFromPersistedInvoice($invoice['uuid_factura'], [
            'reason' => 'DESGLOSE_REGISTRE',
            'subsanation_kind' => 'SUBSANACION',
            'request_id' => '11111111-1111-4111-8111-111111111111',
            'created_by' => 'admin-test',
        ]);

        Assert::same('SUBSANACIO', $result['record_type']);
        Assert::same(2, $result['fiscal_order']);

        $payload = json_decode(
            (string) $db->query(
                'SELECT PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER DESC LIMIT 1'
            )->fetchColumn(),
            true
        );
        Assert::same('S', $payload['aeat']['record']['Subsanacion']);
        Assert::same('N', $payload['aeat']['record']['RechazoPrevio']);
        Assert::same('E1', $payload['aeat']['record']['Desglose']['DetalleDesglose'][0]['OperacionExenta']);
        Assert::same($invoice['num_visible'], $payload['aeat']['record']['IDFactura']['NumSerieFactura']);
    }

    public function testCancellationCreatesNewRecordAndNeverEditsOriginal(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice($this->officialPayload(
            'AEAT|CORRECTION|CANCEL'
        ));
        $originalHash = (string) $db->query(
            'SELECT HASH_FACT FROM factura_registres WHERE FISCAL_ORDER = 1'
        )->fetchColumn();

        $result = $this->service($db)->cancelRecord($invoice['uuid_factura'], [
            'reason' => 'ANUL_LACIO_CLASSIFICADA',
            'cancellation_mode' => 'NORMAL',
            'request_id' => '22222222-2222-4222-8222-222222222222',
            'created_by' => 'admin-test',
        ]);

        Assert::same('ANULACIO', $result['record_type']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(
            $originalHash,
            (string) $db->query('SELECT HASH_FACT FROM factura_registres WHERE FISCAL_ORDER = 1')->fetchColumn()
        );
        Assert::same(
            'CANCELLED',
            (string) $db->query('SELECT ESTAT_FACTURA FROM factura')->fetchColumn()
        );
    }

    private function service(\PDO $db): AeatFiscalCorrectionService
    {
        $records = new FiscalRecordService(
            new TransactionRunner($db),
            new ManualPaymentInvoiceRepository(),
            new FiscalRecordRepository(new HashCalculator()),
            new FiscalRecordPayloadBuilder()
        );

        return new AeatFiscalCorrectionService(
            $db,
            $records,
            new AeatInvoiceRecordMapper(
                '89890001K',
                'EMISOR DE PRUEBAS',
                [
                    'system_name' => 'SIF PrisMa',
                    'system_id' => 'PM',
                    'system_version' => '1.0.0',
                    'installation_id' => 'TEST-01',
                ],
                'E1'
            )
        );
    }

    private function officialPayload(string $key): array
    {
        $snapshot = AeatFixtures::snapshot();
        $fields = $snapshot['record'];
        $fields['Desglose'] = ['DetalleDesglose' => [[
            'Impuesto' => '01',
            'ClaveRegimen' => '01',
            'OperacionExenta' => 'E1',
            'BaseImponibleOimporteNoSujeto' => '120.00',
        ]]];

        return Fixtures::invoicePayload([
            'idempotency_key' => $key,
            'totals' => [
                'import_base' => '120.00',
                'discount' => '0.00',
                'taxable_base' => '120.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'exemption_reason' => 'E1',
                'total' => '120.00',
            ],
            'lines' => [[
                'concept' => 'Curs individual',
                'detail' => 'Curs de prova',
                'quantity' => '1.00',
                'unit_price' => '120.00',
                'base' => '120.00',
                'import_base' => '120.00',
                'discount_amount' => '0.00',
                'taxable_base' => '120.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'exemption_reason' => 'E1',
                'total' => '120.00',
                'source_type' => 'INSCRIPCIO',
                'source_id' => 10,
            ]],
            'aeat_fields' => $fields,
            'aeat_header' => $snapshot['header'],
        ]);
    }
}
