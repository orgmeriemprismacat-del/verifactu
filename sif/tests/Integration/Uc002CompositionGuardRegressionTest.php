<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\OrderedEnrollmentPaymentPlan;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentEnrollmentFundAllocationService;
use Prisma\Sif\Service\Uc002WebPaymentProjectionRuntime;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class Uc002CompositionGuardRegressionTest
{
    public function testReplayPreservesOriginalLotAfterLaterReceiptChangedPendingBalance(): void
    {
        $db = TestDatabase::fresh(); $invoice = $this->invoice($db);
        $firstPayload = $this->payload($invoice, '80.00', 'FIRST');
        $first = $this->registerOrdered($db, $firstPayload);
        $this->registerOrdered($db, $this->payload($invoice, '10.00', 'LATER'));
        $before = $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC);
        $replay = $this->registerOrdered($db, $firstPayload);
        Assert::same(true, $replay['idempotency_reused']);
        Assert::same($first['uuid_payment'], $replay['uuid_payment']);
        Assert::same('80.00', $replay['plan']['enrollment_allocations'][0]['amount']);
        Assert::same($before, $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC));
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testLostOriginalLotIsRefusedByPlannerAndAllocatorWithoutBackfill(): void
    {
        $db = TestDatabase::fresh(); $invoice = $this->invoice($db);
        $payload = $this->payload($invoice, '80.00', 'LOST-LOT');
        $first = $this->registerOrdered($db, $payload);
        // Model an incomplete historical import in this disposable test schema.
        $db->exec('DELETE FROM enrollment_fund_movement');
        $db->beginTransaction();
        try {
            Assert::throws(SifException::class, fn () => $this->planner()->derive($db, $payload), 409);
            Assert::throws(SifException::class, fn () => $this->funds()->allocate($db, $first['plan'],
                ['uuid_payment' => $first['uuid_payment'], 'idempotency_reused' => true], true), 409);
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        } finally { $db->rollBack(); }
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testPersistedInstallmentTypeCannotOpenOrdinaryWebWriter(): void
    {
        $db = TestDatabase::fresh(); $invoice = $this->invoice($db);
        $payload = $this->payload($invoice, '80.00', 'WRITER');
        $receipt = $this->registerOrdered($db, $payload);
        $names = ['SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED', 'SIF_UC002_WEB_WRITER_DSN',
            'SIF_UC002_WEB_WRITER_USER', 'SIF_UC002_WEB_WRITER_PASSWORD'];
        $saved = []; foreach ($names as $name) $saved[$name] = getenv($name);
        putenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED=1');
        putenv('SIF_UC002_WEB_WRITER_DSN=mysql:host=127.0.0.1;dbname=sif_test_uc002_projection_web;charset=utf8mb4');
        putenv('SIF_UC002_WEB_WRITER_USER=synthetic_writer'); putenv('SIF_UC002_WEB_WRITER_PASSWORD=synthetic_test_password');
        try {
            $opened = 0;
            $runtime = new Uc002WebPaymentProjectionRuntime(static function () use (&$opened): never {
                $opened++; throw new \RuntimeException('Synthetic writer connection marker');
            });
            $config = ['env' => 'test', 'legacy_db' => ['user' => 'synthetic_reader']];
            // Positive control proves config/ACK are valid before corrupting the stored type.
            $runtime->afterCommit($db, $config, $payload, $receipt);
            Assert::same(1, $opened);
            $db->exec("UPDATE payment_allocation SET TIPUS_ASSIGNACIO = 'INSTALLMENT_PAYMENT'");
            $opened = 0;
            $result = $runtime->afterCommit($db, $config, $payload, $receipt);
            Assert::same(0, $opened);
            Assert::same('PENDING', $result['status']);
            Assert::same(false, $result['retry_payment']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        } finally {
            foreach ($saved as $name => $value) putenv($value === false ? $name : $name . '=' . $value);
        }
    }

    public function testNumericInvoiceAllocationRollsBackChargeAndRecordsRejection(): void
    {
        $db = TestDatabase::fresh(); $invoice = $this->invoice($db);
        $payload = $this->payload($invoice, '80.00', 'NUMERIC');
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator()));
        $context = ['request_id' => 'uc002-numeric-invoice', 'correlation_id' => 'uc002-numeric-invoice',
            'action' => 'CREATE', 'source_environment' => 'TEST', 'source_channel' => 'CLI', 'actor_type' => 'PROCESS'];
        Assert::throws(SifException::class, function () use ($gateway, $payload, $context): void {
            $gateway->run($context,
                function (\PDO $db) use ($payload): array {
                    $derived = $this->planner()->derive($db, $payload);
                    $payment = RegisterPaymentTest::paymentServiceFor($db)->registerPaymentInTransaction($db, $derived);
                    $derived['allocations'][0]['amount'] = 80.0;
                    $this->funds()->allocate($db, $derived, $payment, true);
                    return $payment;
                });
        }, 422);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same(['REQUESTED', 'REJECTED'], $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN));
    }

    private function invoice(\PDO $db): string
    {
        return IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC002-COMPOSITION-INVOICE', 'emesa_abans_cobrament' => 1]))['uuid_factura'];
    }
    private function payload(string $invoice, string $amount, string $suffix): array
    {
        return ['idempotency_key' => 'UC002-COMPOSITION-' . $suffix, 'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA', 'source_channel' => 'INTRANET', 'amount' => $amount,
            'movement_date' => '2026-10-26', 'reference' => 'UC002-COMPOSITION-' . $suffix, 'bank' => 'SYNTHETIC',
            'allocations' => [['uuid_factura' => $invoice, 'amount' => $amount, 'allocation_type' => 'INVOICE_PAYMENT']]];
    }
    private function registerOrdered(\PDO $db, array $payload): array
    {
        return (new TransactionRunner($db))->run(function (\PDO $db) use ($payload): array {
            $plan = $this->planner()->derive($db, $payload);
            $result = RegisterPaymentTest::paymentServiceFor($db)->registerPaymentInTransaction($db, $plan);
            $this->funds()->allocate($db, $plan, $result, true);
            return $result + ['plan' => $plan];
        });
    }
    private function planner(): OrderedEnrollmentPaymentPlan
    {
        return new OrderedEnrollmentPaymentPlan(new EnrollmentFundMovementRepository(new UuidGenerator()),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()));
    }
    private function funds(): PaymentEnrollmentFundAllocationService
    {
        return new PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator()));
    }
}
