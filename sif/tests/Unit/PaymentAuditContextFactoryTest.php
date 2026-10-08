<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentAuditContextFactoryTest
{
    public function testUsesEffectiveAuthorizedRoleWhenActorHasMultipleRoles(): void
    {
        $context = (new PaymentAuditContextFactory())->build(
            ['env' => 'test'],
            [
                'actor_id' => 'meriem',
                'roles' => ['CONSULTA', 'FACTURACIO'],
                'effective_role' => 'FACTURACIO',
                'request_id' => '11111111-1111-4111-8111-111111111111',
            ],
            [
                'source_channel' => 'INTRANET',
                'idempotency_key' => 'UC002|ROLE|001',
            ],
            'CREATE'
        );

        Assert::same('FACTURACIO', $context['actor_role']);
        Assert::same('HUMAN', $context['actor_type']);
        Assert::same('meriem', $context['actor_id']);
    }

    public function testRejectsEffectiveRoleOutsideAuthenticatedRoles(): void
    {
        Assert::throws(
            \RuntimeException::class,
            fn () => (new PaymentAuditContextFactory())->build(
                ['env' => 'test'],
                [
                    'actor_id' => 'meriem',
                    'roles' => ['CONSULTA'],
                    'effective_role' => 'FACTURACIO',
                    'request_id' => '22222222-2222-4222-8222-222222222222',
                ],
                ['source_channel' => 'INTRANET'],
                'CREATE'
            )
        );
    }

    public function testPreservesCanonicalNonIntranetChannel(): void
    {
        $context = (new PaymentAuditContextFactory())->build(
            ['env' => 'test'],
            [
                'actor_id' => 'worker',
                'roles' => ['SYSTEM'],
                'request_id' => '44444444-4444-4444-8444-444444444444',
            ],
            ['source_channel' => 'SCHEDULED_PROCESS'],
            'CREATE'
        );

        Assert::same('SCHEDULED_PROCESS', $context['source_channel']);
        Assert::same('PROCESS', $context['actor_type']);
    }

    public function testFallsBackToFirstRoleWhenNoEffectiveRoleWasResolved(): void
    {
        $context = (new PaymentAuditContextFactory())->build(
            ['env' => 'test'],
            [
                'actor_id' => 'meriem',
                'roles' => ['CONSULTA', 'FACTURACIO'],
                'request_id' => '33333333-3333-4333-8333-333333333333',
            ],
            ['source_channel' => 'INTRANET'],
            'ACCESS_DENIED',
            null,
            'UC002_ACCESS_DENIED'
        );

        Assert::same('CONSULTA', $context['actor_role']);
        Assert::same('UC002_ACCESS_DENIED', $context['reason_code']);
    }
}
