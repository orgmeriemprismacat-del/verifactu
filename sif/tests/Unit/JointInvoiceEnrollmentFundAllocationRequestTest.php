<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Service\JointInvoiceEnrollmentFundAllocationService;
use Prisma\Sif\Tests\Support\Assert;

final class JointInvoiceEnrollmentFundAllocationRequestTest
{
    private function service(): JointInvoiceEnrollmentFundAllocationService
    {
        return new JointInvoiceEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );
    }

    public function testAcceptsDeterministicSplitOfOneCompanyPayment(): void
    {
        Assert::same([11 => '90.25', 12 => '59.75'], $this->service()->validateRequest(
            [12 => '59.75', 11 => '90.25'], '150.00'
        ));
    }

    public function testRejectsTotalDifferentFromOnePayment(): void
    {
        Assert::throws(SifException::class, fn () => $this->service()->validateRequest(
            [11 => '90.25', 12 => '59.75'], '151.00'
        ), 409);
    }

    public function testRejectsDuplicateNormalizedEnrollmentId(): void
    {
        Assert::throws(SifException::class, fn () => $this->service()->validateRequest(
            ['11' => '20.00', '011' => '10.00'], '30.00'
        ), 422);
    }

    public function testRejectsNegativeOrZeroParticipantAllocation(): void
    {
        foreach (['0.00', '-1.00'] as $invalid) {
            Assert::throws(SifException::class, fn () => $this->service()->validateRequest(
                [11 => $invalid], '10.00'
            ), 422);
        }
    }

    public function testRejectsSubCentAllocation(): void
    {
        Assert::throws(SifException::class, fn () => $this->service()->validateRequest(
            [11 => '10.001'], '10.00'
        ), 422);
    }

    public function testRequiresAtLeastOneParticipant(): void
    {
        Assert::throws(SifException::class, fn () => $this->service()->validateRequest([], '10.00'), 422);
    }
}
