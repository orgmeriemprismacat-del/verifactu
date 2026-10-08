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
        $requestId = trim((string) (
            $actor['request_id']
            ?? ($_SERVER['HTTP_X_SIF_REQUEST_ID'] ?? '')
        ));
        if ($requestId === '') {
            throw new \RuntimeException('Payment audit requires request_id');
        }

        $correlationId = trim((string) ($payload['correlation_id'] ?? $requestId));
        if ($correlationId === '') {
            $correlationId = $requestId;
        }

        $roles = array_values(array_filter(array_map(
            static fn (mixed $role): string => strtoupper(trim((string) $role)),
            (array) ($actor['roles'] ?? [])
        )));

        $effectiveRole = strtoupper(trim((string) ($actor['effective_role'] ?? '')));
        if ($effectiveRole !== '' && !in_array($effectiveRole, $roles, true)) {
            throw new \RuntimeException(
                'Payment audit effective role is not part of authenticated actor roles'
            );
        }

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
            'actor_role' => $effectiveRole !== '' ? $effectiveRole : ($roles[0] ?? null),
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
            'SIF_PANEL' => 'SIF_PANEL',
            'SIF_API' => 'SIF_API',
            'REDSYS_CALLBACK' => 'REDSYS_CALLBACK',
            'REDSYS_WORKER', 'REDSYS' => 'REDSYS_WORKER',
            'CLI' => 'CLI',
            'SCHEDULED_PROCESS' => 'SCHEDULED_PROCESS',
            'RECONCILIATION', 'TPV' => 'RECONCILIATION',
            'LEGACY_SYNC' => 'LEGACY_SYNC',
            'MIGRATION' => 'MIGRATION',
            'ADMIN_TOOL' => 'ADMIN_TOOL',
            default => 'SIF_API',
        };
    }
}
