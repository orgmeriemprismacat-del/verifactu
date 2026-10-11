<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class Uc002VerifiedReceiptAliasAtomicityTest
{
    public function testFailedExternalEconomicMatchCannotPersistNewAliasIfCallerCommits(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|ALIAS-ATOMIC|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $invoiceId = (string) $invoice['uuid_factura'];

        $base = [
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'movement_date' => '2026-06-02 10:00:00',
            'reference' => 'UC002|ALIAS-ATOMIC|BANK',
            'amount' => '60.00',
            'allocations' => [[
                'uuid_factura' => $invoiceId,
                'amount' => '60.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ];
        $first = $service->registerPayment([
            'idempotency_key' => 'UC002|ALIAS-ATOMIC|FIRST',
        ] + $base);
        Assert::same(true, $first['ok']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());

        $db->beginTransaction();
        try {
            $conflicting = [
                'idempotency_key' => 'UC002|ALIAS-ATOMIC|DIFFERENT',
                'provider_ref' => 'PSP-ALIAS-MUST-NOT-CLAIM',
                'amount' => '30.00',
                'allocations' => [[
                    'uuid_factura' => $invoiceId,
                    'amount' => '30.00',
                    'allocation_type' => 'INVOICE_PAYMENT',
                ]],
            ] + $base;

            Assert::throws(
                SifException::class,
                static fn () => $service->registerPaymentInTransaction($db, $conflicting),
                409
            );

            // Emulate a caller that correctly handles a rejected payment but
            // commits unrelated work in its outer transaction.
            $db->commit();
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
        Assert::same(
            'BANK_REFERENCE|UC002|ALIAS-ATOMIC|BANK',
            (string) $db->query('SELECT RECEIPT_KEY FROM payment_external_receipt_claim')->fetchColumn()
        );
    }
    public function testFailedAuditHookRollsBackNewAliasEvenWhenCallerCommits(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|ALIAS-HOOK|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $invoiceId = (string) $invoice['uuid_factura'];
        $base = [
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'movement_date' => '2026-06-02 10:00:00',
            'provider_ref' => 'PSP-ALIAS-HOOK-001',
            'amount' => '60.00',
            'allocations' => [[
                'uuid_factura' => $invoiceId,
                'amount' => '60.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ];

        $first = $service->registerPayment([
            'idempotency_key' => 'UC002|ALIAS-HOOK|FIRST',
        ] + $base);
        Assert::same(true, $first['ok']);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_external_receipt_claim'
        )->fetchColumn());

        $db->beginTransaction();
        try {
            Assert::throws(
                \RuntimeException::class,
                static fn () => $service->registerPaymentInTransaction(
                    $db,
                    [
                        'idempotency_key' => 'UC002|ALIAS-HOOK|REUSE',
                        'reference' => 'BANK-ALIAS-MUST-ROLLBACK',
                    ] + $base,
                    static function (): void {
                        throw new \RuntimeException('Auditoria interrompuda');
                    }
                )
            );
            Assert::same(true, $db->inTransaction());
            $db->commit();
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }

        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_external_receipt_claim'
        )->fetchColumn());
        Assert::same(
            'PROVIDER_REF|PSP-ALIAS-HOOK-001',
            (string) $db->query(
                'SELECT RECEIPT_KEY FROM payment_external_receipt_claim'
            )->fetchColumn()
        );
    }

    public function testFailedAuditHookDoesNotPersistNewPaymentAfterOuterCommit(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|CREATE-HOOK|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $db->beginTransaction();
        try {
            Assert::throws(
                \RuntimeException::class,
                static fn () => $service->registerPaymentInTransaction(
                    $db,
                    [
                        'idempotency_key' => 'UC002|CREATE-HOOK|CHARGE',
                        'movement_type' => 'CHARGE',
                        'method' => 'MANUAL',
                        'source_channel' => 'INTRANET',
                        'movement_date' => '2026-06-02 10:00:00',
                        'provider_ref' => 'PSP-UC002-CREATE-HOOK',
                        'amount' => '60.00',
                        'allocations' => [[
                            'uuid_factura' => (string) $invoice['uuid_factura'],
                            'amount' => '60.00',
                            'allocation_type' => 'INVOICE_PAYMENT',
                        ]],
                    ],
                    static function (): void {
                        throw new \RuntimeException('Auditoria rebutjada');
                    }
                )
            );
            Assert::same(true, $db->inTransaction());
            $db->commit();
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }

        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_allocation'
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_external_receipt_claim'
        )->fetchColumn());
        Assert::same(
            'PENDING',
            (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn()
        );
    }

    public function testSuccessfulAuditHookCommitsNewAliasOnce(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|ALIAS-HOOK-OK|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $base = [
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'movement_date' => '2026-06-02 10:00:00',
            'provider_ref' => 'PSP-ALIAS-HOOK-OK',
            'amount' => '60.00',
            'allocations' => [[
                'uuid_factura' => (string) $invoice['uuid_factura'],
                'amount' => '60.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ];

        $first = $service->registerPayment([
            'idempotency_key' => 'UC002|ALIAS-HOOK-OK|FIRST',
        ] + $base);
        $auditCalls = 0;
        $db->beginTransaction();
        try {
            $reused = $service->registerPaymentInTransaction(
                $db,
                [
                    'idempotency_key' => 'UC002|ALIAS-HOOK-OK|REUSE',
                    'reference' => 'BANK-ALIAS-HOOK-OK',
                ] + $base,
                static function (\PDO $transaction, array $payload, array $result) use (&$auditCalls): void {
                    Assert::same(true, $transaction->inTransaction());
                    Assert::same(true, $result['idempotency_reused']);
                    ++$auditCalls;
                }
            );
            Assert::same($first['uuid_payment'], $reused['uuid_payment']);
            Assert::same(true, $reused['reconciled_existing']);
            $db->commit();
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }

        Assert::same(1, $auditCalls);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM payment_external_receipt_claim'
        )->fetchColumn());
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM payment_external_receipt_claim
                 WHERE RECEIPT_KEY = 'BANK_REFERENCE|BANK-ALIAS-HOOK-OK'"
            )->fetchColumn()
        );
    }

    public function testSameIdempotencyRetryRollsBackPartialCallbackWrites(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|IDP-HOOK|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $invoiceId = (string) $invoice['uuid_factura'];
        $payload = [
            'idempotency_key' => 'UC002|IDP-HOOK|CHARGE',
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'movement_date' => '2026-06-02 10:00:00',
            'provider_ref' => 'PSP-UC002-IDP-HOOK',
            'amount' => '60.00',
            'allocations' => [[
                'uuid_factura' => $invoiceId,
                'amount' => '60.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ];

        $first = $service->registerPayment($payload);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(
            'PARTIAL',
            (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn()
        );

        $db->beginTransaction();
        try {
            Assert::throws(
                \RuntimeException::class,
                static fn () => $service->registerPaymentInTransaction(
                    $db,
                    $payload,
                    static function (\PDO $transaction) use ($invoiceId): void {
                        $transaction->prepare(
                            "UPDATE factura SET ESTAT_COBRAMENT = 'PENDING'
                             WHERE UUID_FACTURA = ?"
                        )->execute([$invoiceId]);
                        throw new \RuntimeException('Audit callback aborted');
                    }
                )
            );
            Assert::same(true, $db->inTransaction());
            // Catch the callback error and commit other work: the callback's
            // partial mutation must already have been rolled back to a savepoint.
            $db->commit();
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }

        Assert::same(
            'PARTIAL',
            (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn()
        );
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_external_receipt_claim'
        )->fetchColumn());
    }

}

