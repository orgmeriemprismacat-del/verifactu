<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-011: exact DECIMAL(p,2) boundary for persisted historical invoice fields.
 * Do not round or cast to float before material idempotency validation.
 * factura/factura_linia money and quantity: (12,2); percentages: (5,2).
 */
final class HistoricalInvoiceDecimal
{
    public static function canonical(mixed $value, int $integerDigits = 10): string
    {
        if (!in_array($integerDigits, [3, 10], true)
            || (!is_string($value) && !is_int($value) && !is_float($value))
            || (is_float($value) && !is_finite($value))) {
            throw SifException::validation('Invalid historical invoice decimal type');
        }

        $text = trim((string) $value);
        // Preserve valid lexical variants (+10, 10., .50) but never exponent
        // notation or any fractional digits beyond the SQL scale of two.
        if (preg_match('/^([+-]?)(?:(\d+)(?:\.(\d{0,2}))?|\.(\d{1,2}))$/D', $text, $match) !== 1) {
            throw SifException::validation('Historical invoice decimal exceeds allowed scale or format');
        }

        $whole = ltrim($match[2] ?? '', '0');
        $whole = $whole === '' ? '0' : $whole;
        if (strlen($whole) > $integerDigits) {
            throw SifException::validation('Historical invoice decimal exceeds SQL precision');
        }
        $fraction = $match[3] ?? '';
        if ($fraction === '') {
            $fraction = $match[4] ?? '';
        }
        $fraction = str_pad($fraction, 2, '0', STR_PAD_RIGHT);
        $negative = ($match[1] ?? '') === '-' && ($whole !== '0' || $fraction !== '00');

        return ($negative ? '-' : '') . $whole . '.' . $fraction;
    }

    public static function cents(mixed $value): int
    {
        $canonical = self::canonical($value, 10);
        $negative = str_starts_with($canonical, '-');
        $parts = explode('.', ltrim($canonical, '-'));

        return ($negative ? -1 : 1) * ((int) $parts[0] * 100 + (int) $parts[1]);
    }
}
