<?php
namespace Prisma\Sif\Tests\Integration;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\CourseEnrollmentFundAllocationService;
use Prisma\Sif\Service\CreditBalancePayloadBuilder;
use Prisma\Sif\Service\CreditBalanceService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class CreditInvoiceLotIsolationTest
{
    public function testCreditConsumesOnlyReferencedPayerInvoiceAndReplayReusesIt(): void
    {
        [$db, $service, $entity] = $this->context();
        $input = $this->input($entity, '20.00');
        $first = $service->createCredit($input);
        $replay = $service->createCredit($input);
        Assert::same($first['uuid_credit'], $replay['uuid_credit']);
        Assert::same(true, $replay['idempotency_reused']);
        $sources = $db->query("SELECT s.UUID_FACTURA FROM enrollment_fund_movement c
            JOIN enrollment_fund_movement_provenance p ON p.UUID_MOVEMENT=c.UUID_MOVEMENT
            JOIN enrollment_fund_movement s ON s.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
            WHERE c.MOVEMENT_TYPE='CREDIT_CREATE' AND p.RELATION_TYPE='CONSUMES'")->fetchAll(\PDO::FETCH_COLUMN);
        Assert::same([$entity['uuid_factura']], $sources);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        Assert::same(2, (int) $db->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='CHARGE'")->fetchColumn());
        Assert::same('80.00', (new EnrollmentFundMovementRepository(new UuidGenerator()))->availableAmountForInscription($db, 880));
    }

    public function testCreditCannotTakeOtherPayersFundsAndRollsBack(): void
    {
        [$db, $service, $entity] = $this->context();
        Assert::throws(SifException::class, fn () => $service->createCredit($this->input($entity, '30.00')), 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='CREDIT_CREATE'")->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement_provenance')->fetchColumn());
        Assert::same('100.00', (new EnrollmentFundMovementRepository(new UuidGenerator()))->availableAmountForInscription($db, 880));
    }

    private function input(array $entity, string $amount): array
    {
        return ['idempotency_key' => 'UC029|ENTITY|CREDIT', 'holder_type' => 'ENTITY',
            'holder_name' => 'Client Exemple', 'source_type' => 'CANCELLATION',
            'source_enrollment_id' => 880, 'uuid_factura_origen' => $entity['uuid_factura'], 'amount' => $amount];
    }

    private function context(): array
    {
        $db = TestDatabase::fresh();
        $allocator = new CourseEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator()));
        $this->paidInvoice($db, $allocator, 'STUDENT', '75.00');
        $entity = $this->paidInvoice($db, $allocator, 'ENTITY', '25.00');
        $service = new CreditBalanceService(new TransactionRunner($db),
            new CreditBalanceRepository(new UuidGenerator()), new ManualPaymentInvoiceRepository(),
            new CreditBalancePayloadBuilder(), new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()));
        return [$db, $service, $entity];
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
