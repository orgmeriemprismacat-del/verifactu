<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;

final class TransactionRunnerFailureTest
{
    public function testFalseBeginNeverInvokesTheWriter(): void
    {
        $db = new FailureBoundaryPdo();
        $db->beginResult = false;
        $called = false;
        Assert::throws(SifException::class, function () use ($db, &$called): void {
            (new TransactionRunner($db))->run(function () use (&$called): void {
                $called = true;
            });
        }, 503);
        Assert::same(false, $called);
        Assert::same(['begin'], $db->calls);
    }

    public function testFalseCommitCannotReturnFiscalSuccess(): void
    {
        foreach ([false, true] as $durable) {
            $db = new FailureBoundaryPdo();
            $db->commitResult = false;
            $db->durableAtCommit = $durable;
            $writes = 0;
            $error = Assert::throws(SifException::class, function () use ($db, &$writes): void {
                (new TransactionRunner($db))->run(function () use (&$writes): array {
                    $writes++;
                    return ['ok' => true, 'record_type' => 'SUBSANACIO'];
                });
            }, 503);
            Assert::stringContainsString('reconcile', $error->getMessage());
            Assert::same(1, $writes);
            Assert::same($durable ? ['begin', 'commit'] : ['begin', 'commit', 'rollback'], $db->calls);
        }
    }

    public function testRollbackExceptionNeverHidesTheCommitFailure(): void
    {
        $db = new FailureBoundaryPdo();
        $original = new \RuntimeException('commit acknowledgement lost');
        $db->commitError = $original;
        $db->rollbackError = new \RuntimeException('cleanup failed');
        $caught = Assert::throws(\RuntimeException::class,
            fn () => (new TransactionRunner($db))->run(static fn (): string => 'result'));
        Assert::same($original, $caught);
        Assert::same(['begin', 'commit', 'rollback'], $db->calls);
    }

    public function testRollbackExceptionNeverHidesTheCallbackFailure(): void
    {
        $db = new FailureBoundaryPdo();
        $db->rollbackError = new \RuntimeException('cleanup failed');
        $original = new \RuntimeException('writer failed');
        $caught = Assert::throws(\RuntimeException::class,
            fn () => (new TransactionRunner($db))->run(static fn () => throw $original));
        Assert::same($original, $caught);
        Assert::same(['begin', 'rollback'], $db->calls);
    }

    public function testCommitExceptionAfterDurabilityNeverRetriesTheCallback(): void
    {
        $db = new FailureBoundaryPdo();
        $db->durableAtCommit = true;
        $db->commitError = new \RuntimeException('commit acknowledgement lost');
        $writes = 0;
        $caught = Assert::throws(\RuntimeException::class, function () use ($db, &$writes): void {
            (new TransactionRunner($db))->run(function () use (&$writes): string {
                $writes++;
                return 'fiscal result';
            });
        });
        Assert::same($db->commitError, $caught);
        Assert::same(1, $writes);
        Assert::same(['begin', 'commit'], $db->calls);
    }
}

/** Protocol fault injection only; no PDO connection or real persistence. */
final class FailureBoundaryPdo extends \PDO
{
    public array $calls = [];
    public bool $beginResult = true;
    public bool $commitResult = true;
    public bool $durableAtCommit = false;
    public ?\Throwable $commitError = null;
    public ?\Throwable $rollbackError = null;
    private bool $active = false;

    public function __construct() {}

    public function beginTransaction(): bool
    {
        $this->calls[] = 'begin';
        $this->active = $this->beginResult;
        return $this->beginResult;
    }

    public function commit(): bool
    {
        $this->calls[] = 'commit';
        if ($this->durableAtCommit || ($this->commitResult && $this->commitError === null)) {
            $this->active = false;
        }
        if ($this->commitError !== null) {
            throw $this->commitError;
        }
        return $this->commitResult;
    }

    public function rollBack(): bool
    {
        $this->calls[] = 'rollback';
        if ($this->rollbackError !== null) {
            throw $this->rollbackError;
        }
        $this->active = false;
        return true;
    }

    public function inTransaction(): bool { return $this->active; }
}
