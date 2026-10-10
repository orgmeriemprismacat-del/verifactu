<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\NovicePromotionSecretaryNotificationPlan;
use Prisma\Sif\Tests\Support\Assert;

final class NovicePromotionSecretaryNotificationPlanTest
{
    private const OP = '12345678-1234-4321-8888-123456789abc';

    public function testMakesTwoDistinctDeterministicIntentsWithoutExposingAddresses(): void
    {
        $plan = new NovicePromotionSecretaryNotificationPlan();
        $first = $plan->build(self::OP, 10, 'VALIDATED', ' Pupil@Example.test ', 'TEAM@example.test');
        $replay = $plan->build(strtoupper(self::OP), 10, 'validated', 'pupil@example.test', 'team@example.test');

        Assert::same($first, $replay);
        Assert::same(2, count($first));
        Assert::same('ALUMNE', $first[0]['recipient_type']);
        Assert::same('SECRETARIA', $first[1]['recipient_type']);
        Assert::same('NOTIFY|UC111|DECISION|' . self::OP . '|ALUMNE', $first[0]['idempotency_key']);
        Assert::same('NOTIFY|UC111|DECISION|' . self::OP . '|SECRETARIA', $first[1]['idempotency_key']);
        Assert::same('NOVICE_DECISION_VALIDATED_ALUMNE', $first[0]['template_code']);
        Assert::same('NOVICE_DECISION_VALIDATED_SECRETARIA', $first[1]['template_code']);
        Assert::same(hash('sha256', 'pupil@example.test'), $first[0]['recipient_hash']);
        Assert::same(hash('sha256', 'team@example.test'), $first[1]['recipient_hash']);

        $serialized = json_encode($first, JSON_THROW_ON_ERROR);
        Assert::same(false, str_contains($serialized, 'pupil@example.test'));
        Assert::same(false, str_contains($serialized, 'team@example.test'));
        Assert::same(false, str_contains($serialized, 'TOKEN_CIPHERTEXT'));
    }

    public function testRejectedDecisionSelectsSeparateTemplatesButSameImmutableRecipientKeys(): void
    {
        $plan = new NovicePromotionSecretaryNotificationPlan();
        $approved = $plan->build(self::OP, 10, 'VALIDATED', 'a@example.test', 's@example.test');
        $rejected = $plan->build(self::OP, 10, 'REJECTED', 'a@example.test', 's@example.test');

        Assert::same($approved[0]['idempotency_key'], $rejected[0]['idempotency_key']);
        Assert::same('NOVICE_DECISION_REJECTED_ALUMNE', $rejected[0]['template_code']);
        Assert::same('REJECTED', $rejected[0]['payload']['decision']);
    }

    public function testFailsClosedOnUncommittedDecisionInvalidOriginAndRecipients(): void
    {
        $plan = new NovicePromotionSecretaryNotificationPlan();
        foreach ([
            ['bad', 10, 'VALIDATED', 'a@example.test', 's@example.test'],
            [self::OP, 0, 'VALIDATED', 'a@example.test', 's@example.test'],
            [self::OP, 10, 'PENDING', 'a@example.test', 's@example.test'],
            [self::OP, 10, 'VALIDATED', 'not-email', 's@example.test'],
            [self::OP, 10, 'VALIDATED', 'a@example.test', 'not-email'],
        ] as $args) {
            Assert::throws(\InvalidArgumentException::class, static fn () => $plan->build(...$args));
        }
    }
}
