<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\PaymentOutcomeMapper;

final class PaymentAuditFieldLimitsTest
{
    public function testValidBoundaries(): void
    {
        $event = (new PaymentAuditContextFactory())->build(
            ['env' => 'test'],
            ['request_id' => str_repeat('R', 120), 'actor_id' => str_repeat('A', 120), 'roles' => [str_repeat('X', 80)]],
            ['correlation_id' => str_repeat('C', 120), 'idempotency_key' => str_repeat('I', 120), 'causation_id' => str_repeat('K', 120)],
            'CREATE',
            'SIF_API',
            str_repeat('E', 80)
        );
        if ($event['request_id'] !== str_repeat('R', 120) || $event['reason_code'] !== str_repeat('E', 80)) {
            throw new \RuntimeException('Valid audit boundaries were not preserved');
        }
    }

    public function testInvalidOptionalFieldsAreRejected(): void
    {
        foreach (['idempotency_key', 'causation_id'] as $field) {
            foreach ([str_repeat('Z', 121), [], ''] as $invalid) {
                $this->expectFailure(
                    ['request_id' => 'req-1'],
                    [$field => $invalid]
                );
            }
        }
        $this->expectFailure(['request_id' => 'req-1', 'actor_id' => str_repeat('A', 121)], []);
        $this->expectFailure(['request_id' => 'req-1', 'roles' => [str_repeat('R', 81)]], []);
    }

    public function testOptionalActorAndReasonBoundaries(): void
    {
        $this->expectFailure(
            ['request_id' => 'req-1', 'actor_id' => []],
            []
        );
        $this->expectFailure(
            ['request_id' => 'req-1', 'actor_id' => ''],
            []
        );
        $this->expectFailure(
            ['request_id' => 'req-1'],
            [],
            str_repeat('E', 81)
        );
    }

    public function testEmptyAuthenticatedRoleCanBeAuditedAsNull(): void
    {
        $event = (new PaymentAuditContextFactory())->build(
            ['env' => 'test'],
            ['request_id' => 'req-unauthorized', 'roles' => ['']],
            [],
            'ACCESS_DENIED',
            'SIF_API',
            'UC002_ACCESS_DENIED'
        );
        if ($event['actor_role'] !== null
            || $event['action'] !== 'ACCESS_DENIED'
            || $event['reason_code'] !== 'UC002_ACCESS_DENIED') {
            throw new \RuntimeException('Unauthorized audit event has invalid nullable role');
        }
    }

    public function testOptionalNullFieldsAreAllowed(): void
    {
        $event = (new PaymentAuditContextFactory())->build(
            ['env' => 'test'],
            ['request_id' => 'req-1', 'actor_id' => null],
            ['idempotency_key' => null, 'causation_id' => null],
            'CREATE'
        );
        foreach (['payment_idempotency_key', 'causation_id', 'actor_id', 'actor_role', 'reason_code'] as $key) {
            if ($event[$key] !== null) {
                throw new \RuntimeException('Expected nullable audit field: ' . $key);
            }
        }
    }

    public function testRequiredIdentifiersAreBounded(): void
    {
        $this->expectFailure(['request_id' => str_repeat('R', 121)], []);
        $this->expectFailure(['request_id' => 'req-1'], ['correlation_id' => str_repeat('C', 121)]);
        $this->expectFailure(['request_id' => 123], []);
    }

    public function testAuditUsesEffectiveAuthorizedRoleInsteadOfFirstRole(): void
    {
        $event = (new PaymentAuditContextFactory())->build(
            ['env' => 'test'],
            [
                'request_id' => 'request-multi-role',
                'roles' => ['AUDITOR', 'PAYMENT_WRITER'],
                'effective_role' => 'PAYMENT_WRITER',
                'actor_id' => 'actor-1',
            ],
            [],
            'CREATE'
        );
        if ($event['actor_role'] !== 'PAYMENT_WRITER') {
            throw new \RuntimeException('Payment audit did not record effective authorized role');
        }
    }

    public function testAuditRejectsEffectiveRoleNotGrantedToActor(): void
    {
        $this->expectFailure(
            [
                'request_id' => 'request-invalid-role',
                'roles' => ['AUDITOR'],
                'effective_role' => 'PAYMENT_WRITER',
            ],
            []
        );
    }

    public function testInvalidAuditFieldsAreValidationErrorsNotServerFailures(): void
    {
        $mapper = new PaymentOutcomeMapper();
        try {
            (new PaymentAuditContextFactory())->build(
                ['env' => 'test'],
                ['request_id' => 'req-1'],
                ['idempotency_key' => str_repeat('I', 121)],
                'CREATE'
            );
            throw new \LogicException('Expected validation exception');
        } catch (SifException $exception) {
            if ($mapper->status($exception) !== 422
                || $mapper->failure($exception) !== 'ERROR'
                || $mapper->publicMessage($exception) !== $exception->getMessage()) {
                throw new \RuntimeException('Invalid audit field was reported as an internal server failure');
            }
        }
    }

    private function expectFailure(array $actor, array $payload, ?string $reasonCode = null): void
    {
        try {
            (new PaymentAuditContextFactory())->build(['env' => 'test'], $actor, $payload, 'CREATE', null, $reasonCode);
        } catch (\RuntimeException) {
            return;
        }
        throw new \RuntimeException('Expected audit validation failure');
    }
}
