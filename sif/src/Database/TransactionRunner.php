<?php

namespace Prisma\Sif\Database;

use Prisma\Sif\Exception\SifException;

final class TransactionRunner
{
    public function __construct(private \PDO $db)
    {
    }

    public function run(callable $callback): mixed
    {
        TransactionRollbackState::assertCommittable($this->db);
        if ($this->db->beginTransaction() !== true) {
            throw SifException::unavailable('Could not start transaction; writer was not invoked');
        }

        try {
            $result = $callback($this->db);
            TransactionRollbackState::assertCommittable($this->db);
            if ($this->db->commit() !== true) {
                // The acknowledgement does not establish whether COMMIT was
                // durable. Never return success or rerun the callback here.
                throw SifException::unavailable('Transaction commit was not confirmed; reconcile before retry');
            }

            return $result;
        } catch (\Throwable $exception) {
            try {
                if ($this->db->inTransaction()) {
                    if ($this->db->rollBack() !== true) {
                        throw new \RuntimeException('Full transaction rollback was not confirmed');
                    }
                    TransactionRollbackState::clearAfterRollback($this->db);
                }
            } catch (\Throwable $cleanupFailure) {
                // Quarantine this PDO for future runner calls; preserve both failures.
                $fatal = new \Prisma\Sif\Exception\OwningTransactionRollbackRequired(
                    $exception,
                    $cleanupFailure
                );
                TransactionRollbackState::mark($this->db, $fatal);
                throw $fatal;
            }

            throw $exception;
        }
    }
}
