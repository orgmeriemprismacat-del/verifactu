<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-020c manual receipts: reject sub-cent/exponent/rounded source amounts
 * BEFORE a WEB-frozen temporal discount can reach a fiscal invoice.
 *
 * The legacy manual intake formats a PHP float to two decimals. That is not
 * proof that the original input was an exact monetary amount. Keep the
 * historic non-temporal pathway unchanged; only UC-020c fails closed.
 */
final class TemporalCourseManualAmountGuard
{
    public static function assertExact(array $snapshot, array $input, string $normalizedAmount): void
    {
        $inscription = $snapshot['inscription'] ?? null;
        $discount = $snapshot['discount'] ?? null;
        $type = is_array($inscription) ? (int) ($inscription['TIPUS_DESC'] ?? 0) : 0;
        $origin = is_array($discount) ? (string) ($discount['origin'] ?? '') : '';
        if (($type < 11 || $type > 99) && $origin !== 'PROMOCIO_TEMPORAL') {
            return;
        }

        $raw = null;
        foreach (['amount', 'import', 'pagament'] as $key) {
            if (array_key_exists($key, $input) && $input[$key] !== '') {
                $raw = $input[$key];
                break;
            }
        }

        // A PHP float has already lost its original decimal representation;
        // even an apparent 80.00 can be the rounded image of sub-cent input.
        // Require the caller to pass an exact decimal string or integer.
        if (!is_string($raw) && !is_int($raw)) {
            throw SifException::conflict('Temporal manual receipt requires exact cents');
        }

        $original = self::cents(trim((string) $raw));
        $resolved = self::cents($normalizedAmount);
        if ($original <= 0 || $original !== $resolved) {
            throw SifException::conflict('Temporal manual receipt requires exact cents');
        }
    }

    private static function cents(string $value): int
    {
        if (!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', $value, $m)) {
            throw SifException::conflict('Temporal manual receipt requires exact cents');
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0', STR_PAD_RIGHT);
    }
}
