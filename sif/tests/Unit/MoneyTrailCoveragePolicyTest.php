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
        Assert::same(['INVOICE_FUND_ALLOCATION_MISMATCH', 'REFUND_WITHOUT_COMPLETE_ENROLLMENT_EXIT'], $result['issues']);
    }

    public function testPaidCompanyInvoiceWithoutEnrollmentLedgerIsVisibleGap(): void
    {
        $result = $this->inspect('CHARGE', '120.00',
            [['IMPORT_ASSIGNAT' => '120.00']], []);
        Assert::same(['CHARGE_WITHOUT_COMPLETE_ENROLLMENT_ALLOCATION', 'INVOICE_FUND_ALLOCATION_MISMATCH'], $result['issues']);
    }

    public function testChargeMismatchInPaymentAllocationIsIndependentlyFlagged(): void
    {
        $result = $this->inspect('CHARGE', '120.00',
            [['IMPORT_ASSIGNAT' => '90.00']],
            [['MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => '120.00']]);
        Assert::same(['INVOICE_FUND_ALLOCATION_MISMATCH', 'PAYMENT_ALLOCATION_MISMATCH'], $result['issues']);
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
            'INVOICE_FUND_ALLOCATION_MISMATCH',
            'PAYMENT_NOT_CONFIRMED_IN_SIF',
            'REFUND_WITHOUT_COMPLETE_ENROLLMENT_EXIT',
            'UNEXPECTED_PAYMENT_LEDGER_MOVEMENT',
        ], $result['issues']);
    }

    public function testSameTotalButFundAttributedToWrongUsocPayerInvoice(): void
    {
        $result = $this->inspect('CHARGE', '75.00',
            [['UUID_FACTURA' => 'invoice-student', 'IMPORT_ASSIGNAT' => '75.00']],
            [[
                'UUID_FACTURA' => 'invoice-entity',
                'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION',
                'IMPORT' => '75.00',
            ]]
        );
        Assert::same('75.00', $result['attributed_to_enrollment_ledger']);
        Assert::same([
            'FUND_REFERENCES_OTHER_INVOICE',
            'INVOICE_FUND_ALLOCATION_MISMATCH',
        ], $result['issues']);
        Assert::same('REVIEW_REQUIRED', $result['classification']);
    }

    public function testRefundWithoutInvoiceLinkCannotBeDeclaredFullyTraceable(): void
    {
        $result = $this->inspect('REFUND', '10.00',
            [['IMPORT_ASSIGNAT' => '10.00']],
            [[
                'UUID_FACTURA' => '',
                'MOVEMENT_TYPE' => 'REFUND_EXIT',
                'IMPORT' => '10.00',
            ]]
        );
        Assert::same([
            'FUND_MOVEMENT_WITHOUT_INVOICE_CONTEXT',
            'INVOICE_FUND_ALLOCATION_MISMATCH',
        ], $result['issues']);
    }

    public function testRefundWithNoSourceEnrollmentEvenWhenAmountsMatch(): void
    {
        $result = $this->inspect('REFUND', '25.00',
            [['IMPORT_ASSIGNAT' => '25.00']],
            [[
                'ID_INSC_ORIGEN' => 0,
                'MOVEMENT_TYPE' => 'REFUND_EXIT',
                'IMPORT' => '25.00',
            ]]
        );
        Assert::same(['REFUND_WITHOUT_SOURCE_ENROLLMENT'], $result['issues']);
    }

    public function testGiftRedemptionReusesOriginalChargeAsValueNotSecondReceipt(): void
    {
        $result = $this->inspect('CHARGE', '75.00',
            [['UUID_FACTURA' => 'gift-purchase-invoice', 'IMPORT_ASSIGNAT' => '75.00']],
            [[
                'IDEMPOTENCY_KEY' => 'FUND|GIFT|ENTITLEMENT:gift-right-1|INSC:880',
                'UUID_FACTURA' => '',
                'MOVEMENT_TYPE' => 'COMPENSATION_ALLOCATION',
                'IMPORT' => '75.00',
                'ID_INSC_DESTI' => 880,
            ]]
        );
        Assert::same('EXTERNAL_RECEIPT', $result['money_kind']);
        Assert::same('0.00', $result['attributed_to_enrollment_ledger']);
        Assert::same('75.00', $result['gift_value_applied_to_enrollment_unverified']);
        Assert::same(['GIFT_ENTITLEMENT_ORIGIN_REQUIRES_VERIFICATION'], $result['issues']);
        Assert::same('REVIEW_REQUIRED', $result['classification']);
    }

    public function testAnonymousCompensationOnChargeIsNotAcceptedAsGiftProof(): void
    {
        $result = $this->inspect('CHARGE', '75.00',
            [['IMPORT_ASSIGNAT' => '75.00']],
            [[
                'IDEMPOTENCY_KEY' => 'SOMETHING|ELSE',
                'MOVEMENT_TYPE' => 'COMPENSATION_ALLOCATION',
                'IMPORT' => '75.00',
            ]]
        );
        Assert::same('0.00', $result['gift_value_applied_to_enrollment_unverified']);
        Assert::same([
            'CHARGE_WITHOUT_COMPLETE_ENROLLMENT_ALLOCATION',
            'INVOICE_FUND_ALLOCATION_MISMATCH',
            'UNEXPECTED_PAYMENT_LEDGER_MOVEMENT',
        ], $result['issues']);
    }

    public function testSameBankChargeCannotBackTwoIndependentGiftAndCourseLots(): void
    {
        $result = $this->inspect('CHARGE', '100.00',
            [['UUID_FACTURA' => 'invoice-gift', 'IMPORT_ASSIGNAT' => '100.00']],
            [
                [
                    'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION',
                    'UUID_FACTURA' => 'invoice-gift',
                    'IMPORT' => '100.00',
                ],
                [
                    'MOVEMENT_TYPE' => 'COMPENSATION_ALLOCATION',
                    'IDEMPOTENCY_KEY' => 'FUND|GIFT|ENTITLEMENT:gift-1|INSC:2',
                    'UUID_FACTURA' => '',
                    'IMPORT' => '100.00',
                ],
            ]
        );
        Assert::same('REVIEW_REQUIRED', $result['classification']);
        Assert::same([
            'GIFT_ENTITLEMENT_ORIGIN_REQUIRES_VERIFICATION',
            'ORIGIN_CHARGE_DOUBLE_ALLOCATED_TO_GIFT_AND_ENROLLMENT',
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
            $allocation['UUID_PAYMENT'] = $allocation['UUID_PAYMENT'] ?? 'payment-test';
            $allocation['UUID_FACTURA'] = $allocation['UUID_FACTURA'] ?? 'invoice-test';
        }
        unset($allocation);
        foreach ($movements as &$movement) {
            $movement['UUID_PAYMENT'] = $movement['UUID_PAYMENT'] ?? 'payment-test';
            $movement['UUID_FACTURA'] = $movement['UUID_FACTURA'] ?? 'invoice-test';
            $kind = $movement['MOVEMENT_TYPE'] ?? '';
            if ($kind === 'REFUND_EXIT') {
                $movement['ID_INSC_ORIGEN'] = $movement['ID_INSC_ORIGEN'] ?? 880;
            } else {
                $movement['ID_INSC_DESTI'] = $movement['ID_INSC_DESTI'] ?? 880;
            }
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
