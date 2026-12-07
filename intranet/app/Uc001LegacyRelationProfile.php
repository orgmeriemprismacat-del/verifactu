<?php

declare(strict_types=1);

/**
 * Privacy-preserving, read-only diagnostics for issue #444.
 * This class never queries or modifies a database; it builds two fixed queries
 * and checks that the aggregate result is a complete partition.
 */
final class Uc001LegacyRelationProfile
{
    private const COLUMNS = [
        'factures' => 'factura_relacionada',
        'inscripcions' => 'FACTURA_RELACIONADA',
    ];

    private const COUNTS = [
        'total', 'null', 'empty', 'zero', 'positive', 'overflow', 'malformed',
    ];

    /** @return array<string,string> */
    public static function aggregateSql(): array
    {
        $max = (string) PHP_INT_MAX;
        $maxDigits = strlen($max);
        $digits = "(v REGEXP '^0*[1-9][0-9]*$')";
        $normalized = "TRIM(LEADING '0' FROM v)";
        $withinRange = "(CHAR_LENGTH($normalized) < $maxDigits"
            . " OR (CHAR_LENGTH($normalized) = $maxDigits"
            . " AND BINARY $normalized <= BINARY '$max'))";
        $positive = "($digits AND $withinRange)";
        $overflow = "($digits AND NOT $withinRange)";
        $zero = "(v REGEXP '^0+$')";
        // Byte-exact empty comparison; space padding is not an empty string.
        $empty = "(BINARY v = BINARY '')";
        $malformed = "(v IS NOT NULL AND NOT $empty AND NOT $zero AND NOT $digits)";

        $queries = [];
        foreach (self::COLUMNS as $table => $column) {
            // Fixed identifiers; no user-controllable table names or SQL fragments.
            $queries[$table] = "SELECT COUNT(*) AS c_total,"
                . " COALESCE(SUM(v IS NULL), 0) AS c_null,"
                . " COALESCE(SUM($empty), 0) AS c_empty,"
                . " COALESCE(SUM($zero), 0) AS c_zero,"
                . " COALESCE(SUM($positive), 0) AS c_positive,"
                . " COALESCE(SUM($overflow), 0) AS c_overflow,"
                . " COALESCE(SUM($malformed), 0) AS c_malformed"
                . " FROM (SELECT CAST($column AS CHAR) AS v FROM $table) AS src";
        }
        return $queries;
    }

    public static function metadataSql(): string
    {
        return 'SELECT DATA_TYPE, IS_NULLABLE FROM information_schema.COLUMNS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 2';
    }

    /** @return array<string,string> */
    public static function columns(): array
    {
        return self::COLUMNS;
    }

    /** @param array<string,mixed> $row @return array<string,int> */
    public static function verifyCounts(array $row): array
    {
        $normalized = [];
        foreach (self::COUNTS as $key) {
            $value = $row[$key] ?? null;
            if ((!is_int($value) && !(is_string($value) && ctype_digit($value)))
                || !ctype_digit((string) $value)) {
                throw new RuntimeException('UC-001 relation profile has an invalid aggregate count', 503);
            }
            $integer = filter_var((string) $value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($integer === false) {
                throw new RuntimeException('UC-001 relation profile count outside PHP range', 503);
            }
            $normalized[$key] = $integer;
        }

        $sum = 0;
        foreach (self::COUNTS as $key) {
            if ($key === 'total') continue;
            if ($normalized[$key] > PHP_INT_MAX - $sum) {
                throw new RuntimeException('UC-001 relation profile sum overflow', 503);
            }
            $sum += $normalized[$key];
        }
        if ($sum !== $normalized['total']) {
            throw new RuntimeException('UC-001 relation profile is incomplete or overlapping', 503);
        }
        return $normalized;
    }
}
