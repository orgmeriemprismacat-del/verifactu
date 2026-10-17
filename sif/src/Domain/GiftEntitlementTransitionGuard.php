<?php

declare(strict_types=1);

namespace Prisma\Sif\Domain;

use Prisma\Sif\Exception\SifException;

/**
 * Fail-closed, type-specific GIFT mutation boundaries (UC-117/UC-018).
 * Only the issuer/redeemer decides whether a transition is authorized.
 * A terminal idempotent replay is not a new mutation and is handled separately.
 */
final class GiftEntitlementTransitionGuard
{
    public static function requireTransaction(\PDO $db): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('GIFT_ENTITLEMENT_TRANSACTION_REQUIRED');
        }
    }

    public static function requireUnexpired(
        array $entitlement,
        ?\DateTimeImmutable $now = null
    ): void {
        $raw = $entitlement['EXPIRES_AT'] ?? null;
        if ($raw === null || $raw === '') {
            return;
        }
        if (!is_string($raw) || preg_match('/^[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $raw) !== 1) {
            throw SifException::conflict('Gift expiration is not a valid UTC timestamp');
        }
        $utc = new \DateTimeZone('UTC');
        $expires = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, $utc);
        if ($expires === false || $expires->format('Y-m-d H:i:s') !== $raw) {
            throw SifException::conflict('Gift expiration is not a valid UTC timestamp');
        }
        $now = ($now ?? new \DateTimeImmutable('now', $utc))->setTimezone($utc);
        if ($expires <= $now) {
            throw SifException::conflict('Gift entitlement has expired');
        }
    }
}
