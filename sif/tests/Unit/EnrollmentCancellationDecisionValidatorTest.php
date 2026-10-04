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
