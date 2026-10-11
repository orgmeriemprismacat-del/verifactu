<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocCancellationExecutionScopeGuard;
use Prisma\Sif\Tests\Support\Assert;

final class UsocCancellationExecutionScopeGuardTest
{
    public function testExplicitCancellationRoleAllowsNoRefundExecution(): void
    {
        (new UsocCancellationExecutionScopeGuard())->assertAllowed(
            $this->actor(['USOC_MANAGE', 'UC013_OPERATOR']),
            $this->config(['cancellation_enabled' => true]),
            $this->request('NO_REFUND', 'DEFER_REFUND')
        );
        Assert::same(true, true);
    }

    public function testGenericUsocManagementRoleCannotExecuteCancellation(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new UsocCancellationExecutionScopeGuard())->assertAllowed(
                $this->actor(['USOC_MANAGE']),
                $this->config(['cancellation_enabled' => true]),
                $this->request('NO_REFUND', 'NO_REFUND')
            ), 403);
    }

    public function testCancellationDisabledByDefaultEvenForWriteRole(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new UsocCancellationExecutionScopeGuard())->assertAllowed(
                $this->actor(['USOC_MANAGE', 'UC013_OPERATOR', 'REFUND_OPERATOR']),
                $this->config(),
                $this->request('REFUND', 'NO_REFUND')
            ), 403);
    }

    public function testRefundRequiresIndependentFlagAndRole(): void
    {
        $actor = $this->actor(['USOC_MANAGE', 'UC013_OPERATOR']);
        $input = $this->request('NO_REFUND', 'refund');

        Assert::throws(SifException::class, fn () =>
            (new UsocCancellationExecutionScopeGuard())->assertAllowed(
                $actor,
                $this->config(['cancellation_enabled' => true]),
                $input
            ), 403);
        Assert::throws(SifException::class, fn () =>
            (new UsocCancellationExecutionScopeGuard())->assertAllowed(
                $actor,
                $this->config([
                    'cancellation_enabled' => true,
                    'refund_registration_enabled' => true,
                ]),
                $input
            ), 403);
    }

    public function testBothSpecificRolesAllowRefundWithoutFiscalRole(): void
    {
        (new UsocCancellationExecutionScopeGuard())->assertAllowed(
            $this->actor(['USOC_MANAGE', 'UC013_OPERATOR', 'REFUND_OPERATOR']),
            $this->config([
                'cancellation_enabled' => true,
                'refund_registration_enabled' => true,
            ]),
            $this->request('NO_REFUND', 'REFUND')
        );
        Assert::same(true, true);
    }

    public function testMissingPayerDecisionIsRejected(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new UsocCancellationExecutionScopeGuard())->assertAllowed(
                $this->actor(['UC013_OPERATOR']),
                $this->config(['cancellation_enabled' => true]),
                ['student' => ['economic_action' => 'NO_REFUND']]
            ), 422);
    }

    public function testMalformedEconomicActionFailsClosed(): void
    {
        $request = $this->request('NO_REFUND', 'NO_REFUND');
        $request['entity']['economic_action'] = ['REFUND'];

        Assert::throws(SifException::class, fn () =>
            (new UsocCancellationExecutionScopeGuard())->assertAllowed(
                $this->actor(['UC013_OPERATOR', 'REFUND_OPERATOR']),
                $this->config([
                    'cancellation_enabled' => true,
                    'refund_registration_enabled' => true,
                ]),
                $request
            ), 422);
    }

    private function actor(array $roles): array
    {
        return ['actor_id' => 'operator-test', 'roles' => $roles];
    }

    private function request(string $student, string $entity): array
    {
        return [
            'student' => ['economic_action' => $student],
            'entity' => ['economic_action' => $entity],
        ];
    }

    private function config(array $overrides = []): array
    {
        return array_merge([
            'cancellation_enabled' => false,
            'cancellation_write_roles' => ['UC013_OPERATOR'],
            'refund_registration_enabled' => false,
            'refund_write_roles' => ['REFUND_OPERATOR'],
        ], $overrides);
    }
}
