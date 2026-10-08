<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class UsocCourseChangeContractTest
{
    public function testValidatedUsocUsesServerSidePricingAndExactFrozenTarget(): void
    {
        $root = dirname(__DIR__, 3);
        $endpoint = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php'
        );
        $resolver = file_get_contents(
            $root . '/codi-drive/intranet-actual/LegacyUsocCourseChangePricingResolver.php'
        );

        if ($endpoint === false || $resolver === false) {
            Assert::fail('Could not read USOC course change pricing boundary');
        }

        Assert::stringContainsString('LegacyUsocCourseChangePricingResolver', $endpoint);
        Assert::stringContainsString('normalizeUc013CourseChangeMoney(', $endpoint);
        Assert::stringContainsString("'target_student_total'", $endpoint);
        Assert::stringContainsString("'target_student_course_amount'", $endpoint);
        Assert::stringContainsString("'management_fee'", $endpoint);
        Assert::same(false, str_contains($resolver, 'number_format((float)'));
    }

    public function testLegacyProjectionDoesNotCopyRealPaidFunds(): void
    {
        $root = dirname(__DIR__, 3);
        $endpoint = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php'
        );

        if ($endpoint === false) {
            Assert::fail('Could not read USOC course change endpoint');
        }

        $academic = strpos($endpoint, 'realitzarCanviCurs_modalCanviCurs(');
        $paidZero = strpos($endpoint, "'0.00'", $academic ?: 0);
        $targetTotal = strpos($endpoint, '$targetStudentTotal', $paidZero ?: 0);
        $sifManaged = strpos($endpoint, 'true', $targetTotal ?: 0);

        Assert::same(true, is_int($academic));
        Assert::same(true, is_int($paidZero));
        Assert::same(true, is_int($targetTotal));
        Assert::same(true, is_int($sifManaged));
        Assert::same(true, $academic < $paidZero && $paidZero < $targetTotal);
    }

    public function testDestinationInvoicesAreValidatedBeforeSourceRectification(): void
    {
        $root = dirname(__DIR__, 3);
        $executor = file_get_contents(
            $root . '/sif/src/Service/UsocCourseChangeExecutionService.php'
        );
        $policy = file_get_contents(
            $root . '/sif/src/Service/OfficialAeatInvoicePayloadPolicy.php'
        );

        if ($executor === false || $policy === false) {
            Assert::fail('Could not read official AEAT course-change contract files');
        }

        $validateAt = strpos($executor, 'validateIssuePayload($studentPayload)');
        $rectifyAt = strpos($executor, '$studentRectification = $this->rectifySource(');

        Assert::same(true, is_int($validateAt));
        Assert::same(true, is_int($rectifyAt));
        Assert::same(true, $validateAt < $rectifyAt);
        Assert::stringContainsString('assertDerivedSnapshotShape', $policy);
        Assert::stringContainsString('RecordFactory', $policy);
    }

    public function testCompensationUsesExactAuditableFunds(): void
    {
        $root = dirname(__DIR__, 3);
        $repository = file_get_contents(
            $root . '/sif/src/Repository/EnrollmentFundMovementRepository.php'
        );

        if ($repository === false) {
            Assert::fail('Could not read EnrollmentFundMovementRepository');
        }

        Assert::stringContainsString('use Prisma\\Sif\\Domain\\DecimalAmount;', $repository);
        Assert::stringContainsString(
            'public function insertOrReuseCompensationAllocation(',
            $repository
        );
        Assert::stringContainsString(
            "['CHARGE', 'COMPENSATION']",
            $repository
        );
        Assert::stringContainsString(
            'Compensation allocation requires confirmed traceable origin funds',
            $repository
        );
        Assert::stringContainsString('DecimalAmount::normalize($value)', $repository);
    }

    public function testSifModelsEntityPartAsIndependentUsocAmount(): void
    {
        $root = dirname(__DIR__, 3);
        $builder = file_get_contents(
            $root . '/sif/src/Service/LegacyUsocInvoicePayloadBuilder.php'
        );

        if ($builder === false) {
            Assert::fail('Could not read LegacyUsocInvoicePayloadBuilder');
        }

        Assert::stringContainsString(
            '$baseCents = $studentCents + $discountCents;',
            $builder
        );
        Assert::stringContainsString(
            "'discount_origin'] = 'USOC'",
            $builder
        );
        Assert::stringContainsString(
            'USOC snapshot entity amount does not match invoice discount',
            $builder
        );
    }
}
