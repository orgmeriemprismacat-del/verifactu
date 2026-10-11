<?php

declare(strict_types=1);

namespace Prisma\Sif\Domain;

use Prisma\Sif\Exception\SifException;

/** Parse a two-decimal amount without float conversion or silent truncation. */
final class StrictMoneyCents
{
    public static function parse(string $amount): int
    {
        $normalized = str_replace(',', '.', trim($amount));
        if (preg_match('/^-?\d{1,15}(?:\.\d{1,2})?$/D', $normalized) !== 1) {
            throw SifException::validation('Invalid monetary amount for payment allocation');
        }

        $negative = str_starts_with($normalized, '-');
        $digits = $negative ? substr($normalized, 1) : $normalized;
        [$whole, $fraction] = array_pad(explode('.', $digits, 2), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        return $negative ? -$cents : $cents;
    }
}
