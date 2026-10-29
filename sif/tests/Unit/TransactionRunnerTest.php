<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Tests\Support\Assert;

final class TransactionRunnerTest
{
    public function testRollbackFailurePreservesOriginalErrorAndUncertainState(): void
    {
        $db = new SpyPdo(); $db->failRollback = true;
        $original = new \RuntimeException('original business error');
        $actual = Assert::throws(\RuntimeException::class, fn () => (new TransactionRunner($db))->run(
            static function () use ($original): void { throw $original; }));
        Assert::same($original, $actual);
        Assert::same(true, $db->inTransaction());
    }

    public function testConnectionLossDuringStateCheckPreservesOriginalError(): void
    {
        $db = new SpyPdo(); $original = new \RuntimeException('original SQL error');
        $actual = Assert::throws(\RuntimeException::class, fn () => (new TransactionRunner($db))->run(
            static function () use ($db, $original): void { $db->brokenState = true; throw $original; }));
        Assert::same($original, $actual);
        Assert::same(['begin'], $db->calls);
    }

    public function testSilentBeginFailureNeverRunsCallback(): void
    {
        $db = new SpyPdo();
        $db->failBegin = true;
        $called = false;
        Assert::throws(\RuntimeException::class, static function () use ($db, &$called): void {
            (new TransactionRunner($db))->run(static function () use (&$called): void {
                $called = true;
            });
        });
        Assert::same(false, $called);
        Assert::same(['begin'], $db->calls);
    }

    public function testSilentCommitFailureRollsBackAndCannotReturnSuccess(): void
    {
        $db = new SpyPdo();
        $db->failCommit = true;
        Assert::throws(\RuntimeException::class, static function () use ($db): void {
            (new TransactionRunner($db))->run(static fn (): string => 'must not return');
        });
        Assert::same(['begin', 'commit', 'rollback'], $db->calls);
        Assert::same(false, $db->inTransaction());
    }

    public function testRunCommitsSuccessfulCallback(): void
    {
        $db = new SpyPdo();
        $runner = new TransactionRunner($db);

        $result = $runner->run(static fn (\PDO $pdo): string => $pdo instanceof SpyPdo ? 'ok' : 'wrong');

        Assert::same('ok', $result);
        Assert::same(['begin', 'commit'], $db->calls);
    }

    public function testRunRollsBackWhenCallbackThrows(): void
    {
        $db = new SpyPdo();
        $runner = new TransactionRunner($db);

        try {
            $runner->run(static function (): void {
                throw new \RuntimeException('boom');
            });
            Assert::fail('Expected exception was not thrown');
        } catch (\RuntimeException $exception) {
            Assert::same('boom', $exception->getMessage());
        }

        Assert::same(['begin', 'rollback'], $db->calls);
    }
}

final class SpyPdo extends \PDO
{
    public array $calls = [];
    public bool $failBegin = false;
    public bool $failCommit = false;
    public bool $failRollback = false;
    public bool $brokenState = false;
    private bool $active = false;

    public function __construct()
    {
    }

    public function beginTransaction(): bool
    {
        $this->calls[] = 'begin';
        if ($this->failBegin) {
            return false;
        }
        $this->active = true;
        return true;
    }

    public function commit(): bool
    {
        $this->calls[] = 'commit';
        if ($this->failCommit) {
            return false;
        }
        $this->active = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->calls[] = 'rollback';
        if ($this->failRollback) { throw new \RuntimeException('rollback unavailable'); }
        $this->active = false;
        return true;
    }

    public function inTransaction(): bool
    {
        if ($this->brokenState) { throw new \RuntimeException('connection lost'); }
        return $this->active;
    }
}
