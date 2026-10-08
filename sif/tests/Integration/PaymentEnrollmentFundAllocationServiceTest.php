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
