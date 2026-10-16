<?php
declare(strict_types=1);

/**
 * UC-117: privacy-preserving, read-only preview for personal promo codes.
 * This does not authenticate the buyer, claim a coupon or authorize checkout.
 * Fail closed on malformed DB states rather than coercing strings to zero.
 */
final class PersonalPromotionPreview
{
    public static function render(
        array $row,
        string $document,
        string $course,
        string $hours,
        string $edition,
        ?DateTimeImmutable $now = null
    ): string {
        $holder = trim((string) ($row['DNI'] ?? ''));
        if ($holder !== '' && ($document === ''
            || !hash_equals(strtoupper($holder), strtoupper(trim($document))))) {
            return '0';
        }

        // Casting arbitrary nonnumeric text to int would incorrectly grant
        // preview eligibility (e.g. (int) 'invalid' === 0).
        if (self::integer($row['USED'] ?? null) !== 0
            || self::integer($row['ACUM'] ?? null) !== 0) {
            return '0';
        }
        $month = (string) ($row['MES'] ?? '');
        $scope = (string) ($row['CURS'] ?? '');
        if (!in_array($month, ['TOTS', $edition], true)
            || !in_array($scope, ['TOTS', $course, $hours], true)) {
            return '0';
        }

        $tz = new DateTimeZone('Europe/Madrid');
        $fromRaw = (string) ($row['DATAI'] ?? '');
        $untilRaw = (string) ($row['DATAF'] ?? '');
        $from = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $fromRaw, $tz);
        $until = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $untilRaw, $tz);
        if (!$from || !$until
            || $from->format('Y-m-d H:i:s') !== $fromRaw
            || $until->format('Y-m-d H:i:s') !== $untilRaw) {
            return '0';
        }
        $now = ($now ?? new DateTimeImmutable('now', $tz))->setTimezone($tz);
        if ($now < $from || $now > $until) {
            return '0';
        }

        $mode = self::integer($row['TIPUS_CALC'] ?? null);
        if (!in_array($mode, [0, 1, 2], true)) {
            return '0';
        }
        $percent = 0;
        $amount = '0.00';
        $fixed = '0.00';
        if ($mode === 0) {
            $percent = self::integer($row['PERCENTATGE'] ?? null) ?? 0;
            if ($percent < 1 || $percent > 100) {
                return '0';
            }
        } elseif ($mode === 1) {
            $amount = (string) ($row['PREU'] ?? '');
            if (!self::money($amount) || preg_match('/^0(?:\.0{1,2})?$/D', $amount)) {
                return '0';
            }
        } else {
            $fixed = (string) ($row['PREU_FIX'] ?? '');
            if (!self::money($fixed)) {
                return '0';
            }
        }
        // The old browser expects 11 fields; slot 3 (DNI) is always blank.
        // Unused numeric columns are normalized to prevent delimiter injection.
        return implode('|', ['1', '1', '0', '', $month, $scope,
            (string) $percent, (string) $mode, $amount, $fixed, '0']);
    }

    private static function integer(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $raw = (string) $value;
        return preg_match('/^(?:0|[1-9][0-9]{0,3})$/D', $raw) ? (int) $raw : null;
    }

    private static function money(string $value): bool
    {
        return (bool) preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $value);
    }
}
