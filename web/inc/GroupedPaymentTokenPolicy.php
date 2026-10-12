<?php

declare(strict_types=1);

/**
 * Explicit, fail-closed lifetime policy shared by PACK/GRUP link producers.
 *
 * A caller must deliberately configure the lifetime before issuing gp2.
 * This component is inert until the browser checkout cutover is enabled.
 */
final class GroupedPaymentTokenPolicy
{
    private const MIN_SECONDS = 300;
    private const MAX_SECONDS = 30 * 86400;

    public static function cutoverEnabled(): bool
    {
        return filter_var(
            getenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED') ?: '0',
            FILTER_VALIDATE_BOOLEAN
        );
    }

    public static function expiryFromEnvironment(?\DateTimeImmutable $now = null): \DateTimeImmutable
    {
        return self::expiryForSeconds(
            (string) (getenv('SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS') ?: ''),
            $now
        );
    }

    public static function expiryForSeconds(
        string $raw,
        ?\DateTimeImmutable $now = null
    ): \DateTimeImmutable {
        $raw = trim($raw);
        if ($raw === '' || !ctype_digit($raw) || strlen($raw) > 8) {
            throw new \RuntimeException('Grouped payment token lifetime not configured');
        }

        $seconds = (int) $raw;
        if ($seconds < self::MIN_SECONDS || $seconds > self::MAX_SECONDS) {
            throw new \RuntimeException('Grouped payment token lifetime out of allowed range');
        }

        $issuedAt = $now ?? new \DateTimeImmutable('now');
        return $issuedAt->modify('+' . $seconds . ' seconds');
    }
}
