<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

use Prisma\Sif\Repository\CommercialPdoBoundary;

// Reuse the canonical shared scalar/result validation without relocating its
// deployment companion or instantiating a commercial repository or writer.
require_once dirname(__DIR__) . '/Repository/CommercialOperationRepository.php';

/** Qualified reads of internal SELECT constants; not a migration executor. */
final class MigrationReadOnlyPdo
{
    public static function count(\PDO $db, string $sql, array $params = []): int
    {
        $statement = self::run($db, $sql, $params);
        // COUNT(*) always returns a row. false/null/overflow cannot mean zero.
        $value = CommercialPdoBoundary::count($statement);
        self::assertState($statement);
        return $value;
    }

    public static function rows(\PDO $db, string $sql, array $params = []): array
    {
        $statement = self::run($db, $sql, $params);
        $rows = CommercialPdoBoundary::all($statement);
        if (!array_is_list($rows)) {
            throw new \RuntimeException('Migration SELECT result is not a row list');
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \RuntimeException('Migration SELECT result contains an invalid row');
            }
        }
        // A driver may report clean no-data only for an empty row collection.
        self::assertState($statement, $rows === []);
        return $rows;
    }

    private static function run(\PDO $db, string $sql, array $params): \PDOStatement
    {
        // Callers own the approved constant SQL and target identity. This is
        // intentionally not a parser/firewall for caller-supplied SQL text.
        if (preg_match('/^\s*SELECT\b/i', $sql) !== 1) {
            throw new \InvalidArgumentException('Migration read requires an internal SELECT');
        }
        $statement = CommercialPdoBoundary::run($db, $sql, $params);
        self::assertState($statement);
        return $statement;
    }

    private static function assertState(\PDOStatement $statement, bool $emptyRows = false): void
    {
        $state = $statement->errorCode();
        if ($state !== '00000' && !($emptyRows && $state === '02000')) {
            throw new \RuntimeException('Migration SELECT status is not qualified');
        }
    }
}
