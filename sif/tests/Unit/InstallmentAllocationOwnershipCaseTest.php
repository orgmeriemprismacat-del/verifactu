<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\ManualInstallmentPaymentPayloadBuilder;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Uc023RecordingPdo;

final class InstallmentAllocationOwnershipCaseTest
{
    public function testEveryValidatorRecognizedInstallmentChecksOwnershipWithoutChangingPayload(): void
    {
        $repository = new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator());
        // Target the exact guard called by createPayment, before its INSERT.
        // This is a unit boundary probe, not a MySQL transaction test.
        $guard = new \ReflectionMethod($repository, 'assertInstallmentAllocationsAllowed');
        foreach (['INSTALLMENT_PAYMENT', 'installment_payment', 'Installment_Payment', ' INSTALLMENT_PAYMENT '] as $type) {
            $payload = (new ManualInstallmentPaymentPayloadBuilder())->forExistingInvoice(
                '11111111-1111-4111-8111-111111111111',
                ['amount' => '40.00', 'movement_date' => '2026-06-12', 'id_insc' => 999, 'user' => 'adam']
            );
            $payload['allocations'][0]['allocation_type'] = $type;
            (new PaymentPayloadValidator())->validate($payload);
            $before = $payload;
            $db = new Uc023RecordingPdo();
            Assert::throws(SifException::class, static fn () => $guard->invoke($repository, $db, $payload), 409);
            Assert::same($before, $payload);
            Assert::same(2, count($db->executions));
            Assert::stringContainsString('FOR UPDATE', $db->executions[0]['sql']);
            Assert::same(['11111111-1111-4111-8111-111111111111', 999], $db->executions[1]['params']);
            foreach ($db->executions as $execution) {
                Assert::same(1, preg_match('/^\s*SELECT\b/i', $execution['sql']));
            }
        }
    }
    public function testInstallmentDoesNotAllowRefundOrCompensationMovement(): void
    {
        $repository = new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator());
        $guard = new \ReflectionMethod($repository, 'assertInstallmentAllocationsAllowed');
        foreach (['REFUND', 'COMPENSATION'] as $movement) {
            $payload = (new ManualInstallmentPaymentPayloadBuilder())->forExistingInvoice(
                '11111111-1111-4111-8111-111111111111',
                ['amount' => '40.00', 'movement_date' => '2026-06-12', 'id_insc' => 10, 'user' => 'adam']
            );
            $payload['movement_type'] = $movement;
            $db = new Uc023RecordingPdo();
            Assert::throws(
                SifException::class,
                static fn () => $guard->invoke($repository, $db, $payload),
                422
            );
            Assert::same([], $db->executions);
        }
    }

}
