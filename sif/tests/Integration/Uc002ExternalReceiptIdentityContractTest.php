<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * Regression contract for receipts used by more than one UC.
 * Requires isolated SIF_ENV=test MySQL. Never run on production data.
 */
final class Uc002ExternalReceiptIdentityContractTest
{
    public function testProviderReferenceAloneReusesTheExistingPartialCharge(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|PROVIDER-ONLY|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $invoiceId = (string) $invoice['uuid_factura'];

        $first = $service->registerPayment(
            $this->payload($invoiceId, 'UC002|PROVIDER-ONLY|FIRST', [
                'provider_ref' => 'PSP-UC002-RECEIPT-001',
            ])
        );
        $second = $service->registerPayment(
            $this->payload($invoiceId, 'UC002|PROVIDER-ONLY|RETRY', [
                'provider_ref' => 'PSP-UC002-RECEIPT-001',
            ])
        );

        Assert::same(true, $first['ok']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(true, $second['reconciled_existing']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(
            'PROVIDER_REF|PSP-UC002-RECEIPT-001',
            (string) $db->query('SELECT RECEIPT_KEY FROM payment_external_receipt_claim')->fetchColumn()
        );
        Assert::same('PARTIAL', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
    }

    public function testBankReceiptUsesCanonicalKeyAndRecognizesHistoricalAlias(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|BANK-ALIAS|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $invoiceId = (string) $invoice['uuid_factura'];

        $first = $service->registerPayment(
            $this->payload($invoiceId, 'UC002|BANK-ALIAS|FIRST', [
                'reference' => 'UC002-BANK-REF-01',
                'bank' => 'Banc Prova',
            ])
        );
        Assert::same(
            'BANK_REFERENCE|UC002-BANK-REF-01',
            (string) $db->query('SELECT RECEIPT_KEY FROM payment_external_receipt_claim')->fetchColumn()
        );

        // Simulate an existing legacy claim: lookup must honor it, not rewrite history.
        $db->prepare(
            'UPDATE payment_external_receipt_claim
             SET RECEIPT_KEY = ?
             WHERE UUID_PAYMENT = ?'
        )->execute(['BANK_REF|UC002-BANK-REF-01', $first['uuid_payment']]);

        $retry = $service->registerPayment(
            $this->payload($invoiceId, 'UC002|BANK-ALIAS|RETRY', [
                'reference' => 'UC002-BANK-REF-01',
                'bank' => 'Banc Prova',
            ])
        );

        Assert::same($first['uuid_payment'], $retry['uuid_payment']);
        Assert::same(true, $retry['idempotency_reused']);
        Assert::same(true, $retry['reconciled_existing']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
    }

    public function testManualBankReceiptCannotReplayWithDifferentBankOrMethod(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|BANK-SOURCE|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $id = (string) $invoice['uuid_factura'];
        $first = $service->registerPayment($this->payload($id, 'UC002|BANK-SOURCE|FIRST', [
            'method' => 'TRANSFERENCIA', 'reference' => 'SOURCE-REF-001',
            'bank' => 'Banc A',
        ]));
        Assert::same(false, $first['idempotency_reused']);

        Assert::throws(SifException::class, fn () => $service->registerPayment(
            $this->payload($id, 'UC002|BANK-SOURCE|SECOND', [
                'method' => 'TRANSFERENCIA', 'reference' => 'SOURCE-REF-001',
                'bank' => 'Banc B',
            ])
        ), 409);
        Assert::throws(SifException::class, fn () => $service->registerPayment(
            $this->payload($id, 'UC002|BANK-SOURCE|THIRD', [
                'method' => 'MANUAL', 'reference' => 'SOURCE-REF-001',
                'bank' => 'Banc A',
            ])
        ), 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
    }

    public function testProviderOnlyManualReceiptMayAddVerifiedBankAlias(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|PROVIDER-ALIAS|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $id = (string) $invoice['uuid_factura'];
        $first = $service->registerPayment($this->payload($id, 'UC002|PROVIDER-ALIAS|FIRST', [
            'provider_ref' => 'PSP-UC002-ALIAS-01',
        ]));
        $replay = $service->registerPayment($this->payload($id, 'UC002|PROVIDER-ALIAS|REPLAY', [
            'provider_ref' => 'PSP-UC002-ALIAS-01',
            'reference' => 'BANK-ALIAS-01',
        ]));
        Assert::same(true, $replay['idempotency_reused']);
        Assert::same($first['uuid_payment'], $replay['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());

        // A verified first bank alias is legitimate; a second different one
        // cannot become a new identity of the same immutable PSP receipt.
        $same = $service->registerPayment($this->payload(
            $id, 'UC002|PROVIDER-ALIAS|REPLAY-SAME', [
                'provider_ref' => 'PSP-UC002-ALIAS-01',
                'reference' => 'BANK-ALIAS-01',
            ]
        ));
        Assert::same(true, $same['idempotency_reused']);
        Assert::same($first['uuid_payment'], $same['uuid_payment']);
        Assert::throws(SifException::class, fn () => $service->registerPayment(
            $this->payload($id, 'UC002|PROVIDER-ALIAS|REPLAY-FOREIGN', [
                'provider_ref' => 'PSP-UC002-ALIAS-01',
                'reference' => 'BANK-ALIAS-02',
            ])
        ), 409);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
    }

    private function payload(string $invoiceId, string $key, array $extra): array
    {
        return array_merge([
            'idempotency_key' => $key,
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'amount' => '60.00',
            'movement_date' => '2026-06-02 10:00:00',
            'allocations' => [[
                'uuid_factura' => $invoiceId,
                'amount' => '60.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ], $extra);
    }
}
