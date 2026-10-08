<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Service\PaymentEnrollmentFundAllocationService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class PaymentEnrollmentFundAllocationServiceTest
{
    public function testEnrollmentBackedInvoiceRequiresAttributionContractBeforePayment(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->multiEnrollmentInvoice()
        );
        $funds = new PaymentEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );

        $payload = $this->paymentPayload(
            $invoice['uuid_factura'],
            'MISSING-ATTRIBUTION',
            [
                ['inscription_id' => 10, 'amount' => '60.00', 'order' => 1],
                ['inscription_id' => 11, 'amount' => '60.00', 'order' => 2],
            ]
        );
        unset($payload['enrollment_allocations']);

        $db->beginTransaction();
        try {
            $exception = Assert::throws(
                SifException::class,
                fn () => $funds->assertAttributionContract($payload, $db),
                409
            );

            Assert::same(
                'Enrollment-backed payment requires explicit enrollment attribution',
                $exception->getMessage()
            );
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }

        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn()
        );
    }

    public function testPersistsAndReusesFullMultiEnrollmentPlanAtomically(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->multiEnrollmentInvoice()
        );
        $funds = new PaymentEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );
        $payments = RegisterPaymentTest::paymentServiceFor($db);
        $payload = $this->paymentPayload(
            $invoice['uuid_factura'],
            'PLAN-FULL-001',
            [
                ['inscription_id' => 10, 'amount' => '60.00', 'order' => 1],
                ['inscription_id' => 11, 'amount' => '60.00', 'order' => 2],
            ]
        );

        $callback = static function (
            \PDO $txDb,
            array $paymentPayload,
            array $paymentResult
        ) use ($funds): void {
            $funds->allocate($txDb, $paymentPayload, $paymentResult);
        };

        $first = $payments->registerPayment($payload, $callback);
        $retry = $payments->registerPayment($payload, $callback);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $retry['idempotency_reused']);
        Assert::same($first['uuid_payment'], $retry['uuid_payment']);
        Assert::same(
            1,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
        Assert::same(
            2,
            (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn()
        );
        Assert::same(
            '120.00',
            number_format(
                (float) $db->query(
                    "SELECT COALESCE(SUM(IMPORT), 0)
                     FROM enrollment_fund_movement
                     WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'"
                )->fetchColumn(),
                2,
                '.',
                ''
            )
        );
    }

    public function testPlanMustMatchPaymentAndInvoiceAllocation(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->multiEnrollmentInvoice()
        );
        $funds = new PaymentEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );
        $payments = RegisterPaymentTest::paymentServiceFor($db);
        $payload = $this->paymentPayload(
            $invoice['uuid_factura'],
            'PLAN-SUM-CONFLICT',
            [
                ['inscription_id' => 10, 'amount' => '50.00', 'order' => 1],
                ['inscription_id' => 11, 'amount' => '60.00', 'order' => 2],
            ]
        );

        Assert::throws(
            SifException::class,
            fn () => $payments->registerPayment(
                $payload,
                static function (
                    \PDO $txDb,
                    array $paymentPayload,
                    array $paymentResult
                ) use ($funds): void {
                    $funds->allocate($txDb, $paymentPayload, $paymentResult);
                }
            ),
            409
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
            (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn()
        );
    }

    public function testPlanCannotOverAttributeOneEnrollmentLine(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->multiEnrollmentInvoice()
        );
        $funds = new PaymentEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );
        $payments = RegisterPaymentTest::paymentServiceFor($db);
        $payload = $this->paymentPayload(
            $invoice['uuid_factura'],
            'PLAN-LINE-CONFLICT',
            [
                ['inscription_id' => 10, 'amount' => '70.00', 'order' => 1],
                ['inscription_id' => 11, 'amount' => '50.00', 'order' => 2],
            ]
        );

        Assert::throws(
            SifException::class,
            fn () => $payments->registerPayment(
                $payload,
                static function (
                    \PDO $txDb,
                    array $paymentPayload,
                    array $paymentResult
                ) use ($funds): void {
                    $funds->allocate($txDb, $paymentPayload, $paymentResult);
                }
            ),
            409
        );

        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn()
        );
    }

    public function testPlanRejectsScientificOrConflictingEnrollmentIdentifiers(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->multiEnrollmentInvoice()
        );
        $funds = new PaymentEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );
        $payments = RegisterPaymentTest::paymentServiceFor($db);

        foreach ([
            [
                'inscription_id' => '1e1',
                'amount' => '60.00',
                'order' => 1,
            ],
            [
                'inscription_id' => 10,
                'id_insc' => 11,
                'amount' => '60.00',
                'order' => 1,
            ],
        ] as $invalidItem) {
            $payload = $this->paymentPayload(
                $invoice['uuid_factura'],
                'PLAN-ID-' . md5(json_encode($invalidItem)),
                [
                    $invalidItem,
                    ['inscription_id' => 11, 'amount' => '60.00', 'order' => 2],
                ]
            );

            Assert::throws(
                SifException::class,
                fn () => $payments->registerPayment(
                    $payload,
                    static function (
                        \PDO $txDb,
                        array $paymentPayload,
                        array $paymentResult
                    ) use ($funds): void {
                        $funds->allocate($txDb, $paymentPayload, $paymentResult);
                    }
                ),
                422
            );
        }

        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn()
        );
    }

    public function testPlanCannotRepeatSameEnrollmentAcrossDifferentInvoices(): void
    {
        $db = TestDatabase::fresh();
        $issuer = IssueInvoiceTest::serviceFor($db);
        $firstInvoice = $issuer->issueInvoice(
            $this->singleEnrollmentInvoice('UC002|DUP-INSC|INV-A', 10, 510)
        );
        $secondInvoice = $issuer->issueInvoice(
            $this->singleEnrollmentInvoice('UC002|DUP-INSC|INV-B', 10, 511)
        );

        $funds = new PaymentEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );
        $payments = RegisterPaymentTest::paymentServiceFor($db);

        $payload = [
            'idempotency_key' => 'UC002|DUP-INSC|PAYMENT',
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => '120.00',
            'movement_date' => '2026-10-08',
            'reference' => 'TRF-UC002-DUP-INSC',
            'bank' => 'CAIXA',
            'allocations' => [
                [
                    'uuid_factura' => $firstInvoice['uuid_factura'],
                    'amount' => '60.00',
                    'allocation_type' => 'INVOICE_PAYMENT',
                ],
                [
                    'uuid_factura' => $secondInvoice['uuid_factura'],
                    'amount' => '60.00',
                    'allocation_type' => 'INVOICE_PAYMENT',
                ],
            ],
            'enrollment_allocations' => [
                [
                    'uuid_factura' => $firstInvoice['uuid_factura'],
                    'inscription_id' => 10,
                    'amount' => '60.00',
                    'order' => 1,
                ],
                [
                    'uuid_factura' => $secondInvoice['uuid_factura'],
                    'inscription_id' => 10,
                    'amount' => '60.00',
                    'order' => 2,
                ],
            ],
        ];

        $exception = Assert::throws(
            SifException::class,
            fn () => $payments->registerPayment(
                $payload,
                static function (
                    \PDO $txDb,
                    array $paymentPayload,
                    array $paymentResult
                ) use ($funds): void {
                    $funds->allocate($txDb, $paymentPayload, $paymentResult);
                }
            ),
            422
        );

        Assert::same(
            'Duplicate enrollment destination in allocation plan',
            $exception->getMessage()
        );
        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn()
        );
    }

    private function singleEnrollmentInvoice(
        string $idempotencyKey,
        int $sourceId,
        int $facturaRelacionada
    ): array {
        return Fixtures::invoicePayload([
            'idempotency_key' => $idempotencyKey,
            'totals' => [
                'import_base' => '60.00',
                'discount' => '0.00',
                'taxable_base' => '60.00',
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '60.00',
            ],
            'lines' => [[
                'concept' => 'Curs',
                'detail' => 'Curs',
                'quantity' => '1.00',
                'unit_price' => '60.00',
                'base' => '60.00',
                'import_base' => '60.00',
                'discount_amount' => '0.00',
                'taxable_base' => '60.00',
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '60.00',
                'source_type' => 'INSCRIPCIO',
                'source_id' => $sourceId,
            ]],
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => $sourceId,
                'factura_relacionada' => $facturaRelacionada,
                'idpag' => $facturaRelacionada,
                'ds_order' => 'DUPINSC' . $facturaRelacionada,
                'visible_alumne' => 1,
            ]],
        ]);
    }

    private function paymentPayload(
        string $uuidFactura,
        string $suffix,
        array $plan
    ): array {
        foreach ($plan as &$item) {
            $item['uuid_factura'] = $uuidFactura;
        }
        unset($item);

        return [
            'idempotency_key' => 'UC002|FUND|' . $suffix,
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => '120.00',
            'movement_date' => '2026-10-08',
            'reference' => 'TRF-' . $suffix,
            'bank' => 'CAIXA',
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => '120.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
            'enrollment_allocations' => $plan,
        ];
    }

    private function multiEnrollmentInvoice(): array
    {
        return Fixtures::invoicePayload([
            'idempotency_key' => 'UC002|FUND|INVOICE',
            'lines' => [
                [
                    'concept' => 'Curs A',
                    'detail' => 'Curs A',
                    'quantity' => '1.00',
                    'unit_price' => '60.00',
                    'base' => '60.00',
                    'import_base' => '60.00',
                    'discount_amount' => '0.00',
                    'taxable_base' => '60.00',
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => '60.00',
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 10,
                ],
                [
                    'concept' => 'Curs B',
                    'detail' => 'Curs B',
                    'quantity' => '1.00',
                    'unit_price' => '60.00',
                    'base' => '60.00',
                    'import_base' => '60.00',
                    'discount_amount' => '0.00',
                    'taxable_base' => '60.00',
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => '60.00',
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                ],
            ],
            'relations' => [
                [
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 10,
                    'factura_relacionada' => 500,
                    'idpag' => 123,
                    'visible_alumne' => 1,
                ],
                [
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                    'factura_relacionada' => 501,
                    'idpag' => 123,
                    'visible_alumne' => 1,
                ],
            ],
        ]);
    }
}
