<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Interprets the authoritative WEB/JASOM recent_titulat.VALIDAT value.
 *
 * MySQL PDO can return INT as either int or string depending on driver options.
 * No numeric coercion: NULL, booleans, floats, whitespace, scientific notation
 * and truncated strings must not turn into an approval, denial or pending state.
 */
final class NovicePromotionLegacyStatus
{
    public static function fromDatabase(mixed $raw): int
    {
        if (is_int($raw) && in_array($raw, [0, 1, 2], true)) {
            return $raw;
        }

        if (is_string($raw) && in_array($raw, ['0', '1', '2'], true)) {
            return (int) $raw;
        }

        throw SifException::conflict('Invalid authoritative JASOM novice decision state.');
    }
}
