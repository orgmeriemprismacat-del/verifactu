<?php

namespace Prisma\Sif\Service;

final class PaymentAuditContextFactory
{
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
            throw new \RuntimeException('Payment audit requires a valid request_id');
        }
        $requestId = trim($requestRaw);

        $correlationRaw = $payload['correlation_id'] ?? $requestId;
        if (!is_string($correlationRaw) || trim($correlationRaw) === ''
            || mb_strlen(trim($correlationRaw), 'UTF-8') > 120) {
            throw new \RuntimeException('Payment audit requires a valid correlation_id');
        }
        $correlationId = trim($correlationRaw);

        $roles = array_values(array_filter(array_map(
            static fn (mixed $role): string => strtoupper(trim((string) $role)),
            (array) ($actor['roles'] ?? [])
        )));

        $channel = strtoupper(trim((string) (
            $sourceChannel
            ?? ($payload['source_channel'] ?? 'SIF_API')
        )));
        $channel = $this->normalizeChannel($channel);

        return [
            'uuid_payment' => null,
            'payment_idempotency_key' => isset($payload['idempotency_key'])
                ? trim((string) $payload['idempotency_key'])
                : null,
            'request_id' => $requestId,
            'correlation_id' => $correlationId,
            'causation_id' => isset($payload['causation_id'])
                ? trim((string) $payload['causation_id'])
                : null,
            'action' => strtoupper(trim($action)),
            'source_environment' => $this->environment(
                (string) ($config['env'] ?? 'local')
            ),
            'source_channel' => $channel,
            'actor_type' => in_array($channel, ['INTRANET', 'ADMIN_TOOL'], true)
                ? 'HUMAN'
                : 'PROCESS',
            'actor_id' => trim((string) ($actor['actor_id'] ?? '')),
            'actor_role' => $roles[0] ?? null,
            'reason_code' => $reasonCode,
            'occurred_at' => gmdate('Y-m-d H:i:s'),
        ];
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
            default => 'SIF_API',
        };
    }
}
