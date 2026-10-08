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

        $blocked = $policy->evaluate(
            'DEFAULTER',
            new \DateTimeImmutable('2026-09-20 09:00:00', $tz),
            false,
            $now
        );
        Assert::same(false, $blocked['allowed']);
        Assert::same('REPEAT_WINDOW_NOT_REACHED', $blocked['reason']);
        Assert::same('2026-10-20 09:00:00.000000', $blocked['next_action_at']);

        $allowed = $policy->evaluate(
            'DEFAULTER',
            new \DateTimeImmutable('2026-09-01 09:00:00', $tz),
            false,
            $now
        );
        Assert::same(true, $allowed['allowed']);
        Assert::same('REPEAT_WINDOW_REACHED', $allowed['reason']);
    }

    public function testExtensionBlocksEveryNoticeStage(): void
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

    public function testUnspecifiedStageTimingRemainsManual(): void
    {
        $policy = new DebtClaimPolicy('UC012-TEST-V1', 30);
        $result = $policy->evaluate(
            'FINAL',
            null,
            false,
            new \DateTimeImmutable(
                '2026-10-08 09:00:00',
                new \DateTimeZone('Europe/Madrid')
            )
        );

        Assert::same(true, $result['allowed']);
        Assert::same('MANUAL_TRIGGER', $result['reason']);
    }
}
