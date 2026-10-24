<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Service\ManualInstallmentPaymentPayloadBuilder;
use Prisma\Sif\Service\ManualInstallmentPaymentService;
use Prisma\Sif\Service\ManualPaymentPayloadBuilder;
use Prisma\Sif\Service\ManualPaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class ManualInstallmentPaymentServiceTest
{
    public function testRegistersInstallmentsAgainstExistingInvoiceWithoutDuplicatingFiscalRecord(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $service = $this->service($db);

        $first = $service->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00',
            'movement_date' => '2026-06-12',
            'id_insc' => 10,
            'user' => 'adam',
            'reference' => 'BANK-PROOF-UC023-DIRECT-FIRST-40',
            'operation_id' => 'UC023-DIRECT-FIRST-40',
        ]);
        $repeat = $service->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00',
            'movement_date' => '2026-06-12',
            'id_insc' => 10,
            'user' => 'adam',
            'reference' => 'BANK-PROOF-UC023-DIRECT-FIRST-40',
            'operation_id' => 'UC023-DIRECT-FIRST-40',
        ]);
        $second = $service->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '80.00',
            'movement_date' => '2026-06-20',
            'id_insc' => 10,
            'user' => 'adam',
            'reference' => 'BANK-PROOF-UC023-DIRECT-SECOND-80',
            'operation_id' => 'UC023-DIRECT-SECOND-80',
        ]);

        Assert::same(true, $first['ok']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $repeat['idempotency_reused']);
        Assert::same($first['uuid_payment'], $repeat['uuid_payment']);
        Assert::same(true, $second['ok']);
        Assert::same(false, $second['idempotency_reused']);
        Assert::same($invoice['uuid_factura'], $first['uuid_factura']);
        Assert::same($invoice['num_visible'], $first['num_visible']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same('PAID', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());

        $keys = $db->query('SELECT IDEMPOTENCY_KEY FROM payment_transaction ORDER BY DATA_MOVIMENT')
            ->fetchAll(\PDO::FETCH_COLUMN);
        Assert::same('MANUAL|FRACCIO|EVENT:UC023-DIRECT-FIRST-40', $keys[0]);
        Assert::same('MANUAL|FRACCIO|EVENT:UC023-DIRECT-SECOND-80', $keys[1]);

        $allocationType = (string) $db->query('SELECT DISTINCT TIPUS_ASSIGNACIO FROM payment_allocation')->fetchColumn();
        Assert::same('INSTALLMENT_PAYMENT', $allocationType);
    }

    public function testLegacyProviderReferenceReplayPreservesOriginalPayment(): void
    {
        $db=TestDatabase::fresh();
        $invoice=IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['emesa_abans_cobrament'=>1]));
        $input=['amount'=>'40.00','movement_date'=>'2026-06-12','id_insc'=>10,'user'=>'adam'];
        $payload=(new ManualInstallmentPaymentPayloadBuilder())->forExistingInvoice($invoice['uuid_factura'],$input);
        $payload['provider_ref']='FRACCIO|ID_INSC:10|USUARI:adam';
        $old=RegisterPaymentTest::paymentServiceFor($db)->registerPayment($payload);
        $db->prepare('UPDATE payment_transaction SET PAYLOAD_HASH_VERSION=1,PAYLOAD_HASH=? WHERE UUID_PAYMENT=?')
            ->execute([hash('sha256',json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION)),$old['uuid_payment']]);
        $retry=$this->service($db)->registerByUuid($db,$invoice['uuid_factura'],$input);
        Assert::same($old['uuid_payment'],$retry['uuid_payment']);
        Assert::same(true,$retry['idempotency_reused']);
        Assert::same('REVIEW_REQUIRED', $retry['fund_attribution_status']);
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        // The historical generic receipt has no fund lot. Its read-only
        // replay must not manufacture one.
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        $input['amount']='41.00';$input['movement_date']='2026-06-20';
        $input['operation_id']='UC023-SECOND-AFTER-LEGACY';
        $input['reference']='BANK-PROOF-UC023-SECOND-AFTER-LEGACY';
        // A later legacy event never rewrites the first payment.
        $second=$this->service($db)->registerByUuid($db,$invoice['uuid_factura'],$input);
        Assert::notSame($old['uuid_payment'],$second['uuid_payment']);
        // Only the new receipt gets a canonical fund lot, in the same tx.
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
    }

    public function testRegistersTwoEqualInstallmentsWhenTheyHaveDifferentEventIdentifiers(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $service = $this->service($db);

        $first = $service->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00',
            'movement_date' => '2026-06-12',
            'id_insc' => 10,
            'user' => 'adam',
            'reference' => 'BANK-PROOF-BANK-20260612-A',
            'operation_id' => 'BANK-20260612-A',
        ]);
        $second = $service->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00',
            'movement_date' => '2026-06-12',
            'id_insc' => 10,
            'user' => 'adam',
            'reference' => 'BANK-PROOF-BANK-20260612-B',
            'operation_id' => 'BANK-20260612-B',
        ]);
        $repeat = $service->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00',
            'movement_date' => '2026-06-12',
            'id_insc' => 10,
            'user' => 'adam',
            'reference' => 'BANK-PROOF-BANK-20260612-A',
            'operation_id' => 'BANK-20260612-A',
        ]);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(false, $second['idempotency_reused']);
        Assert::same(true, $repeat['idempotency_reused']);
        Assert::same($first['uuid_payment'], $repeat['uuid_payment']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same('PARTIAL', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());

        $keys = $db->query('SELECT IDEMPOTENCY_KEY FROM payment_transaction ORDER BY IDEMPOTENCY_KEY')
            ->fetchAll(\PDO::FETCH_COLUMN);
        Assert::same('MANUAL|FRACCIO|EVENT:BANK-20260612-A', $keys[0]);
        Assert::same('MANUAL|FRACCIO|EVENT:BANK-20260612-B', $keys[1]);
    }

    public function testRegistersInstallmentByVisibleInvoiceNumber(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'MANUAL|FRACCIO|NUM_VISIBLE',
                'emesa_abans_cobrament' => 1,
            ])
        );

        $result = $this->service($db)->registerByNumVisible($db, $invoice['num_visible'], [
            'amount' => '60.00',
            'movement_date' => '2026-06-12',
            'id_insc' => 10,
            'user' => 'pablo',
            'reference' => 'BANK-PROOF-UC023-NUM-VISIBLE-60',
            'operation_id' => 'UC023-NUM-VISIBLE-60',
        ]);

        Assert::same(true, $result['ok']);
        Assert::same($invoice['uuid_factura'], $result['uuid_factura']);
        Assert::same($invoice['num_visible'], $result['num_visible']);
        Assert::same('PARTIAL', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
    }

    public function testRejectsInstallmentForInscriptionOutsideInvoiceCoverage(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );

        Assert::throws(SifException::class, function () use ($db, $invoice): void {
            $this->service($db)->registerByUuid($db, $invoice['uuid_factura'], [
                'amount' => '40.00',
                'movement_date' => '2026-06-12',
                'id_insc' => 999,
                'user' => 'adam',
                'reference' => 'BANK-PROOF-BANK-WRONG-INSCRIPTION',
                'operation_id' => 'BANK-WRONG-INSCRIPTION',
            ]);
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same('PENDING', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
    }

    public function testRejectsInstallmentAbovePendingInvoiceBalance(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $service = $this->service($db);

        $service->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '100.00',
            'movement_date' => '2026-06-12',
            'id_insc' => 10,
            'user' => 'adam',
            'reference' => 'BANK-PROOF-BANK-PARTIAL-100',
            'operation_id' => 'BANK-PARTIAL-100',
        ]);

        Assert::throws(SifException::class, function () use ($service, $db, $invoice): void {
            $service->registerByUuid($db, $invoice['uuid_factura'], [
                'amount' => '30.00',
                'movement_date' => '2026-06-13',
                'id_insc' => 10,
                'user' => 'adam',
                'reference' => 'BANK-PROOF-BANK-OVERPAY-30',
                'operation_id' => 'BANK-OVERPAY-30',
            ]);
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same('PARTIAL', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
    }

    public function testReconcilesExistingTransferInsteadOfCreatingSecondManualCharge(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );

        // Cross-channel reuse preserves the original installment semantics;
        // an ordinary INVOICE_PAYMENT is not silently relabelled.
        $existing = RegisterPaymentTest::paymentServiceFor($db)->registerPayment([
            'idempotency_key' => 'TRANSFER|UC023|001',
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => '40.00',
            'movement_date' => '2026-06-12',
            'reference' => 'TRF-UC023-001',
            'bank' => 'CAIXA',
            'inscription_id' => 10,
            'allocations' => [[
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => '40.00',
                'allocation_type' => 'INSTALLMENT_PAYMENT',
            ]],
        ]);

        $result = $this->service($db)->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00',
            'movement_date' => '2026-06-12',
            'id_insc' => 10,
            'user' => 'adam',
            'reference' => 'TRF-UC023-001',
            'operation_id' => 'MANUAL-UC023-001',
        ]);

        Assert::same(true, $result['idempotency_reused']);
        Assert::same(true, $result['reconciled_existing']);
        Assert::same('REVIEW_REQUIRED', $result['fund_attribution_status']);
        Assert::same($existing['uuid_payment'], $result['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
    }

    public function testRejectsCrossChannelReferenceWhenAmountDiffers(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );

        $transfer = new ManualPaymentService(
            new ManualPaymentInvoiceRepository(),
            new ManualPaymentPayloadBuilder(),
            RegisterPaymentTest::paymentServiceFor($db)
        );

        $transfer->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00',
            'movement_date' => '2026-06-12',
            'reference' => 'TRF-UC023-CONFLICT',
            'bank' => 'CAIXA',
        ]);

        Assert::throws(SifException::class, function () use ($db, $invoice): void {
            $this->service($db)->registerByUuid($db, $invoice['uuid_factura'], [
                'amount' => '30.00',
                'movement_date' => '2026-06-12',
                'id_insc' => 10,
                'user' => 'adam',
                'reference' => 'TRF-UC023-CONFLICT',
                'operation_id' => 'MANUAL-UC023-CONFLICT',
            ]);
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
    }

    public function testReconcilesExistingRedsysLikeDsOrderInsteadOfCreatingSecondCharge(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );

        $paymentService = RegisterPaymentTest::paymentServiceFor($db);
        $existing = $paymentService->registerPayment([
            'idempotency_key' => 'REDSYS|ORDER:123456789012',
            'movement_type' => 'CHARGE',
            'method' => 'REDSYS',
            'source_channel' => 'REDSYS',
            'amount' => '40.00',
            'movement_date' => '2026-06-12',
            'ds_order' => '123456789012',
            'inscription_id' => 10,
            'allocations' => [[
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => '40.00',
                'allocation_type' => 'INSTALLMENT_PAYMENT',
            ]],
        ]);

        $result = $this->service($db)->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00',
            'movement_date' => '2026-06-12',
            'id_insc' => 10,
            'user' => 'adam',
            'ds_order' => '123456789012',
            'operation_id' => 'MANUAL-UC023-REDSYS',
        ]);

        Assert::same(true, $result['idempotency_reused']);
        Assert::same(true, $result['reconciled_existing']);
        Assert::same('REVIEW_REQUIRED', $result['fund_attribution_status']);
        Assert::same($existing['uuid_payment'], $result['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
    }

    public function testRejectsOrdinaryReceiptRelabellingWithoutDuplicatingPayment(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $transfer = new ManualPaymentService(
            new ManualPaymentInvoiceRepository(), new ManualPaymentPayloadBuilder(),
            RegisterPaymentTest::paymentServiceFor($db)
        );
        $existing = $transfer->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00', 'movement_date' => '2026-06-12',
            'reference' => 'TRF-UC023-ORDINARY', 'bank' => 'CAIXA',
        ]);
        Assert::throws(SifException::class, function () use ($db, $invoice): void {
            $this->service($db)->registerByUuid($db, $invoice['uuid_factura'], [
                'amount' => '40.00', 'movement_date' => '2026-06-12', 'id_insc' => 10,
                'user' => 'adam', 'reference' => 'TRF-UC023-ORDINARY', 'operation_id' => 'ORDINARY-REUSE',
            ]);
        }, 409);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same($existing['uuid_payment'], $db->query('SELECT UUID_PAYMENT FROM payment_transaction')->fetchColumn());
        Assert::same('INVOICE_PAYMENT', $db->query('SELECT TIPUS_ASSIGNACIO FROM payment_allocation')->fetchColumn());
    }

    public function testRejectsUnknownInvoiceBeforeRegisteringInstallment(): void
    {
        $db = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service($db)->registerByUuid($db, 'missing-invoice', [
                'amount' => '40.00',
                'movement_date' => '2026-06-12',
                'id_insc' => 10,
                'user' => 'adam',
            ]);
        }, 422);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
    }


    public function testNewInstallmentRejectsCancelledInvoiceWithNoPaymentWrites(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $db->prepare("UPDATE factura SET ESTAT_FACTURA = 'CANCELLED' WHERE UUID_FACTURA = ?")
            ->execute([$invoice['uuid_factura']]);

        Assert::throws(SifException::class, function () use ($db, $invoice): void {
            $this->service($db)->registerByUuid($db, $invoice['uuid_factura'], [
                'amount' => '40.00',
                'movement_date' => '2026-06-12',
                'id_insc' => 10,
                'user' => 'adam',
                'reference' => 'BANK-PROOF-UC023-CANCELLED-NEW',
                'operation_id' => 'UC023-CANCELLED-NEW',
            ]);
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same('PENDING', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
    }

    public function testNewInstallmentRejectsLinkedRectificationEvenIfStatusIsIssued(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        // Synthetic corrupt fiscal family: this isolated fixture records a
        // rectification link without updating the original invoice's status.
        // The new installment must fail closed regardless of that status.
        $db->prepare(
            'INSERT INTO factura_rectificacio
                (UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA, MOTIU, MODE_RECTIFICACIO)
             VALUES (?, ?, ?, ?)'
        )->execute([
            $invoice['uuid_factura'], $invoice['uuid_factura'],
            'UC023-TEST', 'DIFERENCIAS',
        ]);

        Assert::throws(SifException::class, function () use ($db, $invoice): void {
            $this->service($db)->registerByUuid($db, $invoice['uuid_factura'], [
                'amount' => '40.00',
                'movement_date' => '2026-06-12',
                'id_insc' => 10,
                'user' => 'adam',
                'reference' => 'BANK-PROOF-UC023-RECTIFIED-NEW',
                'operation_id' => 'UC023-RECTIFIED-NEW',
            ]);
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
    }

    public function testHistoricalConfirmedInstallmentReplayAfterCancellationIsReadOnly(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $input = [
            'amount' => '40.00', 'movement_date' => '2026-06-12',
            'id_insc' => 10, 'user' => 'adam', 'reference' => 'BANK-PROOF-UC023-REPLAY-BEFORE-CANCELLATION', 'operation_id' => 'UC023-REPLAY-BEFORE-CANCELLATION',
        ];
        $service = $this->service($db);
        $confirmed = $service->registerByUuid($db, $invoice['uuid_factura'], $input);
        $db->prepare("UPDATE factura SET ESTAT_FACTURA = 'CANCELLED' WHERE UUID_FACTURA = ?")
            ->execute([$invoice['uuid_factura']]);
        $reused = $service->registerByUuid($db, $invoice['uuid_factura'], $input);

        Assert::same(true, $reused['idempotency_reused']);
        Assert::same($confirmed['uuid_payment'], $reused['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
    }


    public function testNewLegacyInstallmentRollsBackWhenInvoiceLineCannotBeAttributed(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        // Invoice-level origin remains eligible; line-level provenance is
        // corrupted only in this synthetic database to force a callback
        // failure after the CHARGE insert and prove a total rollback.
        $db->prepare(
            "UPDATE factura_linia SET SOURCE_TYPE = 'LEGACY', SOURCE_ID = NULL
             WHERE UUID_FACTURA = ?"
        )->execute([$invoice['uuid_factura']]);
        $db->prepare(
            'UPDATE fact_rels SET ID_FACTURA_LINIA = NULL WHERE UUID_FACTURA = ?'
        )->execute([$invoice['uuid_factura']]);

        Assert::throws(SifException::class, function () use ($db, $invoice): void {
            $this->service($db)->registerByUuid($db, $invoice['uuid_factura'], [
                'amount' => '40.00', 'movement_date' => '2026-06-12',
                'id_insc' => 10, 'user' => 'adam',
                'reference' => 'BANK-PROOF-UC023-LEGACY-NO-LINE-ROLLBACK',
                'operation_id' => 'UC023-LEGACY-NO-LINE-ROLLBACK',
            ]);
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
    }


    public function testRejectsNewDirectLegacyKeyWithoutImmutableEventIdentity(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        Assert::throws(SifException::class, function () use ($db, $invoice): void {
            $this->service($db)->registerByUuid($db, $invoice['uuid_factura'], [
                'amount' => '40.00', 'movement_date' => '2026-06-12',
                'id_insc' => 10, 'user' => 'adam',
                'reference' => 'BANK-REFERENCE-IS-NOT-COMMAND-IDENTITY',
            ]);
        }, 422);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
    }


    public function testNewDirectManualChargeNeedsIndependentExternalReference(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        Assert::throws(SifException::class, function () use ($db, $invoice): void {
            $this->service($db)->registerByUuid($db, $invoice['uuid_factura'], [
                'amount' => '40.00', 'movement_date' => '2026-06-12',
                'id_insc' => 10, 'user' => 'adam',
                'operation_id' => 'UC023-NO-REAL-RECEIPT',
                // Only the synthetic FRACCIO provider_ref would exist.
            ]);
        }, 422);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
    }

    public function testNewDirectManualChargeCannotInventRedsysOrder(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        Assert::throws(SifException::class, function () use ($db, $invoice): void {
            $this->service($db)->registerByUuid($db, $invoice['uuid_factura'], [
                'amount' => '40.00', 'movement_date' => '2026-06-12',
                'id_insc' => 10, 'user' => 'adam',
                'operation_id' => 'UC023-SPOOF-DS-ORDER',
                'reference' => 'BANK-PROOF-UC023-SPOOF-DS-ORDER',
                'ds_order' => '123456789012',
            ]);
        }, 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
    }


    public function testSameExternalReceiptWithDistinctOperationIdCannotCreateSecondCharge(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $service = $this->service($db);
        $first = $service->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00', 'movement_date' => '2026-06-12',
            'id_insc' => 10, 'user' => 'adam',
            'operation_id' => 'UC023-EVENT-A', 'reference' => 'BANK-ONE-REAL-RECEIPT',
        ]);
        $second = $service->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00', 'movement_date' => '2026-06-12',
            'id_insc' => 10, 'user' => 'adam',
            'operation_id' => 'UC023-EVENT-B', 'reference' => 'BANK-ONE-REAL-RECEIPT',
        ]);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
    }

    public function testSameDirectOperationCannotRewriteExternalReference(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $input = [
            'amount' => '40.00', 'movement_date' => '2026-06-12',
            'id_insc' => 10, 'user' => 'adam',
            'operation_id' => 'UC023-IMMUTABLE-REF', 'reference' => 'BANK-REFERENCE-ORIGINAL',
        ];
        $service = $this->service($db);
        $first = $service->registerByUuid($db, $invoice['uuid_factura'], $input);
        $input['reference'] = 'BANK-REFERENCE-CHANGED';
        Assert::throws(SifException::class, static fn () =>
            $service->registerByUuid($db, $invoice['uuid_factura'], $input), 409
        );
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same($first['uuid_payment'],
            (string) $db->query('SELECT UUID_PAYMENT FROM payment_transaction')->fetchColumn());
    }

    private function service(\PDO $db): ManualInstallmentPaymentService
    {
        return new ManualInstallmentPaymentService(
            new ManualPaymentInvoiceRepository(),
            new ManualInstallmentPaymentPayloadBuilder(),
            RegisterPaymentTest::paymentServiceFor($db)
        );
    }
}
