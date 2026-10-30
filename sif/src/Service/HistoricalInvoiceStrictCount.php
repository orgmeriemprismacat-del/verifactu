<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-011 read-only trial: a failed COUNT query must never become zero.
 * MySQL PDO may return counts as decimal strings. No implicit casting of
 * false, null, booleans, fractions or overflow values is permitted.
 */
final class HistoricalInvoiceStrictCount
{
    public static function query(mixed $statement, array $parameters): int
    {
        if (!$statement instanceof \PDOStatement || $statement->execute($parameters) !== true) {
            throw new \RuntimeException('UC011_SQL_COUNT_UNAVAILABLE');
        }
        return self::fromValue($statement->fetchColumn());
    }

    public static function fromValue(mixed $value): int
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }
        if (!is_string($value) || preg_match('/^[0-9]+$/D', $value) !== 1) {
            throw new \RuntimeException('UC011_SQL_COUNT_UNAVAILABLE');
        }
        $digits = ltrim($value, '0');
        if ($digits === '') {
            return 0;
        }
        $limit = (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($limit)
            || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            throw new \RuntimeException('UC011_SQL_COUNT_UNAVAILABLE');
        }
        return (int) $digits;
    }
}
