<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Service\CourseEnrollmentFundAllocationService;
use Prisma\Sif\Service\ManualRefundPayloadBuilder;
use Prisma\Sif\Service\ManualRefundService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * A USOC-like enrollment has two original invoices and two real CHARGEs.
 * Their available totals MUST NOT become a single fungible refund pool.
 */
final class RefundInvoiceLotIsolationTest
{
    public function testEntityRefundConsumesEntityInvoiceAndNotEarlierStudentPayment(): void
    {
        $db = TestDatabase::fresh();
        $allocator = new CourseEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );

        $student = $this->paidInvoice($db, $allocator, 'STUDENT', '75.00');
        $entity = $this->paidInvoice($db, $allocator, 'ENTITY', '25.00');

        // Both invoice payments are attributed to the SAME ID_INSC=880.
        // Student's 75.00 entered first: the old FIFO would take it to
        // fund a refund against the ENTITY invoice.
        $refunds = new ManualRefundService(
            new ManualPaymentInvoiceRepository(),
            new ManualRefundPayloadBuilder(),
            RegisterPaymentTest::paymentServiceFor($db)
        );
        $refund = $refunds->registerByUuid(
            $db,
            (string) $entity['uuid_factura'],
            [
                'idempotency_key' => 'UC006|REFUND|USOC|ENTITY|1',
                'amount' => '10.00',
                'movement_date' => '2026-10-11 00:00:00',
                'reference' => 'USOC-ENTITY-REFUND-ONLY',
                'source_enrollment_id' => 880,
                'correlation_id' => 'UC013|PAYER:ENTITY|INSC:880',
            ]
        );

        Assert::same(true, $refund['ok']);
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='REFUND_EXIT'"
        )->fetchColumn());

        $sql =
            "SELECT s.UUID_FACTURA
             FROM enrollment_fund_movement c
             JOIN enrollment_fund_movement_provenance p
               ON p.UUID_MOVEMENT = c.UUID_MOVEMENT
              AND p.RELATION_TYPE = 'CONSUMES'
             JOIN enrollment_fund_movement s
               ON s.UUID_MOVEMENT = p.UUID_SOURCE_MOVEMENT
             WHERE c.MOVEMENT_TYPE = 'REFUND_EXIT'";
        $sources = $db->query($sql)->fetchAll(\PDO::FETCH_COLUMN);
        Assert::same([(string) $entity['uuid_factura']], $sources);
        Assert::same(false, in_array((string) $student['uuid_factura'], $sources, true));

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        Assert::same('90.00', $funds->availableAmountForInscription($db, 880));
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='CHARGE'"
        )->fetchColumn());
    }

    public function testRefundAboveEntityMoneyRollsBackEvenIfStudentHasEnough(): void
    {
        $db = TestDatabase::fresh();
        $allocator = new CourseEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );

        $this->paidInvoice($db, $allocator, 'STUDENT-OVER', '75.00');
        $entity = $this->paidInvoice($db, $allocator, 'ENTITY-OVER', '25.00');

        $refunds = new ManualRefundService(
            new ManualPaymentInvoiceRepository(),
            new ManualRefundPayloadBuilder(),
            RegisterPaymentTest::paymentServiceFor($db)
        );

        // Entity has only 25.00, although aggregate ID_INSC=880
        // appears to hold 100.00. An attempt at 30.00 must not borrow
        // the student's 75.00 and must roll back the pending REFUND.
        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            function () use ($refunds, $db, $entity): void {
                $refunds->registerByUuid(
                    $db,
                    (string) $entity['uuid_factura'],
                    [
                        'idempotency_key' => 'UC006|REFUND|USOC|ENTITY|OVER',
                        'amount' => '30.00',
                        'movement_date' => '2026-10-11 00:01:00',
                        'reference' => 'USOC-ENTITY-REFUND-TOO-MUCH',
                        'source_enrollment_id' => 880,
                        'correlation_id' => 'UC013|PAYER:ENTITY|INSC:880|OVER',
                    ]
                );
            },
            409
        );

        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='REFUND'"
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='REFUND_EXIT'"
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement_provenance"
        )->fetchColumn());
    }

    private function paidInvoice(
        \PDO $db,
        CourseEnrollmentFundAllocationService $allocator,
        string $role,
        string $amount
    ): array {
        $order = 'USOC-LOT-' . $role;
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'INVOICE|' . $order,
            'totals' => [
                'import_base' => $amount,
                'taxable_base' => $amount,
                'total' => $amount,
            ],
            'lines' => [[
                'unit_price' => $amount,
                'base' => $amount,
                'import_base' => $amount,
                'taxable_base' => $amount,
                'total' => $amount,
                'source_type' => 'INSCRIPCIO',
                'source_id' => 880,
            ]],
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 880,
                'idpag' => 980,
                'ds_order' => $order,
                'relation_type' => $role === 'ENTITY' ? 'USOC_ENTITY' : 'ORIGIN',
                'visible_alumne' => $role === 'ENTITY' ? 0 : 1,
            ]],
            'payment' => [
                'idempotency_key' => 'PAYMENT|' . $order,
                'movement_type' => 'CHARGE',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'amount' => $amount,
                'movement_date' => '2026-10-10 10:00:00',
                'ds_order' => $order,
                'idpag' => 980,
            ],
        ]);
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice($payload);
        $allocator->allocate(
            $db,
            $order,
            [
                'inscription' => ['ID' => 880],
                'payment' => ['amount' => $amount],
            ],
            $invoice
        );
        return $invoice;
    }
}
