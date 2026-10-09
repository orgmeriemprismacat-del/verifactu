<?php

declare(strict_types=1);

namespace Prisma\Sif\Domain;

use Prisma\Sif\Exception\SifException;

/**
 * UC-012: pure, fail-closed identities for retrying an already-recorded payment.
 * No database access and no economic mutation.
 */
final class DebtClaimPaymentReplayInvariant
{
    public static function assertCaseSource(array $case, string $sourceId): void
    {
        if (($case['SOURCE_TYPE'] ?? null) !== 'LEGACY_INSCRIPTION'
            || ($case['SOURCE_ID'] ?? null) !== $sourceId
        ) {
            throw SifException::conflict(
                'Debt claim payment replay belongs to another inscription'
            );
        }
    }

    public static function assertEventIdentity(
        array $event,
        string $uuidCase,
        string $payloadHash
    ): void {
        $storedHash = $event['PAYLOAD_HASH'] ?? null;
        if (($event['UUID_CASE'] ?? null) !== $uuidCase
            || ($event['EVENT_TYPE'] ?? null) !== 'PAYMENT_LINK'
            || !is_string($storedHash)
            || !hash_equals($storedHash, $payloadHash)
        ) {
            throw SifException::conflict(
                'Debt claim payment link already exists with different case or payload'
            );
        }
    }
}
