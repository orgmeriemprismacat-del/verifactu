<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Stable, non-sensitive diagnostics for the UC-111 read-only preflight.
 * Connection exception messages must never be part of the emitted JSON:
 * drivers can include hosts, DSNs, SQL or credential fragments.
 */
final class NovicePromotionPreflightError
{
    public static function publicCode(string $source): string
    {
        return match ($source) {
            'sif_database' => 'UC111_SIF_DATABASE_PREFLIGHT_FAILED',
            'legacy_database' => 'UC111_LEGACY_DATABASE_PREFLIGHT_FAILED',
            default => 'UC111_PREFLIGHT_FAILED',
        };
    }
}
