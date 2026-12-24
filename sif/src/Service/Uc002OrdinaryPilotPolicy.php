<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Opt-in only for original UC-002 ordinary commands.
 * This policy never authenticates the operator or authorizes a payment: those
 * checks remain in the signed endpoint and the locked SIF transaction.
 */
final class Uc002OrdinaryPilotPolicy
{
    public static function enabled(array $config, array $payload): bool
    {
        return getenv('SIF_UC002_ORDINARY_CORE_ENABLED') === '1'
            && (in_array($config['env'] ?? null, ['development', 'test', 'preproduction'], true)||ManualLinkedRuntime::active('COLLECTION',true))
            && ($payload['source_channel'] ?? null) === 'INTRANET'
            && in_array($payload['method'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
            && ($payload['movement_type'] ?? null) === 'CHARGE'
            && is_string($payload['idempotency_key'] ?? null)
            && preg_match(
                '/^INTRANET\|PAGAMENT\|COMMAND:[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                $payload['idempotency_key']
            ) === 1;
    }
}
