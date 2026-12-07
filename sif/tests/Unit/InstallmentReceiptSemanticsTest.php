<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Uc023RecordingPdo;

final class InstallmentReceiptSemanticsTest
{
    public function testOrdinaryAllocationIsNotRelabelledAsInstallment(): void
    {
        $db = new Uc023RecordingPdo();
        $db->allocationRows = [['UUID_FACTURA' => 'invoice', 'IMPORT_ASSIGNAT' => '40.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT']];
        $this->reject($db, ['ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT' => '40.00', 'UUID_PAYMENT' => 'receipt']);
        Assert::same(1, count($db->executions));
        Assert::stringContainsString('FROM payment_allocation', $db->executions[0]['sql']);
        Assert::same('INVOICE_PAYMENT', $db->allocationRows[0]['TIPUS_ASSIGNACIO']);
    }

    public function testDifferentReceiptAmountRejectsBeforeAllocationRead(): void
    {
        $db = new Uc023RecordingPdo();
        $this->reject($db, ['ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT' => '41.00']);
        Assert::same([], $db->executions);
    }

    public function testUnconfirmedReceiptRejectsBeforeAllocationRead(): void
    {
        $db = new Uc023RecordingPdo();
        $this->reject($db, ['ESTAT' => 'PENDING', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT' => '40.00']);
        Assert::same([], $db->executions);
    }

    private function reject(Uc023RecordingPdo $db, array $existing): void
    {
        $service = new PaymentService(new TransactionRunner($db), new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()));
        // Probe the authoritative economic receipt guard, before alias claims.
        // No claim, transaction or query is executed against a database.
        $guard = new \ReflectionMethod($service, 'assertSameEconomicReceipt');
        Assert::throws(SifException::class, fn () => $guard->invoke($service, $db, [
            'movement_type' => 'CHARGE', 'amount' => '40.00', 'inscription_id' => 10,
            'allocations' => [['uuid_factura' => 'invoice', 'amount' => '40.00', 'allocation_type' => 'INSTALLMENT_PAYMENT']],
        ], $existing), 409);
    }
}
