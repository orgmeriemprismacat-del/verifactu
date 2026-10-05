<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Service\ClaimPaymentPayloadBuilder;
use Prisma\Sif\Service\ClaimPaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class ClaimPaymentServiceTest
{
    public function testRegistersClaimPaymentAgainstExistingInvoiceWithoutFiscalIssue(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $service = $this->service($db);
        $input = [
            'amount' => '120.00',
            'movement_date' => '2026-06-13 12:00:00',
            'claim_reference' => 'REC-2026-010',
            'bank' => 'CAIXA',
            'created_by' => 'admin-cobraments',
            'notes' => 'Cobrament despres de reclamacio',
        ];

        $first = $service->registerByUuid($db, $invoice['uuid_factura'], $input);
        $second = $service->registerByUuid($db, $invoice['uuid_factura'], $input);

        Assert::same(true, $first['ok']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same($invoice['uuid_factura'], $first['uuid_factura']);
        Assert::same($invoice['num_visible'], $first['num_visible']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same('PAID', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());

        $payment = $db->query('SELECT IDEMPOTENCY_KEY, METODE, SOURCE_CHANNEL, IMPORT, REFERENCIA_BANCARIA FROM payment_transaction')
            ->fetch(\PDO::FETCH_ASSOC);
        $allocationType = (string) $db->query('SELECT TIPUS_ASSIGNACIO FROM payment_allocation')->fetchColumn();

        Assert::same('CLAIM|REF:REC-2026-010', $payment['IDEMPOTENCY_KEY']);
        Assert::same('TRANSFERENCIA', $payment['METODE']);
        Assert::same('INTRANET', $payment['SOURCE_CHANNEL']);
        Assert::same('120.00', $payment['IMPORT']);
        Assert::same('REC-2026-010', $payment['REFERENCIA_BANCARIA']);
        Assert::same('CLAIM_PAYMENT', $allocationType);
    }

    public function testRegistersClaimPaymentByVisibleInvoiceNumber(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'MANUAL|FACTURA_ABANS_COBRAMENT|CLAIM',
                'emesa_abans_cobrament' => 1,
            ])
        );

        $result = $this->service($db)->registerByNumVisible($db, $invoice['num_visible'], [
            'amount' => '60.00',
            'movement_date' => '2026-06-13',
            'created_by' => 'admin-cobraments',
        ]);

        Assert::same(true, $result['ok']);
        Assert::same($invoice['uuid_factura'], $result['uuid_factura']);
        Assert::same($invoice['num_visible'], $result['num_visible']);
        Assert::same('PARTIAL', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());

        $paymentKey = (string) $db->query('SELECT IDEMPOTENCY_KEY FROM payment_transaction')->fetchColumn();
        Assert::same(
            'CLAIM|FACT:' . $invoice['num_visible'] . '|DATA:2026-06-13|IMPORT:60.00|USUARI:admin-cobraments',
            $paymentKey
        );
    }

    public function testRejectsUnknownInvoiceBeforeRegisteringClaimPayment(): void
    {
        $db = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service($db)->registerByUuid($db, 'missing-invoice', [
                'amount' => '120.00',
                'movement_date' => '2026-06-13',
                'claim_reference' => 'REC-MISSING',
            ]);
        }, 422);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
    }

    public function testSameExternalReceiptIsReusedAcrossDifferentOperators(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC024|ACTOR_INDEPENDENT|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = $this->service($db);

        $base = [
            'amount' => '40.00',
            'movement_date' => '2026-10-04 06:55:00',
            'external_receipt_type' => 'BANK_REFERENCE',
            'external_receipt_id' => 'BANK-ACTOR-RETRY',
            'idpag' => 123,
        ];

        $first = $service->registerByUuid(
            $db,
            $invoice['uuid_factura'],
            $base + ['created_by' => 'operador-a']
        );
        $second = $service->registerByUuid(
            $db,
            $invoice['uuid_factura'],
            $base + ['created_by' => 'operador-b']
        );

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(
            1,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
    }

    public function testDistinctExternalReceiptsAllowMultiplePartialPaymentsForSameClaimCase(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC024|MULTI_RECEIPT|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = $this->service($db);

        $first = $service->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00',
            'movement_date' => '2026-10-04 02:20:00',
            'claim_reference' => 'CLAIM-7',
            'external_receipt_id' => 'BAN-101',
            'created_by' => 'admin-cobraments',
        ]);
        $second = $service->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '30.00',
            'movement_date' => '2026-10-04 02:25:00',
            'claim_reference' => 'CLAIM-7',
            'external_receipt_id' => 'BAN-205',
            'created_by' => 'admin-cobraments',
        ]);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(false, $second['idempotency_reused']);
        Assert::same('CLAIM|RECEIPT:BAN-101', $first['payment_idempotency_key']);
        Assert::same('CLAIM|RECEIPT:BAN-205', $second['payment_idempotency_key']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same('PARTIAL', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());

        $references = $db->query(
            'SELECT REFERENCIA_BANCARIA FROM payment_transaction ORDER BY DATA_MOVIMENT'
        )->fetchAll(\PDO::FETCH_COLUMN);
        Assert::same(['BAN-101', 'BAN-205'], $references);
    }

    public function testRejectsSecondDistinctPaymentWhenClaimReferenceIsReused(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC024|SECOND_PARTIAL|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = $this->service($db);

        $service->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00',
            'movement_date' => '2026-10-03 10:00:00',
            'claim_reference' => 'CLAIM-7',
            'created_by' => 'admin-cobraments',
        ]);

        Assert::throws(SifException::class, function () use ($db, $invoice, $service): void {
            $service->registerByUuid($db, $invoice['uuid_factura'], [
                'amount' => '30.00',
                'movement_date' => '2026-10-03 11:00:00',
                'claim_reference' => 'CLAIM-7',
                'created_by' => 'admin-cobraments',
            ]);
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same('PARTIAL', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
    }

    public function testRejectsSameClaimReferenceWhenItTargetsAnotherInvoice(): void
    {
        $db = TestDatabase::fresh();
        $invoiceService = IssueInvoiceTest::serviceFor($db);
        $invoiceA = $invoiceService->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC024|CLAIM_REF|INVOICE_A',
            'emesa_abans_cobrament' => 1,
        ]));
        $invoiceB = $invoiceService->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC024|CLAIM_REF|INVOICE_B',
            'emesa_abans_cobrament' => 1,
        ]));
        $service = $this->service($db);

        $service->registerByUuid($db, $invoiceA['uuid_factura'], [
            'amount' => '30.00',
            'movement_date' => '2026-10-03 10:00:00',
            'claim_reference' => 'CLAIM-SHARED',
            'created_by' => 'admin-cobraments',
        ]);

        Assert::throws(SifException::class, function () use ($db, $invoiceB, $service): void {
            $service->registerByUuid($db, $invoiceB['uuid_factura'], [
                'amount' => '30.00',
                'movement_date' => '2026-10-03 10:00:00',
                'claim_reference' => 'CLAIM-SHARED',
                'created_by' => 'admin-cobraments',
            ]);
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
    }

    public function testRegistersClaimPaymentInsideOuterTransactionAndExposesAuditKey(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC024|OUTER_TX|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );

        $db->beginTransaction();
        $result = $this->service($db)->registerByUuidInTransaction(
            $db,
            $invoice['uuid_factura'],
            [
                'amount' => '30.00',
                'movement_date' => '2026-10-04 02:00:00',
                'claim_reference' => 'CLAIM-OUTER-TX',
                'created_by' => 'gestio-test',
            ]
        );

        Assert::same('CLAIM|REF:CLAIM-OUTER-TX', $result['payment_idempotency_key']);
        Assert::same(true, $db->inTransaction());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());

        $db->rollBack();

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    private function service(\PDO $db): ClaimPaymentService
    {
        return new ClaimPaymentService(
            new ManualPaymentInvoiceRepository(),
            new ClaimPaymentPayloadBuilder(),
            RegisterPaymentTest::paymentServiceFor($db)
        );
    }
}
