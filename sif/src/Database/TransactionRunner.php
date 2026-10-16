<?php

namespace Prisma\Sif\Database;

final class TransactionRunner
{
    private ?\Closure $beforeCommit;

    public function __construct(private \PDO $db, ?callable $beforeCommit = null)
    {
        $this->beforeCommit = $beforeCommit === null ? null : \Closure::fromCallable($beforeCommit);
    }

    /** Derive a runner for a service that owns its transaction. No nested BEGIN. */
    public function withBeforeCommit(callable $observer): self
    {
        return new self($this->db, function (\PDO $db, mixed $result) use ($observer): void {
            if ($this->beforeCommit !== null) {
                ($this->beforeCommit)($db, $result);
            }
            $observer($db, $result);
        });
    }

    public function run(callable $callback): mixed
    {
        if ($this->db->beginTransaction() !== true) {
            throw new \RuntimeException('Could not begin transaction');
        }

        try {
            $result = $callback($this->db);
            if ($this->beforeCommit !== null) {
                ($this->beforeCommit)($this->db, $result);
            }
            if ($this->db->commit() !== true) {
                throw new \RuntimeException('Could not commit transaction');
            }

            return $result;
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }
}
