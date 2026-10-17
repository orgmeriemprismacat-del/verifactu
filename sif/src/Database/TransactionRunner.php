<?php

namespace Prisma\Sif\Database;

use Prisma\Sif\Exception\CommitOutcomeUnknownException;

final class TransactionRunner
{
    private ?\Closure $beforeCommit;
    private ?\Closure $afterCommit;
    private ?\Closure $beforeBegin;

    public function __construct(
        private \PDO $db,
        ?callable $beforeCommit = null,
        ?callable $afterCommit = null,
        ?callable $beforeBegin = null
    ) {
        $this->beforeCommit = $beforeCommit === null ? null : \Closure::fromCallable($beforeCommit);
        $this->afterCommit = $afterCommit === null ? null : \Closure::fromCallable($afterCommit);
        $this->beforeBegin = $beforeBegin === null ? null : \Closure::fromCallable($beforeBegin);
    }

    /** Derive a runner for a service that owns its transaction. No nested BEGIN. */
    public function withBeforeCommit(callable $observer): self
    {
        return new self($this->db, function (\PDO $db, mixed $result) use ($observer): void {
            if ($this->beforeCommit !== null) {
                ($this->beforeCommit)($db, $result);
            }
            $observer($db, $result);
        }, $this->afterCommit, $this->beforeBegin);
    }

    /** Observe a confirmed commit, before any previously configured post-commit hook. */
    public function withAfterCommit(callable $observer): self
    {
        return new self($this->db, $this->beforeCommit, function (\PDO $db, mixed $result) use ($observer): void {
            $observer($db, $result);
            if ($this->afterCommit !== null) {
                ($this->afterCommit)($db, $result);
            }
        }, $this->beforeBegin);
    }

    /**
     * Opt-in lease: do not enter a second transaction on a gateway that must
     * own exactly one commit. The guard is evaluated before BEGIN and before
     * executing an operation (unlike a beforeCommit-only guard).
     * The closure is shared by all subsequently derived runner instances.
     */
    public function withSingleUse(): self
    {
        $used = false;
        return new self($this->db, $this->beforeCommit, $this->afterCommit, function () use (&$used): void {
            if ($used) {
                throw new \LogicException('Audited transaction runner may run only once');
            }
            if ($this->beforeBegin !== null) {
                ($this->beforeBegin)();
            }
            $used = true;
        });
    }

    public function run(callable $callback): mixed
    {
        if ($this->beforeBegin !== null) {
            ($this->beforeBegin)();
        }
        if ($this->db->beginTransaction() !== true) {
            throw new \RuntimeException('Could not begin transaction');
        }

        $commitAttempted = false;
        $commitConfirmed = false;
        try {
            $result = $callback($this->db);
            if ($this->beforeCommit !== null) {
                ($this->beforeCommit)($this->db, $result);
            }
            $commitAttempted = true;
            if ($this->db->commit() !== true) {
                throw new \RuntimeException('Could not confirm transaction commit');
            }
            $commitConfirmed = true;
            if ($this->afterCommit !== null) {
                ($this->afterCommit)($this->db, $result);
            }

            return $result;
        } catch (\Throwable $exception) {
            if (!$commitConfirmed) {
                try {
                    if ($this->db->inTransaction()) {
                        $this->db->rollBack();
                    }
                } catch (\Throwable) {
                    // A broken connection or rejected rollback must not hide
                    // the original exception or manufacture certainty.
                }
            }
            if ($commitAttempted && !$commitConfirmed) {
                throw new CommitOutcomeUnknownException(
                    'Transaction COMMIT outcome is unknown; reconcile before retry', 0, $exception
                );
            }
            throw $exception;
        }
    }
}
