<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Fail closed on a claimed manual receipt whose durable origin is not the
 * origin of the incoming command. Runs BEFORE adding receipt aliases.
 * Does not change the accounting identity or register a payment.
 */
final class Uc002ManualReceiptReplayIdentity
{
    public static function assert(array $payload, array $existing): void
    {
        if (($payload['source_channel'] ?? null) !== 'INTRANET'
            || !in_array($payload['method'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
            || ($payload['movement_type'] ?? null) !== 'CHARGE') {
            return; // Other payment channels are governed by their own flows.
        }
        if (($existing['SOURCE_CHANNEL'] ?? null) !== 'INTRANET') {
            throw SifException::conflict('UC002 replay source channel differs from stored receipt');
        }
        Uc002PostcommitReceiptSourceGuard::assertPersisted($existing, $payload);
    }
}
