<?php

declare(strict_types=1);

namespace Prisma\Sif\Domain;

use Prisma\Sif\Exception\SifException;

/**
 * UC-117: a replay is the same previously committed event, not merely a
 * matching current status. Pure validation; never issues, reverses or edits
 * an entitlement and never weakens the type-specific GIFT rules.
 */
final class CommercialEntitlementReplayEvidence
{
    public static function assertReserved(array $entitlement, ?array $event, string $causationId): void
    {
        self::assertMatchingIdentity($entitlement, $event, 'RESERVED', 'RESERVE', $causationId);

        if (trim((string) ($entitlement['RESERVED_AT'] ?? '')) === ''
            || !in_array(strtoupper((string) ($event['FROM_STATUS'] ?? '')), ['ISSUED', 'ACTIVE'], true)
            || ($event['UUID_OPERATION'] ?? null) !== null
        ) {
            throw SifException::conflict('Gift reservation replay event does not match state');
        }
    }

    public static function assertConsumed(
        array $entitlement,
        ?array $event,
        string $destinationOperation,
        string $causationId
    ): void {
        self::assertMatchingIdentity($entitlement, $event, 'CONSUMED', 'CONSUME', $causationId);

        if ($destinationOperation === ''
            || (string) ($entitlement['CONSUMED_UUID_OPERATION'] ?? '') !== $destinationOperation
            || trim((string) ($entitlement['CONSUMED_AT'] ?? '')) === ''
            || (string) ($event['FROM_STATUS'] ?? '') !== 'RESERVED'
            || (string) ($event['UUID_OPERATION'] ?? '') !== $destinationOperation
        ) {
            throw SifException::conflict('Gift consumption replay lacks matching committed evidence');
        }
    }

    /** Only a previously committed manual GIFT RELEASE can be replayed. */
    public static function assertReleased(
        array $entitlement,
        ?array $event,
        string $causationId,
        string $reasonCode
    ): void {
        $status = strtoupper((string) ($entitlement['STATUS'] ?? ''));
        if (!in_array($status, ['ACTIVE', 'EXPIRED'], true)) {
            throw SifException::conflict('Gift release replay has invalid terminal state');
        }
        self::assertMatchingIdentity($entitlement, $event, $status, 'RELEASE', $causationId);
        if (strtoupper((string) ($event['FROM_STATUS'] ?? '')) !== 'RESERVED'
            || ($event['UUID_OPERATION'] ?? null) !== null
            || ($entitlement['RESERVED_AT'] ?? null) !== null
            || strtoupper(trim((string) ($event['REASON_CODE'] ?? ''))) !== strtoupper(trim($reasonCode))
        ) {
            throw SifException::conflict('Gift release replay lacks matching committed evidence');
        }
    }

    private static function assertMatchingIdentity(
        array $entitlement,
        ?array $event,
        string $status,
        string $action,
        string $causationId
    ): void {
        if (strtoupper((string) ($entitlement['ENTITLEMENT_TYPE'] ?? '')) !== 'GIFT'
            || strtoupper((string) ($entitlement['STATUS'] ?? '')) !== $status
            || trim((string) ($entitlement['UUID_ENTITLEMENT'] ?? '')) === ''
            || $causationId === ''
            || !is_array($event)
            || (string) ($event['UUID_ENTITLEMENT'] ?? '') !== (string) $entitlement['UUID_ENTITLEMENT']
            || strtoupper((string) ($event['ACTION'] ?? '')) !== $action
            || strtoupper((string) ($event['RESULT'] ?? '')) !== 'SUCCESS'
            || strtoupper((string) ($event['TO_STATUS'] ?? '')) !== $status
            || !hash_equals($causationId, (string) ($event['CAUSATION_ID'] ?? ''))
        ) {
            throw SifException::conflict('Gift lifecycle replay evidence missing or inconsistent');
        }
    }
}
