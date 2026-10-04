<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\InvoiceBeforePaymentService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class InvoiceBeforePaymentPaymentLifecycleTest
{
    public function testPartialAndFinalPaymentStayOnSameInvoiceWithoutSecondFiscalAlta(): void
    {
        $db = TestDatabase::fresh();

        $invoiceService = new InvoiceBeforePaymentService(
            new InvoiceBeforePaymentPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        );

        $invoice = $invoiceService->issueBeforePayment(Fixtures::invoicePayload([
            'idempotency_key' => 'INTRANET|FACTURA_ABANS_COBRAR|REF:PAY-LIFECYCLE-1',
            'source_channel' => 'INTRANET',
            'created_by' => 'gestio-test',
        ]));

        $uuid = (string) $invoice['uuid_factura'];

        Assert::same('PENDING', (string) $db->query(
            'SELECT ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA = ' . $db->quote($uuid)
        )->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());

        $payments = $this->paymentService($db);

        $first = $payments->registerPayment($this->paymentPayload(
            $uuid,
            'TRANSFERENCIA|UC004|PARTIAL|REF:PAY-LIFECYCLE-1-A',
            '40.00',
            'PAY-LIFECYCLE-1-A'
        ));

        Assert::same(false, $first['idempotency_reused']);
        Assert::same('PARTIAL', (string) $db->query(
            'SELECT ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA = ' . $db->quote($uuid)
        )->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());

        $second = $payments->registerPayment($this->paymentPayload(
            $uuid,
            'TRANSFERENCIA|UC004|FINAL|REF:PAY-LIFECYCLE-1-B',
            '80.00',
            'PAY-LIFECYCLE-1-B'
        ));
        $secondRetry = $payments->registerPayment($this->paymentPayload(
            $uuid,
            'TRANSFERENCIA|UC004|FINAL|REF:PAY-LIFECYCLE-1-B',
            '80.00',
            'PAY-LIFECYCLE-1-B'
        ));

        Assert::same(false, $second['idempotency_reused']);
        Assert::same(true, $secondRetry['idempotency_reused']);
        Assert::same($second['uuid_payment'], $secondRetry['uuid_payment']);
        Assert::same('PAID', (string) $db->query(
            'SELECT ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA = ' . $db->quote($uuid)
        )->fetchColumn());

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM invoice_before_payment_coverage')->fetchColumn());

        $allocatedInvoiceUuids = $db->query(
            'SELECT COUNT(DISTINCT UUID_FACTURA) FROM payment_allocation'
        )->fetchColumn();
        Assert::same(1, (int) $allocatedInvoiceUuids);
    }

    private function paymentService(\PDO $db): PaymentService
    {
        return new PaymentService(
            new TransactionRunner($db),
            new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
        );
    }

    private function paymentPayload(
        string $uuidFactura,
        string $idempotencyKey,
        string $amount,
        string $reference
    ): array {
        return [
            'idempotency_key' => $idempotencyKey,
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => $amount,
            'movement_date' => '2026-10-04 06:30:00',
            'reference' => $reference,
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $amount,
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ];
    }
}
