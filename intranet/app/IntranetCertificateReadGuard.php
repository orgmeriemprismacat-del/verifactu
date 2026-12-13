<?php
declare(strict_types=1);

/** Validació de dades de certificats; no accedeix a BD ni modifica criteris econòmics. */
final class IntranetCertificateReadGuard
{
    public static function numericAmount(mixed $value): bool
    {
        return (is_int($value) || is_float($value) || is_string($value))
            && is_numeric($value) && is_finite((float) $value);
    }

    public static function nonEmptyText(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }

    public static function validEdition(mixed $year, mixed $month, mixed $hours): bool
    {
        return (is_int($year) || is_string($year))
            && preg_match('/^[0-9]{4}$/D', (string) $year) === 1 && (int) $year > 0
            && (is_int($month) || is_string($month))
            && preg_match('/^[0-9]{1,2}$/D', (string) $month) === 1
            && (int) $month >= 1 && (int) $month <= 12
            && self::numericAmount($hours) && (float) $hours > 0;
    }
}
