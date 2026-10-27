<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class PaymentSingleRecipientTest
{
    public function testDifferentRecipientsAreRejectedBeforeAnyPaymentWrite(): void
    {
        $db = TestDatabase::fresh();
        $ids = $this->invoices($db, true);
        $payload = $this->payload($ids);
        $called = false;
        $db->beginTransaction();
        Assert::throws(SifException::class, function () use ($db, $payload, &$called): void {
            RegisterPaymentTest::paymentServiceFor($db)->registerPaymentInTransaction(
                $db, $payload, function () use (&$called): void { $called = true; }
            );
        }, 409);
        // Even an owner that catches the error and commits cannot preserve a
        // CHARGE, alias, allocation or success callback from this attempt.
        $db->commit();
        Assert::same(false, $called);
        $this->assertEmptyPaymentGraph($db);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testDirectRepositoryCannotBypassRecipientRule(): void
    {
        $db = TestDatabase::fresh();
        $ids = $this->invoices($db, true);
        $db->beginTransaction();
        Assert::throws(SifException::class, fn() => (new PaymentRepository(
            new UuidGenerator(), new PaymentStatusCalculator()
        ))->createPayment($db, $this->payload($ids)), 409);
        $db->commit();
        $this->assertEmptyPaymentGraph($db);
    }

    public function testOneRecipientCanPaySeveralInvoicesAndReplay(): void
    {
        $db = TestDatabase::fresh();
        $ids = $this->invoices($db, false);
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $payload = $this->payload($ids);
        $first = $service->registerPayment($payload);
        $replay = $service->registerPayment($payload);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $replay['idempotency_reused']);
        Assert::same($first['uuid_payment'], $replay['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(2, (int) $db->query("SELECT COUNT(*) FROM factura WHERE ESTAT_COBRAMENT='PARTIAL'")->fetchColumn());
    }

    public function testDifferentRecipientsCanUseSeparatePaymentsWithinOneIdpag(): void
    {
        $db = TestDatabase::fresh();
        $ids = $this->invoices($db, true);
        $service = RegisterPaymentTest::paymentServiceFor($db);
        foreach ($ids as $index => $uuid) {
            $payload = $this->payload([$uuid]);
            $payload['idempotency_key'] .= '|' . $index;
            $payload['provider_ref'] .= '|' . $index;
            $service->registerPayment($payload);
        }
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(DISTINCT IDPAG) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
    }

    public function testLegacyMixedReceiptCannotReplayOrAcquireNewAliases(): void
    {
        $db = TestDatabase::fresh();
        $ids = $this->invoices($db, true);
        $payload = $this->payload($ids);
        $uuid = (new UuidGenerator())->generate();
        // Synthetic historical row deliberately bypasses today's writer.
        $db->prepare("INSERT INTO payment_transaction
            (UUID_PAYMENT,IDEMPOTENCY_KEY,TIPUS_MOVIMENT,METODE,SOURCE_CHANNEL,IMPORT,
             DATA_MOVIMENT,PROVIDER_REF,IDPAG,PAYLOAD_HASH,PAYLOAD_HASH_VERSION,ESTAT)
             VALUES (?,?,'CHARGE','MANUAL','INTRANET','2.00','2026-10-01',?,71,?,2,'CONFIRMED')")
            ->execute([$uuid, $payload['idempotency_key'], $payload['provider_ref'],
                (new PayloadIdempotencyValidator())->calculateHash($payload)]);
        foreach ($ids as $id) {
            $db->prepare("INSERT INTO payment_allocation
                (UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO)
                VALUES (?,?,'1.00','INVOICE_PAYMENT')")->execute([$uuid, $id]);
        }
        $service = RegisterPaymentTest::paymentServiceFor($db);
        Assert::throws(SifException::class, fn() => $service->registerPayment($payload), 409);
        $payload['idempotency_key'] = 'UC088|NEW_ALIAS';
        $payload['reference'] = 'UC088-NEW-BANK-ALIAS';
        Assert::throws(SifException::class, fn() => $service->registerPayment($payload), 409);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
    }

    public function testPublicInvoiceIssuerCannotDropExplicitPaymentRecipientScope(): void
    {
        foreach (['payment_scope', 'allocation_recipient'] as $case) {
            $db = TestDatabase::fresh();
            $payment = [
                'idempotency_key' => 'UC088|INVOICE_PAYMENT|' . $case,
                // Omitted movement_type has the established CHARGE default.
                'method' => 'MANUAL', 'source_channel' => 'INTRANET',
                'amount' => '120.00', 'movement_date' => '2026-10-01',
                'provider_ref' => 'UC088-ISSUER-' . $case,
            ];
            if ($case === 'payment_scope') {
                $payment['recipient_payment_scope'] = null;
            } else {
                $payment['allocations'] = [['recipient_key' => null]];
            }
            $payload = Fixtures::invoicePayload([
                'idempotency_key' => 'UC088|INVOICE_SCOPE|' . $case,
                'source_channel' => 'INTRANET',
                'payment' => $payment,
            ]);
            Assert::throws(SifException::class,
                fn() => IssueInvoiceTest::serviceFor($db)->issueInvoice($payload), 409);
            foreach (['factura', 'factura_linia', 'factura_registres',
                'fiscal_sequence', 'fiscal_queue', 'document_job',
                'payment_transaction', 'payment_allocation', 'payment_external_receipt_claim',
                'operational_event', 'sif_audit_event'] as $table) {
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
            }
        }
    }

    private function invoices(\PDO $db, bool $different): array
    {
        $ids = [];
        foreach ([10, 11] as $index => $sourceId) {
            $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
                'idempotency_key' => 'UC088|INVOICE|' . $index,
                'emesa_abans_cobrament' => 1,
                'billing' => ['nif' => $different && $index === 1 ? '87654321X' : '12345678Z'],
                'lines' => [['source_id' => $sourceId]],
                'relations' => [['source_id' => $sourceId, 'idpag' => 71, 'ds_order' => null]],
            ]));
            $ids[] = $invoice['uuid_factura'];
        }
        return $ids;
    }

    private function payload(array $ids): array
    {
        return [
            'idempotency_key' => 'UC088|CHARGE', 'movement_type' => 'CHARGE',
            'method' => 'MANUAL', 'source_channel' => 'INTRANET',
            'amount' => count($ids) . '.00', 'movement_date' => '2026-10-01',
            'provider_ref' => 'UC088-RECEIPT', 'idpag' => 71,
            'allocations' => array_map(static fn(string $uuid): array => [
                'uuid_factura' => $uuid, 'amount' => '1.00', 'allocation_type' => 'INVOICE_PAYMENT',
            ], $ids),
        ];
    }

    private function assertEmptyPaymentGraph(\PDO $db): void
    {
        foreach (['payment_transaction', 'payment_allocation', 'payment_external_receipt_claim'] as $table) {
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
        }
    }
}
