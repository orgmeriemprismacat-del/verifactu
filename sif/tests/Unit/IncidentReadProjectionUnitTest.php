<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\IncidentLifecycleService;
use Prisma\Sif\Tests\Support\Assert;

final class IncidentReadProjectionUnitTest
{
    public function testIncidentProjectionRemovesOnlyInternalKeys(): void
    {
        $incident = [
            'ID' => 77,
            'ESTAT' => 'OPEN',
            'SEVERITY' => 'HIGH',
            'IDEMPOTENCY_KEY' => 'PRIVATE_INCIDENT_KEY',
            'IDEMPOTENCY_PAYLOAD_HASH' => str_repeat('a', 64),
            'UUID_INCIDENT' => 'uuid-visible',
        ];
        $result = $this->call('publicIncident', $incident);
        Assert::same(false, array_key_exists('IDEMPOTENCY_KEY', $result));
        Assert::same(false, array_key_exists('IDEMPOTENCY_PAYLOAD_HASH', $result));
        Assert::same(77, $result['ID']);
        Assert::same('OPEN', $result['ESTAT']);
        Assert::same('HIGH', $result['SEVERITY']);
        Assert::same('uuid-visible', $result['UUID_INCIDENT']);
        // The input is not mutated: persistence still owns the original values.
        Assert::same('PRIVATE_INCIDENT_KEY', $incident['IDEMPOTENCY_KEY']);
    }

    public function testActionProjectionKeepsAuditDataButOmitsTechnicalHashes(): void
    {
        $action = [
            'ID' => 15,
            'ACTION_TYPE' => 'OPEN',
            'ACTOR_ID' => 'operator',
            'REASON_CODE' => 'MANUAL_OPEN',
            'IDEMPOTENCY_KEY' => 'PRIVATE_ACTION_KEY',
            'PAYLOAD_HASH' => str_repeat('b', 64),
        ];
        $result = $this->call('publicAction', $action);
        Assert::same(false, array_key_exists('IDEMPOTENCY_KEY', $result));
        Assert::same(false, array_key_exists('PAYLOAD_HASH', $result));
        Assert::same('OPEN', $result['ACTION_TYPE']);
        Assert::same('operator', $result['ACTOR_ID']);
        Assert::same('MANUAL_OPEN', $result['REASON_CODE']);
        Assert::same('PRIVATE_ACTION_KEY', $action['IDEMPOTENCY_KEY']);
    }

    public function testMissingTechnicalKeysRemainValid(): void
    {
        Assert::same(['ID' => 1], $this->call('publicIncident', ['ID' => 1]));
        Assert::same(['ID' => 2], $this->call('publicAction', ['ID' => 2]));
    }

    private function call(string $method, array $row): array
    {
        $class = new \ReflectionClass(IncidentLifecycleService::class);
        $service = $class->newInstanceWithoutConstructor();
        return $class->getMethod($method)->invoke($service, $row);
    }
}
