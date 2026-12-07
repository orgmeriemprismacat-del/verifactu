<?php
declare(strict_types=1);
namespace Prisma\Sif\Domain;

use Prisma\Sif\Exception\SifException;

/** One positive price line plus explicit discount lines for the SAME enrollment. */
final class EnrollmentInvoiceNetCapacity
{
    public static function resolve(array $rows, int $idInsc): array
    {
        $anchor = null;
        $total = 0;
        $seen = $discounts = [];
        foreach ($rows as $row) {
            if (!is_array($row) || ($row['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
                || !self::idEquals($row['SOURCE_ID'] ?? null, $idInsc)
                || (!is_int($row['ID'] ?? null) && !is_string($row['ID'] ?? null))
                || !ctype_digit((string) $row['ID']) || (int) $row['ID'] <= 0
                || (string) (int) $row['ID'] !== (string) $row['ID']
                || isset($seen[(string) $row['ID']]) || (!is_int($row['TOTAL'] ?? null) && !is_string($row['TOTAL'] ?? null))
            ) throw SifException::conflict('Ambiguous enrollment fiscal line attribution');
            $seen[(string) $row['ID']] = true;
            $cents = StrictMoneyCents::parse((string) $row['TOTAL']);
            if ($cents > 0) {
                if ($anchor !== null) throw SifException::conflict('More than one positive line for enrollment allocation');
                $anchor = $row;
            } elseif ($cents < 0) {
                $discounts[] = (int) $row['ID'];
            } else {
                throw SifException::conflict('Zero fiscal line requires explicit attribution review');
            }
            if (($cents > 0 && $total > PHP_INT_MAX - $cents)
                || ($cents < 0 && $total < PHP_INT_MIN - $cents)
            ) throw SifException::conflict('Enrollment amount overflow');
            $total += $cents;
        }
        if ($anchor === null || $total <= 0) throw SifException::conflict('Enrollment has no positive net fiscal coverage');
        $anchor['TOTAL'] = intdiv($total, 100) . '.' . str_pad((string) ($total % 100), 2, '0', STR_PAD_LEFT);
        sort($discounts, SORT_NUMERIC);
        $anchor['DISCOUNT_LINE_IDS'] = $discounts;
        return $anchor;
    }

    private static function idEquals(mixed $value, int $expected): bool
    {
        return (is_int($value) || is_string($value)) && (string) $value === (string) $expected;
    }
}
