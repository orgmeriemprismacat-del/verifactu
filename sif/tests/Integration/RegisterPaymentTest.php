<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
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

    public function testExternalTransactionRollsBackPartialCreateBeforeDuplicateRecovery(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|SAVEPOINT|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = self::paymentServiceFor($db);

        $first = $service->registerPayment(
            $this->paymentPayload($invoice['uuid_factura'], [
                'idempotency_key' => 'UC002|SAVEPOINT|FIRST',
                'reference' => 'UC002-SAVEPOINT-BASE',
                'amount' => '40.00',
                'allocations' => [[
                    'uuid_factura' => $invoice['uuid_factura'],
                    'amount' => '40.00',
                    'allocation_type' => 'INVOICE_PAYMENT',
                ]],
            ])
        );

        // Force a unique (type,value) collision that is invisible to the
        // normal pre-create lookup, emulating the race window after it.
        $db->prepare(
            "UPDATE payment_external_receipt_claim
             SET RECEIPT_KEY = 'LEGACY|RACE',
                 RECEIPT_VALUE = 'UC002-SAVEPOINT-RACE'
             WHERE UUID_PAYMENT = ?"
        )->execute([$first['uuid_payment']]);
        $db->prepare(
            'UPDATE payment_transaction
             SET REFERENCIA_BANCARIA = NULL
             WHERE UUID_PAYMENT = ?'
        )->execute([$first['uuid_payment']]);

        $db->beginTransaction();
        try {
            Assert::throws(
                \PDOException::class,
                fn () => $service->registerPaymentInTransaction(
                    $db,
                    $this->paymentPayload($invoice['uuid_factura'], [
                        'idempotency_key' => 'UC002|SAVEPOINT|SECOND',
                        'reference' => 'UC002-SAVEPOINT-RACE',
                        'amount' => '40.00',
                        'allocations' => [[
                            'uuid_factura' => $invoice['uuid_factura'],
                            'amount' => '40.00',
                            'allocation_type' => 'INVOICE_PAYMENT',
                        ]],
                    ])
                )
            );

            Assert::same(true, $db->inTransaction());
            Assert::same(
                1,
                (int) $db->query(
                    'SELECT COUNT(*) FROM payment_transaction'
                )->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query(
                    'SELECT COUNT(*) FROM payment_allocation'
                )->fetchColumn()
            );
            Assert::same(
                'PARTIAL',
                (string) $db->query(
                    'SELECT ESTAT_COBRAMENT FROM factura LIMIT 1'
                )->fetchColumn()
            );
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }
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

    public function testExternalReceiptCanGainSecondIdentifierWithoutDuplicatingPayment(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|DUAL-RECEIPT|INVOICE',
            ])
        );
        $service = self::paymentServiceFor($db);

        $first = $service->registerPayment(
            $this->paymentPayload($invoice['uuid_factura'], [
                'idempotency_key' => 'UC002|DUAL-RECEIPT|FIRST',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'provider_ref' => '123456789012',
                'ds_order' => '123456789012',
                'reference' => null,
            ])
        );

        $withAlias = $service->registerPayment(
            $this->paymentPayload($invoice['uuid_factura'], [
                'idempotency_key' => 'UC002|DUAL-RECEIPT|ALIAS',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'provider_ref' => '123456789012',
                'ds_order' => '123456789012',
                'reference' => 'BANK-ALIAS-001',
            ])
        );

        $referenceOnly = $service->registerPayment(
            $this->paymentPayload($invoice['uuid_factura'], [
                'idempotency_key' => 'UC002|DUAL-RECEIPT|REFERENCE',
                'reference' => 'BANK-ALIAS-001',
                'provider_ref' => null,
                'ds_order' => null,
            ])
        );

        Assert::same($first['uuid_payment'], $withAlias['uuid_payment']);
        Assert::same($first['uuid_payment'], $referenceOnly['uuid_payment']);
        Assert::same(true, $withAlias['idempotency_reused']);
        Assert::same(true, $withAlias['reconciled_existing']);
        Assert::same(true, $referenceOnly['idempotency_reused']);
        Assert::same(true, $referenceOnly['reconciled_existing']);
        Assert::same(
            1,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
        Assert::same(
            3,
            (int) $db->query(
                'SELECT COUNT(*) FROM payment_external_receipt_claim'
            )->fetchColumn()
        );
    }

    public function testExternalReceiptAliasCannotContradictStoredPaymentMetadata(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|DUAL-METADATA|INVOICE',
            ])
        );
        $service = self::paymentServiceFor($db);

        $service->registerPayment(
            $this->paymentPayload($invoice['uuid_factura'], [
                'idempotency_key' => 'UC002|DUAL-METADATA|FIRST',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'provider_ref' => '555555555501',
                'ds_order' => '555555555501',
                'reference' => 'BANK-META-A',
            ])
        );

        $exception = Assert::throws(
            SifException::class,
            fn () => $service->registerPayment(
                $this->paymentPayload($invoice['uuid_factura'], [
                    'idempotency_key' => 'UC002|DUAL-METADATA|CONFLICT',
                    'method' => 'REDSYS',
                    'source_channel' => 'REDSYS',
                    'provider_ref' => '555555555501',
                    'ds_order' => '555555555501',
                    'reference' => 'BANK-META-B',
                ])
            ),
            409
        );

        Assert::same(
            'External receipt identifier conflicts with existing payment metadata',
            $exception->getMessage()
        );
        Assert::same(
            1,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
        Assert::same(
            3,
            (int) $db->query(
                'SELECT COUNT(*) FROM payment_external_receipt_claim'
            )->fetchColumn()
        );
    }

    public function testExternalReceiptIdentifiersCannotBridgeDifferentPayments(): void
    {
        $db = TestDatabase::fresh();
        $issuer = IssueInvoiceTest::serviceFor($db);
        $invoiceA = $issuer->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|DUAL-CONFLICT|INVOICE-A',
            ])
        );
        $invoiceB = $issuer->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|DUAL-CONFLICT|INVOICE-B',
            ])
        );
        $service = self::paymentServiceFor($db);

        $service->registerPayment(
            $this->paymentPayload($invoiceA['uuid_factura'], [
                'idempotency_key' => 'UC002|DUAL-CONFLICT|PAYMENT-A',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'provider_ref' => '987654321001',
                'ds_order' => '987654321001',
                'reference' => null,
            ])
        );
        $service->registerPayment(
            $this->paymentPayload($invoiceB['uuid_factura'], [
                'idempotency_key' => 'UC002|DUAL-CONFLICT|PAYMENT-B',
                'reference' => 'BANK-CONFLICT-B',
                'ds_order' => null,
            ])
        );

        $exception = Assert::throws(
            SifException::class,
            fn () => $service->registerPayment(
                $this->paymentPayload($invoiceA['uuid_factura'], [
                    'idempotency_key' => 'UC002|DUAL-CONFLICT|BRIDGE',
                    'method' => 'REDSYS',
                    'source_channel' => 'REDSYS',
                    'provider_ref' => '987654321001',
                    'ds_order' => '987654321001',
                    'reference' => 'BANK-CONFLICT-B',
                ])
            ),
            409
        );

        Assert::same(
            'External receipt identifiers point to different payments',
            $exception->getMessage()
        );
        Assert::same(
            2,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
        Assert::same(
            3,
            (int) $db->query(
                'SELECT COUNT(*) FROM payment_external_receipt_claim'
            )->fetchColumn()
        );
    }

    public function testExternalReceiptReuseRejectsDifferentAllocationSemantics(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|ALLOC-SEMANTICS|INVOICE',
            ])
        );
        $service = self::paymentServiceFor($db);

        $service->registerPayment(
            $this->paymentPayload($invoice['uuid_factura'], [
                'idempotency_key' => 'UC002|ALLOC-SEMANTICS|FIRST',
                'reference' => 'ALLOC-SEMANTICS-001',
                'allocations' => [[
                    'uuid_factura' => $invoice['uuid_factura'],
                    'amount' => '120.00',
                    'allocation_type' => 'INVOICE_PAYMENT',
                ]],
            ])
        );

        $exception = Assert::throws(
            SifException::class,
            fn () => $service->registerPayment(
                $this->paymentPayload($invoice['uuid_factura'], [
                    'idempotency_key' => 'UC002|ALLOC-SEMANTICS|SECOND',
                    'reference' => 'ALLOC-SEMANTICS-001',
                    'allocations' => [[
                        'uuid_factura' => $invoice['uuid_factura'],
                        'amount' => '120.00',
                        'allocation_type' => 'CLAIM_PAYMENT',
                    ]],
                ])
            ),
            409
        );

        Assert::same(
            'External receipt already exists with different invoice allocation semantics',
            $exception->getMessage()
        );
        Assert::same(
            1,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
        Assert::same(
            'INVOICE_PAYMENT',
            (string) $db->query(
                'SELECT TIPUS_ASSIGNACIO FROM payment_allocation LIMIT 1'
            )->fetchColumn()
        );
    }

    public function testCancelledPaymentDoesNotCountTowardInvoiceBalance(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|CANCELLED-BALANCE|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = self::paymentServiceFor($db);

        $first = $service->registerPayment(
            $this->paymentPayload($invoice['uuid_factura'], [
                'idempotency_key' => 'UC002|CANCELLED-BALANCE|FIRST',
                'reference' => 'UC002-CANCELLED-FIRST',
                'amount' => '40.00',
                'allocations' => [[
                    'uuid_factura' => $invoice['uuid_factura'],
                    'amount' => '40.00',
                    'allocation_type' => 'INVOICE_PAYMENT',
                ]],
            ])
        );

        $db->prepare(
            "UPDATE payment_transaction
             SET ESTAT = 'CANCELLED'
             WHERE UUID_PAYMENT = ?"
        )->execute([$first['uuid_payment']]);

        $second = $service->registerPayment(
            $this->paymentPayload($invoice['uuid_factura'], [
                'idempotency_key' => 'UC002|CANCELLED-BALANCE|SECOND',
                'reference' => 'UC002-CANCELLED-SECOND',
                'amount' => '120.00',
                'allocations' => [[
                    'uuid_factura' => $invoice['uuid_factura'],
                    'amount' => '120.00',
                    'allocation_type' => 'INVOICE_PAYMENT',
                ]],
            ])
        );

        Assert::same(true, $second['ok']);
        Assert::same(
            'PAID',
            (string) $db->query(
                'SELECT ESTAT_COBRAMENT FROM factura LIMIT 1'
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*)
                 FROM payment_transaction
                 WHERE ESTAT = 'CONFIRMED'"
            )->fetchColumn()
        );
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
