<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Map the externally signed bank UTC instant to the SIF payment wire clock.
 * The Ed25519 envelope remains in UTC; local wall time is ONLY for the
 * canonical payment_transaction.DATA_MOVIMENT contract.
 */
final class LateDiscountBankSettlementClock
{
    public static function localMovementDate(string $signedUtc): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $signedUtc) !== 1) {
            throw new \DomainException('UC090 signed bank UTC timestamp format invalid.');
        }
        $utc = new \DateTimeZone('UTC');
        $instant = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $signedUtc, $utc);
        if (!$instant instanceof \DateTimeImmutable || $instant->format('Y-m-d H:i:s') !== $signedUtc) {
            throw new \DomainException('UC090 signed bank UTC timestamp invalid.');
        }
        $configured = trim((string) (getenv('SIF_BUSINESS_TIMEZONE') ?: 'Europe/Madrid'));
        try {
            $business = new \DateTimeZone($configured);
        } catch (\Throwable $error) {
            throw new \DomainException('UC090 canonical payment timezone unavailable.', 0, $error);
        }
        return $instant->setTimezone($business)->format('Y-m-d H:i:s');
    }

    public static function assertSamePostedTime(mixed $posted, string $signedUtc): void
    {
        // Do not accept timezone designators or a different/rounded second.
        $expected = self::localMovementDate($signedUtc);
        if (!is_string($posted) || !hash_equals($expected, $posted)) {
            throw new \DomainException('UC090 registered refund date differs from signed bank time.');
        }
    }
}
