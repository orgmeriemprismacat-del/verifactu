<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\DebtClaimPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class DebtClaimPolicyTest
{
    public function testDefaulterRepeatRequiresThirtyDays(): void
    {
        $policy = new DebtClaimPolicy('UC012-TEST-V1', 30);
        $tz = new \DateTimeZone('Europe/Madrid');
        $now = new \DateTimeImmutable('2026-10-08 09:00:00', $tz);
        $context = [
            'enrollment_state' => 'M',
            'pending_amount' => '25.00',
            'reason_code' => 'DEFAULTER_REPEAT',
        ];

        $blocked = $policy->evaluate(
            'DEFAULTER',
            new \DateTimeImmutable('2026-09-20 09:00:00', $tz),
            false,
            $now,
            $context
        );
        Assert::same(false, $blocked['allowed']);
        Assert::same('REPEAT_WINDOW_NOT_REACHED', $blocked['reason']);
        Assert::same(
            '2026-10-20 09:00:00.000000',
            $blocked['next_action_at']
        );

        $allowed = $policy->evaluate(
            'DEFAULTER',
            new \DateTimeImmutable('2026-09-01 09:00:00', $tz),
            false,
            $now,
            $context
        );
        Assert::same(true, $allowed['allowed']);
        Assert::same('REPEAT_WINDOW_REACHED', $allowed['reason']);
    }

    public function testExtensionBlocksBeforeAnyOtherRule(): void
    {
        $policy = new DebtClaimPolicy('UC012-TEST-V1', 30);
        $result = $policy->evaluate(
            'FIRST',
            null,
            true,
            new \DateTimeImmutable(
                '2026-10-08 09:00:00',
                new \DateTimeZone('Europe/Madrid')
            )
        );

        Assert::same(false, $result['allowed']);
        Assert::same('EXTENSION_ACTIVE', $result['reason']);
    }

    public function testFirstClaimMirrorsLegacyEligibility(): void
    {
        $policy = new DebtClaimPolicy('UC012-TEST-V1', 30);
        $now = new \DateTimeImmutable(
            '2026-10-08 09:00:00',
            new \DateTimeZone('Europe/Madrid')
        );
        $base = [
            'enrollment_state' => '1',
            'course_start_at' => '2026-10-01 00:00:00',
            'enrollment_at' => '2026-10-04 00:00:00',
            'pending_amount' => '80.00',
            'paid_amount' => '0.00',
            'has_previous_claim' => false,
        ];

        $allowed = $policy->evaluate(
            'FIRST',
            null,
            false,
            $now,
            $base
        );
        Assert::same(true, $allowed['allowed']);
        Assert::same('FIRST_WINDOW_REACHED', $allowed['reason']);

        $paid = $policy->evaluate(
            'FIRST',
            null,
            false,
            $now,
            array_merge($base, ['paid_amount' => '5.00'])
        );
        Assert::same(false, $paid['allowed']);
        Assert::same('FIRST_REQUIRES_ZERO_PAYMENT', $paid['reason']);

        $claimed = $policy->evaluate(
            'FIRST',
            null,
            false,
            $now,
            array_merge($base, ['has_previous_claim' => true])
        );
        Assert::same(false, $claimed['allowed']);
        Assert::same('FIRST_ALREADY_CLAIMED', $claimed['reason']);

        $tooEarly = $policy->evaluate(
            'FIRST',
            null,
            false,
            $now,
            array_merge(
                $base,
                ['course_start_at' => '2026-10-05 00:00:00']
            )
        );
        Assert::same(false, $tooEarly['allowed']);
        Assert::same('FIRST_WINDOW_NOT_REACHED', $tooEarly['reason']);
    }

    public function testCourseEndWindowAndDuplicateGuardMirrorLegacy(): void
    {
        $policy = new DebtClaimPolicy('UC012-TEST-V1', 30);
        $now = new \DateTimeImmutable(
            '2026-10-08 09:00:00',
            new \DateTimeZone('Europe/Madrid')
        );
        $base = [
            'enrollment_state' => '1',
            'course_end_at' => '2026-10-08 00:00:00',
            'pending_amount' => '20.00',
            'course_end_claimed' => false,
        ];

        $allowed = $policy->evaluate(
            'COURSE_END',
            null,
            false,
            $now,
            $base
        );
        Assert::same(true, $allowed['allowed']);
        Assert::same('COURSE_END_WINDOW_OPEN', $allowed['reason']);

        $duplicate = $policy->evaluate(
            'COURSE_END',
            null,
            false,
            $now,
            array_merge($base, ['course_end_claimed' => true])
        );
        Assert::same(false, $duplicate['allowed']);
        Assert::same(
            'COURSE_END_ALREADY_CLAIMED',
            $duplicate['reason']
        );

        $expired = $policy->evaluate(
            'COURSE_END',
            null,
            false,
            $now,
            array_merge(
                $base,
                ['course_end_at' => '2026-09-30 00:00:00']
            )
        );
        Assert::same(false, $expired['allowed']);
        Assert::same('COURSE_END_WINDOW_EXPIRED', $expired['reason']);
    }

    public function testFinalClaimRequiresEightDaysAfterCourseEnd(): void
    {
        $policy = new DebtClaimPolicy('UC012-TEST-V1', 30);
        $now = new \DateTimeImmutable(
            '2026-10-08 09:00:00',
            new \DateTimeZone('Europe/Madrid')
        );
        $base = [
            'enrollment_state' => '1',
            'pending_amount' => '20.00',
        ];

        $allowed = $policy->evaluate(
            'FINAL',
            null,
            false,
            $now,
            array_merge(
                $base,
                ['course_end_at' => '2026-09-30 00:00:00']
            )
        );
        Assert::same(true, $allowed['allowed']);
        Assert::same('FINAL_WINDOW_REACHED', $allowed['reason']);

        $blocked = $policy->evaluate(
            'FINAL',
            null,
            false,
            $now,
            array_merge(
                $base,
                ['course_end_at' => '2026-10-01 00:00:00']
            )
        );
        Assert::same(false, $blocked['allowed']);
        Assert::same('FINAL_WINDOW_NOT_REACHED', $blocked['reason']);
    }

    public function testNoOutstandingDebtBlocksEveryStage(): void
    {
        $policy = new DebtClaimPolicy('UC012-TEST-V1', 30);
        $result = $policy->evaluate(
            'DEFAULTER',
            new \DateTimeImmutable(
                '2026-08-01 00:00:00',
                new \DateTimeZone('Europe/Madrid')
            ),
            false,
            new \DateTimeImmutable(
                '2026-10-08 09:00:00',
                new \DateTimeZone('Europe/Madrid')
            ),
            [
                'enrollment_state' => 'M',
                'pending_amount' => '0.00',
                'reason_code' => 'DEFAULTER_REPEAT',
            ]
        );

        Assert::same(false, $result['allowed']);
        Assert::same('NO_OUTSTANDING_DEBT', $result['reason']);
    }

    public function testDefaulterRequiresMorosityStatePreviousNoticeAndBranch(): void
    {
        $policy = new DebtClaimPolicy('UC012-TEST-V1', 30);
        $tz = new \DateTimeZone('Europe/Madrid');
        $now = new \DateTimeImmutable('2026-10-08 09:00:00', $tz);

        $missingPrevious = $policy->evaluate(
            'DEFAULTER',
            null,
            false,
            $now,
            [
                'enrollment_state' => 'M',
                'pending_amount' => '10.00',
                'reason_code' => 'DEFAULTER_REPEAT',
            ]
        );
        Assert::same(false, $missingPrevious['allowed']);
        Assert::same(
            'PREVIOUS_NOTICE_REQUIRED',
            $missingPrevious['reason']
        );

        $wrongState = $policy->evaluate(
            'DEFAULTER',
            new \DateTimeImmutable('2026-08-01', $tz),
            false,
            $now,
            [
                'enrollment_state' => '1',
                'pending_amount' => '10.00',
                'reason_code' => 'DEFAULTER_REPEAT',
            ]
        );
        Assert::same(false, $wrongState['allowed']);
        Assert::same(
            'DEFAULTER_STATE_REQUIRED',
            $wrongState['reason']
        );

        $wrongCertificateBranch = $policy->evaluate(
            'DEFAULTER',
            new \DateTimeImmutable('2026-08-01', $tz),
            false,
            $now,
            [
                'enrollment_state' => 'M',
                'pending_amount' => '10.00',
                'reason_code' => 'DEFAULTER_STUDENT_NO_CERT',
                'payer_type' => 'INDIVIDUAL',
                'certificate_present' => true,
            ]
        );
        Assert::same(false, $wrongCertificateBranch['allowed']);
        Assert::same(
            'DEFAULTER_NO_CERT_REQUIRED',
            $wrongCertificateBranch['reason']
        );
    }
}
