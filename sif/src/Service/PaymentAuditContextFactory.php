<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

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
        $requestRaw = $actor['request_id']
            ?? ($_SERVER['HTTP_X_SIF_REQUEST_ID'] ?? '');
        if (!is_string($requestRaw)) {
            throw SifException::validation(
                'Payment audit requires a valid request_id'
            );
        }

        $requestId = trim($requestRaw);
        if ($requestId === '' || mb_strlen($requestId, 'UTF-8') > 120) {
            throw SifException::validation(
                'Payment audit requires a valid request_id'
            );
        }

        $correlationRaw = $payload['correlation_id'] ?? null;
        if ($correlationRaw === null || $correlationRaw === '') {
            $correlationId = $requestId;
        } elseif (!is_string($correlationRaw)) {
            throw SifException::validation(
                'Invalid payment audit correlation_id'
            );
        } else {
            $correlationId = trim($correlationRaw);
            if ($correlationId === ''
                || mb_strlen($correlationId, 'UTF-8') > 120
            ) {
                throw SifException::validation(
                    'Invalid payment audit correlation_id'
                );
            }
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

        $channelRaw = $sourceChannel
            ?? ($payload['source_channel'] ?? 'SIF_API');
        if (!is_string($channelRaw)) {
            throw SifException::validation(
                'Invalid payment audit source_channel'
            );
        }

        $channel = $this->normalizeChannel(
            strtoupper(trim($channelRaw))
        );

        return [
            'uuid_payment' => null,
            'payment_idempotency_key' => $this->optionalString(
                $payload,
                'idempotency_key',
                120
            ),
            'request_id' => $requestId,
            'correlation_id' => $correlationId,
            'causation_id' => $this->optionalString(
                $payload,
                'causation_id',
                120
            ),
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
            default => throw SifException::validation(
                'Invalid payment audit source_channel'
            ),
        };
    }

    private function optionalString(
        array $payload,
        string $field,
        int $maxLength
    ): ?string {
        if (!array_key_exists($field, $payload)
            || $payload[$field] === null
        ) {
            return null;
        }

        if (!is_string($payload[$field])) {
            throw SifException::validation(
                'Invalid payment audit ' . $field
            );
        }

        $value = trim($payload[$field]);
        if ($value === '' || mb_strlen($value, 'UTF-8') > $maxLength) {
            throw SifException::validation(
                'Invalid payment audit ' . $field
            );
        }

        return $value;
    }
}
