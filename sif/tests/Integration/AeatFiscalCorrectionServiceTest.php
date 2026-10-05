<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Repository\{FiscalRecordRepository, ManualPaymentInvoiceRepository};
use Prisma\Sif\Service\{
    AeatFiscalCorrectionService,
    FiscalRecordPayloadBuilder,
    FiscalRecordService
};
use Prisma\Sif\Tests\Support\{Assert, Fixtures, TestDatabase};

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

    public function testSubsanationRejectsTamperedImmutableFiscalSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice($this->officialPayload(
            'AEAT|CORRECTION|TAMPERED'
        ));

        $json = (string) $db->query(
            'SELECT PAYLOAD_JSON FROM factura_registres WHERE FISCAL_ORDER = 1'
        )->fetchColumn();
        $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $payload['fiscal_snapshot']['invoice']['totals']['total'] = '999.99';

        $db->prepare(
            'UPDATE factura_registres SET PAYLOAD_JSON = ? WHERE FISCAL_ORDER = 1'
        )->execute([
            json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ),
        ]);

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $this->service($db)->subsanateFromPersistedInvoice(
                $invoice['uuid_factura'],
                [
                    'reason' => 'DESGLOSE_REGISTRE',
                    'subsanation_kind' => 'SUBSANACION',
                    'request_id' => '33333333-3333-4333-8333-333333333333',
                ]
            ),
            409
        );
        Assert::same(
            1,
            (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn()
        );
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
            new FiscalMapper()
        );
    }

    private function officialPayload(string $key): array
    {
        return Fixtures::invoicePayload([
            'idempotency_key' => $key,
        ]);

    }
}
