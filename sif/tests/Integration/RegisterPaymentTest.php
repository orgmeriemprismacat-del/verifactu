<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RegisterPaymentTest
{
    public function testRegisterPaymentCreatesTransactionAndAllocationOnly(): void
    {
        $db = TestDatabase::fresh();
        $invoiceService = IssueInvoiceTest::serviceFor($db);
        $invoice = $invoiceService->issueInvoice(Fixtures::invoicePayload(['emesa_abans_cobrament' => 1]));

        $paymentService = self::paymentServiceFor($db);
        $result = $paymentService->registerPayment($this->paymentPayload($invoice['uuid_factura']));

        Assert::same(true, $result['ok']);
        Assert::same(false, $result['idempotency_reused']);
        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(
            'Banc Prova',
            (string) $db->query('SELECT BANK_NAME FROM payment_transaction')->fetchColumn()
        );
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same('PAID', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
    }

    public function testIdempotencyKeyWhitespaceIsNormalizedBeforePersistenceAndRetry(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );

        $service = self::paymentServiceFor($db);
        $first = $service->registerPayment($this->paymentPayload(
            $invoice['uuid_factura'],
            ['idempotency_key' => '  TRANSFERENCIA|REF:ABC123  ']
        ));
        $second = $service->registerPayment($this->paymentPayload(
            $invoice['uuid_factura'],
            ['idempotency_key' => 'TRANSFERENCIA|REF:ABC123']
        ));

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(
            'TRANSFERENCIA|REF:ABC123',
            (string) $db->query('SELECT IDEMPOTENCY_KEY FROM payment_transaction')->fetchColumn()
        );
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testRegisterPaymentReusesSamePaymentForSameIdempotencyKey(): void
    {
        $db = TestDatabase::fresh();
        $invoiceService = IssueInvoiceTest::serviceFor($db);
        $invoice = $invoiceService->issueInvoice(Fixtures::invoicePayload(['emesa_abans_cobrament' => 1]));

        $paymentService = self::paymentServiceFor($db);
        $first = $paymentService->registerPayment($this->paymentPayload($invoice['uuid_factura']));
        $second = $paymentService->registerPayment($this->paymentPayload($invoice['uuid_factura']));

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same('PAID', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
    }



    public function testGenericPaymentRejectsRectifiedOriginalInvoice(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $db->prepare(
            "UPDATE factura SET ESTAT_FACTURA = 'RECTIFIED' WHERE UUID_FACTURA = ?"
        )->execute([$invoice['uuid_factura']]);

        $service = self::paymentServiceFor($db);

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            function () use ($service, $invoice): void {
                $service->registerPayment($this->paymentPayload(
                    $invoice['uuid_factura'],
                    [
                        'idempotency_key' => 'TRANSFERENCIA|REF:RECTIFIED-BLOCK',
                        'reference' => 'RECTIFIED-BLOCK',
                        'amount' => '20.00',
                        'allocations' => [[
                            'uuid_factura' => $invoice['uuid_factura'],
                            'amount' => '20.00',
                            'allocation_type' => 'INVOICE_PAYMENT',
                        ]],
                    ]
                ));
            },
            409
        );

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
    }

    public function testGenericPaymentCannotRacePastOutstandingBalance(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );

        $paymentService = self::paymentServiceFor($db);
        $paymentService->registerPayment($this->paymentPayload(
            $invoice['uuid_factura'],
            [
                'idempotency_key' => 'TRANSFERENCIA|REF:PARTIAL-100',
                'reference' => 'PARTIAL-100',
                'amount' => '100.00',
                'allocations' => [[
                    'uuid_factura' => $invoice['uuid_factura'],
                    'amount' => '100.00',
                    'allocation_type' => 'INVOICE_PAYMENT',
                ]],
            ]
        ));

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            function () use ($paymentService, $invoice): void {
                $paymentService->registerPayment($this->paymentPayload(
                    $invoice['uuid_factura'],
                    [
                        'idempotency_key' => 'TRANSFERENCIA|REF:OVERPAY-30',
                        'reference' => 'OVERPAY-30',
                        'amount' => '30.00',
                        'allocations' => [[
                            'uuid_factura' => $invoice['uuid_factura'],
                            'amount' => '30.00',
                            'allocation_type' => 'INVOICE_PAYMENT',
                        ]],
                    ]
                ));
            },
            409
        );

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same('PARTIAL', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
    }

    public function testAuditHookFailureRollsBackPaymentAndExternalReceiptClaim(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );

        $paymentService = self::paymentServiceFor($db);

        Assert::throws(
            \RuntimeException::class,
            function () use ($paymentService, $invoice): void {
                $paymentService->registerPayment(
                    $this->paymentPayload($invoice['uuid_factura'], [
                        'idempotency_key' => 'TRANSFERENCIA|REF:AUDIT-ROLLBACK',
                        'reference' => 'AUDIT-ROLLBACK',
                    ]),
                    static function (): void {
                        throw new \RuntimeException('terminal audit failed');
                    }
                );
            }
        );

        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM payment_external_receipt_claim'
            )->fetchColumn()
        );
        Assert::same(
            'PENDING',
            (string) $db->query(
                'SELECT ESTAT_COBRAMENT FROM factura LIMIT 1'
            )->fetchColumn()
        );
    }

    public function testFailedPriorMovementDoesNotInflateInvoicePaymentStatus(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'PAYMENT|FAILED_PRIOR|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $payments = self::paymentServiceFor($db);

        $failed = $payments->registerPayment([
            'idempotency_key' => 'PAYMENT|FAILED_PRIOR|40',
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => '40.00',
            'movement_date' => '2026-10-04 07:20:00',
            'reference' => 'FAILED-PRIOR-40',
            'allocations' => [[
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => '40.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ]);
        $db->prepare(
            'UPDATE payment_transaction SET ESTAT = ? WHERE UUID_PAYMENT = ?'
        )->execute(['FAILED', $failed['uuid_payment']]);

        $payments->registerPayment([
            'idempotency_key' => 'PAYMENT|CONFIRMED|80',
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => '80.00',
            'movement_date' => '2026-10-04 07:21:00',
            'reference' => 'CONFIRMED-80',
            'allocations' => [[
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => '80.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ]);

        Assert::same(
            'PARTIAL',
            (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn()
        );
    }

    public function testTransactionPathReusesExistingIdempotentPayment(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'PAYMENT|TX_REUSE|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = self::paymentServiceFor($db);
        $payload = $this->paymentPayload($invoice['uuid_factura']);
        $payload['idempotency_key'] = 'PAYMENT|TX_REUSE|RECEIPT';

        $first = $service->registerPayment($payload);

        $db->beginTransaction();
        try {
            $second = $service->registerPaymentInTransaction($db, $payload);
            Assert::same(true, $second['idempotency_reused']);
            Assert::same($first['uuid_payment'], $second['uuid_payment']);
            Assert::same(
                1,
                (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
            );
            $db->rollBack();
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    public function testRegisterPaymentInTransactionRequiresOpenTransaction(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'PAYMENT|EXTERNAL_TX|REQUIRES_TX',
                'emesa_abans_cobrament' => 1,
            ])
        );

        Assert::throws(\RuntimeException::class, function () use ($db, $invoice): void {
            self::paymentServiceFor($db)->registerPaymentInTransaction(
                $db,
                $this->paymentPayload($invoice['uuid_factura'], [
                    'idempotency_key' => 'TRANSFERENCIA|REF:EXTERNAL_TX_REQUIRED',
                ])
            );
        });
    }

    public function testRegisterPaymentInTransactionDoesNotCommitOuterTransaction(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'PAYMENT|EXTERNAL_TX|ROLLBACK',
                'emesa_abans_cobrament' => 1,
            ])
        );

        $db->beginTransaction();
        $result = self::paymentServiceFor($db)->registerPaymentInTransaction(
            $db,
            $this->paymentPayload($invoice['uuid_factura'], [
                'idempotency_key' => 'TRANSFERENCIA|REF:EXTERNAL_TX_ROLLBACK',
            ])
        );

        Assert::same(true, $result['ok']);
        Assert::same(true, $db->inTransaction());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());

        $db->rollBack();

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same('PENDING', (string) $db->query(
            "SELECT ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA = " . $db->quote($invoice['uuid_factura'])
        )->fetchColumn());
    }

    public static function paymentServiceFor(\PDO $db): PaymentService
    {
        return new PaymentService(
            new TransactionRunner($db),
            new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
        );
    }

    private function paymentPayload(string $uuidFactura, array $overrides = []): array
    {
        return array_replace_recursive([
            'idempotency_key' => 'TRANSFERENCIA|REF:ABC123',
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => '120.00',
            'movement_date' => '2026-06-02 10:00:00',
            'reference' => 'ABC123',
            'bank' => 'Banc Prova',
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => '120.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ], $overrides);
    }
}
