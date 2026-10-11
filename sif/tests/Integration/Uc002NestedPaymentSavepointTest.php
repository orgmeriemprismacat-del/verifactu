<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * MySQL-only regressions for reentrant PaymentService::registerPaymentInTransaction.
 * A callback may register another payment before the outer SAVEPOINT is released.
 */
final class Uc002NestedPaymentSavepointTest
{
    public function testAuditCallbackCanCreateSecondPaymentInsideOuterSavepoint(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|NESTED|INVOICE-SUCCESS',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $invoiceId = (string) $invoice['uuid_factura'];
        $outer = $this->charge($invoiceId, 'UC002|NESTED|OUTER-SUCCESS', 'PSP-NESTED-OUTER-001', '40.00');
        $inner = $this->charge($invoiceId, 'UC002|NESTED|INNER-SUCCESS', 'PSP-NESTED-INNER-001', '20.00');

        $db->beginTransaction();
        try {
            $outerResult = $service->registerPaymentInTransaction(
                $db,
                $outer,
                static function (\PDO $transaction, array $payload, array $result) use ($service, $inner): void {
                    Assert::same(true, $transaction->inTransaction());
                    Assert::same(true, $result['ok']);
                    $innerResult = $service->registerPaymentInTransaction($transaction, $inner);
                    Assert::same(true, $innerResult['ok']);
                    Assert::same(false, $innerResult['idempotency_reused']);
                }
            );
            Assert::same(true, $outerResult['ok']);
            Assert::same(true, $db->inTransaction());
            $db->commit();
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }

        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
        Assert::same('PARTIAL', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
    }

    public function testFailedOuterCallbackRollsBackBothNestedPaymentsEvenIfCallerCommits(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|NESTED|INVOICE-ROLLBACK',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $invoiceId = (string) $invoice['uuid_factura'];
        $outer = $this->charge($invoiceId, 'UC002|NESTED|OUTER-ROLLBACK', 'PSP-NESTED-OUTER-002', '40.00');
        $inner = $this->charge($invoiceId, 'UC002|NESTED|INNER-ROLLBACK', 'PSP-NESTED-INNER-002', '20.00');

        $db->beginTransaction();
        try {
            Assert::throws(
                \RuntimeException::class,
                static fn () => $service->registerPaymentInTransaction(
                    $db,
                    $outer,
                    static function (\PDO $transaction) use ($service, $inner): void {
                        $result = $service->registerPaymentInTransaction($transaction, $inner);
                        Assert::same(true, $result['ok']);
                        throw new \RuntimeException('Nested audit failed after inner payment');
                    }
                )
            );
            Assert::same(true, $db->inTransaction());
            // A caller can catch the rejected business operation and commit
            // unrelated work, but neither economic fact may survive.
            $db->commit();
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
        Assert::same('PENDING', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
    }

    private function charge(
        string $invoiceId,
        string $idempotencyKey,
        string $providerReference,
        string $amount
    ): array {
        return [
            'idempotency_key' => $idempotencyKey,
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'movement_date' => '2026-06-02 10:00:00',
            'provider_ref' => $providerReference,
            'amount' => $amount,
            'allocations' => [[
                'uuid_factura' => $invoiceId,
                'amount' => $amount,
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ];
    }
}

