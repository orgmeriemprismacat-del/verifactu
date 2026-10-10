<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\EnrollmentCancellationDecisionValidator;
use Prisma\Sif\Tests\Support\Assert;

final class EnrollmentCancellationDecisionValidatorTest
{
    public function testIssuedUnpaidInvoiceStillRequiresFiscalReview(): void
    {
        $caps = (new EnrollmentCancellationDecisionValidator())->capabilities([
            'enrollment_id' => 42,
            'invoice_count' => 1,
            'available_funds' => '0.00',
        ]);

        Assert::same(['NO_RETURN', 'PENDING'], $caps['economic_actions']);
        Assert::same(true, $caps['requires_fiscal_review']);
        Assert::same(
            ['RECTIFICATION_COMPLETED', 'NO_FISCAL_EFFECT', 'PENDING'],
            $caps['fiscal_actions']
        );
    }

    public function testUnpaidInvoiceCannotCreateRefundOrCredit(): void
    {
        $validator = new EnrollmentCancellationDecisionValidator();

        Assert::throws(SifException::class, static function () use ($validator): void {
            $validator->validate([
                'enrollment_id' => 42,
                'invoice_count' => 1,
                'available_funds' => '0.00',
            ], [
                'administrative_reason' => 'Baixa sol·licitada i validada',
                'economic_action' => 'RETURN',
                'fiscal_action' => 'PENDING',
                'fiscal_reason' => 'UC-74 pendent',
            ]);
        }, 422);
    }

    public function testInvoiceCannotBeIgnoredBecausePaymentIsZero(): void
    {
        $validator = new EnrollmentCancellationDecisionValidator();

        Assert::throws(SifException::class, static function () use ($validator): void {
            $validator->validate([
                'enrollment_id' => 42,
                'invoice_count' => 1,
                'available_funds' => '0.00',
            ], [
                'administrative_reason' => 'Baixa sol·licitada i validada',
                'economic_action' => 'NO_RETURN',
                'economic_reason' => 'Sense fons cobrats',
                'fiscal_action' => 'NO_FISCAL_EFFECT',
            ]);
        }, 422);
    }

    public function testPartialDecisionMustResolveAllCanonicalFunds(): void
    {
        $validator = new EnrollmentCancellationDecisionValidator();

        Assert::throws(SifException::class, static function () use ($validator): void {
            $validator->validate([
                'enrollment_id' => 42,
                'invoice_count' => 1,
                'available_funds' => '100.00',
            ], [
                'administrative_reason' => 'Baixa sol·licitada i validada',
                'economic_action' => 'PARTIAL',
                'return_amount' => '25.00',
                'credit_amount' => '25.00',
                'non_return_amount' => '0.00',
                'economic_reason' => 'Resolució parcial',
                'fiscal_action' => 'PENDING',
                'fiscal_reason' => 'UC-74 pendent',
            ]);
        }, 422);
    }

    public function testCompensationCannotPointToSameEnrollment(): void
    {
        $validator = new EnrollmentCancellationDecisionValidator();

        Assert::throws(SifException::class, static function () use ($validator): void {
            $validator->validate([
                'enrollment_id' => 42,
                'invoice_count' => 0,
                'available_funds' => '80.00',
            ], [
                'administrative_reason' => 'Baixa sol·licitada i validada',
                'economic_action' => 'COMPENSATE',
                'target_enrollment_id' => 42,
                'fiscal_action' => 'NO_FISCAL_EFFECT',
            ]);
        }, 422);
    }

    public function testSharedInvoiceAttributionForcesPendingEconomicDecision(): void
    {
        $validator = new EnrollmentCancellationDecisionValidator();

        $caps = $validator->capabilities([
            'enrollment_id' => 42,
            'invoice_count' => 1,
            'available_funds' => '0.00',
            'fund_attribution_review_required' => true,
        ]);

        Assert::same(['PENDING'], $caps['economic_actions']);
        Assert::same(
            true,
            $caps['fund_attribution_review_required']
        );
    }

    public function testReturnRequiresConfirmedExternalEvidence(): void
    {
        $validator = new EnrollmentCancellationDecisionValidator();

        Assert::throws(
            SifException::class,
            static function () use ($validator): void {
                $validator->validate([
                    'enrollment_id' => 42,
                    'invoice_count' => 0,
                    'available_funds' => '80.00',
                ], [
                    'administrative_reason' => 'Baixa validada',
                    'economic_action' => 'RETURN',
                    'fiscal_action' => 'NO_FISCAL_EFFECT',
                ]);
            },
            422
        );
    }

    public function testConfirmedRedsysReturnCanBeRegistered(): void
    {
        $result = (new EnrollmentCancellationDecisionValidator())
            ->validate([
                'enrollment_id' => 42,
                'invoice_count' => 0,
                'available_funds' => '80.00',
            ], [
                'administrative_reason' => 'Baixa validada',
                'economic_action' => 'RETURN',
                'refund_confirmed' => true,
                'refund_method' => 'REDSYS',
                'refund_reference' => 'RDS-RETURN-42',
                'refund_movement_date' => '2026-10-05 00:15:00',
                'fiscal_action' => 'NO_FISCAL_EFFECT',
            ]);

        Assert::same('80.00', $result['return_amount']);
        Assert::same('REDSYS', $result['refund_method']);
        Assert::same(true, $result['refund_confirmed']);
    }

    public function testCompletedRectificationRequiresItsUc74ClassificationEvent(): void
    {
        Assert::throws(SifException::class, static function (): void {
            (new EnrollmentCancellationDecisionValidator())->validate([
                'enrollment_id' => 42,
                'invoice_count' => 1,
                'available_funds' => '0.00',
            ], [
                'administrative_reason' => 'Baixa curs facturat',
                'economic_action' => 'NO_RETURN',
                'economic_reason' => 'Sense cobraments',
                'fiscal_action' => 'RECTIFICATION_COMPLETED',
                'uuid_rectifying_invoice' => 'rectifying-invoice-uuid',
            ]);
        }, 422);
    }

    public function testNoInvoiceAndNoFundsCanResolveWithoutFiscalMutation(): void
    {
        $result = (new EnrollmentCancellationDecisionValidator())->validate([
            'enrollment_id' => 42,
            'invoice_count' => 0,
            'available_funds' => '0.00',
        ], [
            'administrative_reason' => 'Baixa sol·licitada i validada',
            'economic_action' => 'NO_RETURN',
            'economic_reason' => 'Sense fons cobrats',
            'fiscal_action' => 'NO_FISCAL_EFFECT',
        ]);

        Assert::same('NO_RETURN', $result['economic_action']);
        Assert::same('NO_FISCAL_EFFECT', $result['fiscal_action']);
        Assert::same(false, $result['requires_review']);
    }
}
