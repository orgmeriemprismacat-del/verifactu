<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Parse CLI-supplied manual payment / installment EUR without float rounding.
 * Command-line arguments are strings, not a trusted DB decimal.
 */
final class ManualCliMoneyAmount
{
    public static function normalize(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid exact manual CLI payment amount');
        }
        $raw = trim((string) $value);
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid exact manual CLI payment amount');
        }

        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $whole * 100
            + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
        if ($cents <= 0) {
            throw SifException::validation('Manual CLI payment amount must be positive');
        }

        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
