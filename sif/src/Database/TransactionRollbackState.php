<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

use PDO;
use Prisma\Sif\Exception\OwningTransactionRollbackRequired;

/** Retain the first fatal failure until the owner confirms a full rollback. */
final class TransactionRollbackState
{
    /** @var \WeakMap<PDO, OwningTransactionRollbackRequired>|null */
    private static ?\WeakMap $failures = null;

    public static function mark(PDO $db, OwningTransactionRollbackRequired $failure): void
    {
        self::$failures ??= new \WeakMap();
        self::$failures[$db] ??= $failure;
    }

    public static function assertCommittable(PDO $db): void
    {
        $failure = self::$failures[$db] ?? null;
        if ($failure !== null) {
            throw $failure;
        }
    }

    /** Call only after a successful full rollback by the transaction owner. */
    public static function clearAfterRollback(PDO $db): void
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Cannot clear rollback-only state during a transaction');
        }
        if (self::$failures !== null) {
            unset(self::$failures[$db]);
        }
    }
}
