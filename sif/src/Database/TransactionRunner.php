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
                    if ($this->db->rollBack() === true) {
                        TransactionRollbackState::clearAfterRollback($this->db);
                    }
                }
            } catch (\Throwable) {
                // Preserve the writer/COMMIT failure if cleanup also fails.
            }

            throw $exception;
        }
    }
}
