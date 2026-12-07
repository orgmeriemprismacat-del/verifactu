<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;

/** Checked boundaries for this workflow; do not reinterpret a silent PDO failure as absence. */
final class RefundRegistrationSql
{
    public static function execute(PDO $db, string $sql, array $parameters = []): PDOStatement
    {
        try {
            $statement = $db->prepare($sql);
            if ($statement === false || $statement->execute($parameters) !== true) {
                throw SifException::unavailable('Refund registration persistence unavailable');
            }
            self::state($statement);
            return $statement;
        } catch (\PDOException $error) {
            throw SifException::unavailable('Refund registration persistence unavailable');
        }
    }

    public static function rows(PDO $db, string $sql, array $parameters = []): array
    {
        $statement = self::execute($db, $sql, $parameters);
        try {
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            self::state($statement);
            if (!is_array($rows)) throw SifException::unavailable('Refund registration rows unavailable');
            return $rows;
        } catch (\PDOException) {
            throw SifException::unavailable('Refund registration rows unavailable');
        }
    }

    public static function one(PDO $db, string $sql, array $parameters = []): ?array
    {
        $rows = self::rows($db, $sql, $parameters);
        if (count($rows) > 1) throw SifException::conflict('Ambiguous refund registration source');
        return $rows[0] ?? null;
    }

    public static function column(PDO $db, string $sql, array $parameters = []): mixed
    {
        $statement = self::execute($db, $sql, $parameters);
        try {
            $value = $statement->fetchColumn();
            self::state($statement);
            return $value;
        } catch (\PDOException) {
            throw SifException::unavailable('Refund registration result unavailable');
        }
    }

    private static function state(PDOStatement $statement): void
    {
        if (!in_array($statement->errorCode(), ['00000', '02000'], true)) {
            throw SifException::unavailable('Refund registration SQL state is not successful');
        }
    }
}
