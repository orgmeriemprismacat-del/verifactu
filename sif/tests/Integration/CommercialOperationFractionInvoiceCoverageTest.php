<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationLineRepository;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class CommercialOperationFractionInvoiceCoverageTest
{
    public function testOneNinetyEuroCommercialLineCanMaterializeFiftyPlusFortyButNeverMore(): void
    {
        $db = TestDatabase::fresh();
        [$operationUuid, $operationLineUuid] = $this->commercialLine($db);
        $invoices = $this->invoiceService($db);

        $first = $invoices->issueInvoice(
            $this->payload($operationUuid, $operationLineUuid, '50.00', 'FIRST-50')
        );
        $second = $invoices->issueInvoice(
            $this->payload($operationUuid, $operationLineUuid, '40.00', 'SECOND-40')
        );

        Assert::notSame($first['uuid_factura'], $second['uuid_factura']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        $stmt = $db->prepare(
            'SELECT COALESCE(SUM(LINKED_AMOUNT), 0)
             FROM operation_line_invoice_link WHERE UUID_LINE = ?'
        );
        $stmt->execute([$operationLineUuid]);
        Assert::same('90.00', (string) $stmt->fetchColumn());

        Assert::throws(
            SifException::class,
            fn () => $invoices->issueInvoice(
                $this->payload($operationUuid, $operationLineUuid, '1.00', 'INVALID-OVERLAP')
            ),
            409
        );
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());
    }

    private function commercialLine(\PDO $db): array
    {
        $uuid = new UuidGenerator();
        $operation = $uuid->generate();
        $line = $uuid->generate();

        (new CommercialOperationRepository())->insert($db, [
            'uuid_operation' => $operation,
            'idempotency_key' => 'TEST|COURSE|COMMERCIAL|90',
            'operation_type' => 'ENROLLMENT',
            'source_channel' => 'WEB',
            'source_type' => 'CURS',
            'source_id' => '410',
            'product_type' => 'CURS',
            'product_code' => 'TEST-410',
            'product_edition' => '2026/10',
            'classification' => 'BILLABLE',
            'classification_reason' => 'TEST_CONFIRMED_PRICE',
            'status' => 'READY_FOR_PAYMENT',
            'currency' => 'EUR',
            'gross_amount' => '90.00',
            'discount_amount' => '0.00',
            'net_amount' => '90.00',
            'price_snapshot_json' => '{}',
            'capacity_snapshot_json' => null,
            'tax_snapshot_json' => '{"regime":"EXEMPT"}',
            'expires_at' => null,
            'created_by' => 'test-suite',
        ]);
        (new CommercialOperationLineRepository())->insert($db, [
            'uuid_line' => $line,
            'uuid_operation' => $operation,
            'parent_uuid_line' => null,
            'line_type' => 'PRODUCT',
            'order' => 1,
            'product_type' => 'CURS',
            'product_code' => 'TEST-410',
            'product_edition' => '2026/10',
            'participant_party_key' => null,
            'description' => 'Curs de prova',
            'quantity' => '1.00',
            'unit_price' => '90.00',
            'gross_amount' => '90.00',
            'discount_amount' => '0.00',
            'net_amount' => '90.00',
            'tax_regime' => 'EXEMPT',
            'tax_rate' => '0.00',
            'tax_amount' => '0.00',
            'exemption_reason' => 'E1',
            'price_rule_version' => 'TEST',
            'snapshot_json' => '{}',
            'status' => 'READY_FOR_PAYMENT',
        ]);
        return [$operation, $line];
    }

    private function invoiceService(\PDO $db): InvoiceService
    {
        return new InvoiceService(
            new TransactionRunner($db),
            new InvoicePayloadValidator(),
            new FiscalSequenceRepository(),
            new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
            new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
        );
    }

    private function payload(
        string $operationUuid,
        string $operationLineUuid,
        string $amount,
        string $receiptIdentity
    ): array {
        return Fixtures::invoicePayload([
            'idempotency_key' => 'SIF|TEST|INSTALLMENT|' . $receiptIdentity,
            'uuid_operation' => $operationUuid,
            'totals' => [
                'import_base' => $amount,
                'taxable_base' => $amount,
                'total' => $amount,
            ],
            'lines' => [[
                'unit_price' => $amount,
                'base' => $amount,
                'import_base' => $amount,
                'taxable_base' => $amount,
                'total' => $amount,
                'source_id' => 410,
                'uuid_operation_line' => $operationLineUuid,
            ]],
            'relations' => [['source_id' => 410]],
        ]);
    }
}
