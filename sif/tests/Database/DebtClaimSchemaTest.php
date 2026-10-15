<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Database;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class DebtClaimSchemaTest
{
    public function testDebtClaimTablesAndUniquenessExist(): void
    {
        $db = TestDatabase::fresh();

        foreach (['debt_claim_case', 'debt_claim_event'] as $table) {
            $stmt = $db->prepare(
                'SELECT COUNT(*)
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
            );
            $stmt->execute([$table]);
            Assert::same(1, (int) $stmt->fetchColumn());
        }

        $indexes = $db->query(
            "SELECT INDEX_NAME
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'debt_claim_event'
               AND NON_UNIQUE = 0"
        )->fetchAll(\PDO::FETCH_COLUMN);

        Assert::same(true, in_array('IDEMPOTENCY_KEY', $this->uniqueColumns($db), true));
        Assert::same(true, in_array('PRIMARY', $indexes, true));
    }

    private function uniqueColumns(\PDO $db): array
    {
        $rows = $db->query(
            "SELECT COLUMN_NAME
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'debt_claim_event'
               AND NON_UNIQUE = 0"
        )->fetchAll(\PDO::FETCH_COLUMN);

        return array_values(array_unique(array_map('strval', $rows)));
    }
}
