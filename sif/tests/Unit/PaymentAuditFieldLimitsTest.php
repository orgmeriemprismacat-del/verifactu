<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\PaymentAuditContextFactory;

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

    public function testRequiredIdentifiersAreBounded(): void
    {
        $this->expectFailure(['request_id' => str_repeat('R', 121)], []);
        $this->expectFailure(['request_id' => 'req-1'], ['correlation_id' => str_repeat('C', 121)]);
        $this->expectFailure(['request_id' => 123], []);
    }

    private function expectFailure(array $actor, array $payload): void
    {
        try {
            (new PaymentAuditContextFactory())->build(['env' => 'test'], $actor, $payload, 'CREATE');
        } catch (\RuntimeException) {
            return;
        }
        throw new \RuntimeException('Expected audit validation failure');
    }
}
