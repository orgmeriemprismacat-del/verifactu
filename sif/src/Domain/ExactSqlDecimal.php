<?php

declare(strict_types=1);

namespace Prisma\Sif\Domain;

use Prisma\Sif\Exception\SifException;

/** Canonical DECIMAL aggregate from MySQL, without float conversion or rounding. */
final class ExactSqlDecimal
{
    public static function normalize(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::conflict('Invalid SQL payment aggregate type');
        }

        $raw = trim((string) $value);
        if (preg_match('/^(-?)(\d{1,16})(?:\.(\d{1,2}))?$/D', $raw, $parts) !== 1) {
            throw SifException::conflict('Invalid SQL payment aggregate decimal');
        }

        $whole = ltrim($parts[2], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = str_pad($parts[3] ?? '', 2, '0');
        $negative = $parts[1] === '-' && ($whole !== '0' || $fraction !== '00');

        return ($negative ? '-' : '') . $whole . '.' . $fraction;
    }
}
