<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\MoneyTrailCoveragePolicy;
use Prisma\Sif\Tests\Support\Assert;

final class MoneyTrailCoveragePolicyTest
{
    public function testCompletePackWithTwoEnrollmentsDoesNotDuplicateBankReceipt(): void
    {
        $result = $this->inspect('CHARGE', '210.00',
            [['IMPORT_ASSIGNAT' => '120.00'], ['IMPORT_ASSIGNAT' => '90.00']],
            [
                ['MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => '120.00'],
                ['MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => '90.00'],
            ]);
        Assert::same('DIRECT_LEDGER_MATCH_ONLY', $result['classification']);
        Assert::same('210.00', $result['attributed_to_enrollment_ledger']);
        Assert::same('EXTERNAL_RECEIPT', $result['money_kind']);
        Assert::same(false, $result['external_provider_confirmation_verified']);
    }

    public function testRefundWithoutSourceEnrollmentIsNotFullyTraced(): void
    {
        $result = $this->inspect('REFUND', '75.00',
            [['IMPORT_ASSIGNAT' => '75.00']], []);
        Assert::same('REVIEW_REQUIRED', $result['classification']);
        Assert::same(['REFUND_WITHOUT_COMPLETE_ENROLLMENT_EXIT'], $result['issues']);
    }

    public function testPaidCompanyInvoiceWithoutEnrollmentLedgerIsVisibleGap(): void
    {
        $result = $this->inspect('CHARGE', '120.00',
            [['IMPORT_ASSIGNAT' => '120.00']], []);
        Assert::same(['CHARGE_WITHOUT_COMPLETE_ENROLLMENT_ALLOCATION'], $result['issues']);
    }

    public function testChargeMismatchInPaymentAllocationIsIndependentlyFlagged(): void
    {
        $result = $this->inspect('CHARGE', '120.00',
            [['IMPORT_ASSIGNAT' => '90.00']],
            [['MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => '120.00']]);
        Assert::same(['PAYMENT_ALLOCATION_MISMATCH'], $result['issues']);
    }

    public function testCreditCompensationIsNotCountedAsNewBankMoney(): void
    {
        $result = $this->inspect('COMPENSATION', '55.00',
            [['IMPORT_ASSIGNAT' => '55.00']],
            [['MOVEMENT_TYPE' => 'COMPENSATION_ALLOCATION', 'IMPORT' => '55.00']]);
        Assert::same('INTERNAL_CREDIT_APPLICATION', $result['money_kind']);
        Assert::same([], $result['issues']);
    }

    public function testWrongMovementTypeOrUnconfirmedRefundNeedsReview(): void
    {
        $result = $this->inspect('REFUND', '30.00',
            [['IMPORT_ASSIGNAT' => '30.00']],
            [['MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => '30.00']],
            'PENDING');
        Assert::same([
            'UNEXPECTED_PAYMENT_LEDGER_MOVEMENT',
            'REFUND_WITHOUT_COMPLETE_ENROLLMENT_EXIT',
            'PAYMENT_NOT_CONFIRMED_IN_SIF',
        ], $result['issues']);
    }

    public function testMoneyWithThreeDecimalsCannotBeRoundedAway(): void
    {
        Assert::throws(SifException::class, fn () => $this->inspect(
            'CHARGE', '1.005', [['IMPORT_ASSIGNAT' => '1.005']], []
        ), 422);
    }

    private function inspect(
        string $type,
        string $amount,
        array $allocations,
        array $movements,
        string $status = 'CONFIRMED'
    ): array {
        foreach ($allocations as &$allocation) {
            $allocation['UUID_PAYMENT'] = 'payment-test';
        }
        unset($allocation);
        foreach ($movements as &$movement) {
            $movement['UUID_PAYMENT'] = 'payment-test';
        }
        unset($movement);
        return (new MoneyTrailCoveragePolicy())->inspect([
            'UUID_PAYMENT' => 'payment-test',
            'TIPUS_MOVIMENT' => $type,
            'ESTAT' => $status,
            'IMPORT' => $amount,
        ], $allocations, $movements);
    }
}
