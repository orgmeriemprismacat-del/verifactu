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
        $acum = self::integer($row['ACUM'] ?? null);
        if (self::integer($row['USED'] ?? null) !== 0
            || !in_array($acum, [0, 1], true)) {
            return '0';
        }
        // ACUM=1 may disclose a preview only when the separate
        // WEB temporal/stacked fiscal cutover is expressly qualified.
        // This never authorizes ownership: checkout rereads the holder,
        // exact row, quote, lock and immutable fiscal snapshot.
        if ($acum === 1
            && (getenv('WEB_COURSE_STACKED_PROMOTION_ENABLED') !== '1'
                || getenv('WEB_COURSE_TEMPORAL_PROMOTION_ENABLED') !== '1'
                || getenv('WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED') !== '1')) {
            return '0';
        }
        $month = (string) ($row['MES'] ?? '');
        $scope = (string) ($row['CURS'] ?? '');
        if (!in_array($month, ['TOTS', $edition], true)
            || !in_array($scope, ['TOTS', $course, $hours], true)) {
            return '0';
        }

        // DATAI/DATAF are MySQL TIMESTAMPs formatted in the DB session zone.
        // The database clock must decide eligibility; parsing those strings
        // as Madrid wall time would grant future or expired promotions.
        // Missing/malformed verdicts fail closed, including cached callers.
        if (self::integer($row['VALID_NOW'] ?? null) !== 1) {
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
            (string) $percent, (string) $mode, $amount, $fixed, (string) $acum]);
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
