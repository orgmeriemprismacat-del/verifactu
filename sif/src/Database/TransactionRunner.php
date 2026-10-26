<?php

namespace Prisma\Sif\Database;

final class TransactionRunner
{
    public function __construct(private \PDO $db)
    {
    }

    public function run(callable $callback): mixed
    {
        if (!$this->db->beginTransaction()) {
            throw new \RuntimeException('Could not begin transaction');
        }

        try {
            $result = $callback($this->db);
            if (!$this->db->commit()) {
                throw new \RuntimeException('Could not commit transaction');
            }

            return $result;
        } catch (\Throwable $exception) {
            try {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
            } catch (\Throwable) {
                // A broken connection/rollback cannot replace the operation's
                // original error or certify that its transaction was undone.
            }

            throw $exception;
        }
    }
}
