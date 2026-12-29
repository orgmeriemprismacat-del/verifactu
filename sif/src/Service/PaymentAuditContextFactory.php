<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class PaymentAuditContextFactory
{
    public function forCli(array $config, string $actorId, string $action, string $reasonCode): array
    {
        return $this->build($config, [
            'request_id' => (new \Prisma\Sif\Domain\UuidGenerator())->generate(),
            'actor_id' => $actorId, 'roles' => ['SYSTEM'],
        ], [], $action, 'CLI', $reasonCode);
    }

    public function build(
        array $config,
        array $actor,
        array $payload,
        string $action,
        ?string $sourceChannel = null,
        ?string $reasonCode = null
    ): array {
        $requestRaw = $actor['request_id'] ?? ($_SERVER['HTTP_X_SIF_REQUEST_ID'] ?? null);
        if (!is_string($requestRaw) || trim($requestRaw) === '' || mb_strlen(trim($requestRaw), 'UTF-8') > 120) {
            throw SifException::validation('Payment audit requires a valid request_id');
        }
        $requestId = trim($requestRaw);

        $correlationRaw = $payload['correlation_id'] ?? $requestId;
        if (!is_string($correlationRaw) || trim($correlationRaw) === ''
            || mb_strlen(trim($correlationRaw), 'UTF-8') > 120) {
            throw SifException::validation('Payment audit requires a valid correlation_id');
        }
        $correlationId = trim($correlationRaw);

        // The legacy INTRANET ACL uses role "0" as a real role. A
        // truthiness filter would drop it even after successful authorization.
        // Remove only empty normalized roles; keep strict membership below.
        $roles = array_values(array_filter(array_map(
            static fn (mixed $role): string => strtoupper(trim((string) $role)),
            (array) ($actor['roles'] ?? [])
        ), static fn (string $role): bool => $role !== ''));

        $effectiveRole = $roles[0] ?? null;
        if (array_key_exists('effective_role', $actor)) {
            $requestedRole = $actor['effective_role'];
            if (!is_string($requestedRole) || trim($requestedRole) === '') {
                throw SifException::validation('Invalid payment audit effective role');
            }
            $effectiveRole = strtoupper(trim($requestedRole));
            if (!in_array($effectiveRole, $roles, true)) {
                throw SifException::validation('Payment audit effective role must be granted to the actor');
            }
        }

        $channel = strtoupper(trim((string) (
            $sourceChannel
            ?? ($payload['source_channel'] ?? 'SIF_API')
        )));
        $channel = $this->normalizeChannel($channel);

        return [
            'uuid_payment' => null,
            'payment_idempotency_key' => $this->optionalAuditField($payload, 'idempotency_key', 120),
            'request_id' => $requestId,
            'correlation_id' => $correlationId,
            'causation_id' => $this->optionalAuditField($payload, 'causation_id', 120),
            'action' => strtoupper(trim($action)),
            'source_environment' => $this->environment(
                (string) ($config['env'] ?? 'local')
            ),
            'source_channel' => $channel,
            'actor_type' => in_array($channel, ['INTRANET', 'ADMIN_TOOL'], true)
                ? 'HUMAN'
                : 'PROCESS',
            'actor_id' => $this->optionalAuditField($actor, 'actor_id', 120),
            'actor_role' => $this->optionalAuditField(['role' => $effectiveRole], 'role', 80),
            'reason_code' => $this->optionalAuditField(['reason_code' => $reasonCode], 'reason_code', 80),
            'occurred_at' => gmdate('Y-m-d H:i:s'),
        ];
    }

    private function optionalAuditField(array $data, string $key, int $limit): ?string
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }
        if (!is_string($data[$key]) || trim($data[$key]) === ''
            || mb_strlen(trim($data[$key]), 'UTF-8') > $limit) {
            throw SifException::validation('Invalid payment audit field: ' . $key);
        }
        return trim($data[$key]);
    }

    private function environment(string $environment): string
    {
        return match (strtoupper(trim($environment))) {
            'PROD', 'PRODUCTION' => 'PRODUCTION',
            'PRE', 'PREPROD', 'PREPRODUCTION' => 'PREPRODUCTION',
            'TEST', 'TESTING' => 'TEST',
            'MIGRATION' => 'MIGRATION',
            default => 'DEVELOPMENT',
        };
    }

    private function normalizeChannel(string $channel): string
    {
        return match ($channel) {
            'INTRANET' => 'INTRANET',
            'ECOMMERCE', 'WEB' => 'ECOMMERCE',
            'STUDENT_PORTAL', 'ALUMNE' => 'STUDENT_PORTAL',
            'PAY_PRISMA', 'PAY.PRISMA.CAT' => 'PAY_PRISMA',
            'REDSYS_CALLBACK' => 'REDSYS_CALLBACK',
            'REDSYS_WORKER', 'REDSYS' => 'REDSYS_WORKER',
            'RECONCILIATION', 'TPV' => 'RECONCILIATION',
            'LEGACY_SYNC' => 'LEGACY_SYNC',
            'MIGRATION' => 'MIGRATION',
            'ADMIN_TOOL' => 'ADMIN_TOOL',
            'SIF_PANEL' => 'SIF_PANEL',
            'CLI' => 'CLI',
            'SCHEDULED_PROCESS' => 'SCHEDULED_PROCESS',
            default => 'SIF_API',
        };
    }
}
