<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

/**
 * No connection is opened. Script only the queue/worker guard protocol, not
 * MySQL locking semantics. Unexpected SQL is an error, never a fake success.
 */
final class RedsysGuardPdo extends \PDO
{
    public int $updateCount = 0;
    public bool $ownsClaim = true;
    public bool $open = false;
    public bool $rolledBack = false;
    public int $commits = 0;
    public bool $orderLockHeld = false;
    public string $lastSql = '';
    public array $lastParams = [];
    public string $lastQueueWriteSql = '';
    public array $lastQueueWriteParams = [];
    public array $events = [];

    public function __construct() {}

    public function beginTransaction(): bool
    {
        Assert::same(false, $this->open);
        $this->events[] = 'tx.begin';
        return $this->open = true;
    }

    public function inTransaction(): bool { return $this->open; }

    public function commit(): bool
    {
        Assert::same(true, $this->open);
        $this->open = false;
        ++$this->commits;
        $this->events[] = 'tx.commit';
        return true;
    }

    public function rollBack(): bool
    {
        Assert::same(true, $this->open);
        $this->open = false;
        $this->rolledBack = true;
        $this->events[] = 'tx.rollback';
        return true;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new RedsysGuardPdoStatement($this, $query);
    }

    /** Internal test protocol; no real SQL execution. */
    public function executeScript(string $query, array $params): array
    {
        $sql = preg_replace('/\s+/', ' ', trim($query));
        $this->lastSql = $sql;
        $this->lastParams = $params;
        if (str_starts_with($sql, 'SELECT DISTINCT n.DS_ORDER')) {
            $this->events[] = 'recovery.scan';
            return ['rows' => []];
        }
        if (str_starts_with($sql, 'SELECT GET_LOCK')) {
            Assert::same(false, $this->orderLockHeld);
            $this->orderLockHeld = true;
            $this->events[] = 'lock.acquire';
            return ['column' => 1];
        }
        if (str_starts_with($sql, 'SELECT RELEASE_LOCK')) {
            Assert::same(true, $this->orderLockHeld);
            $this->orderLockHeld = false;
            $this->events[] = 'lock.release';
            return ['column' => 1];
        }
        if (str_starts_with($sql, 'UPDATE redsys_callback_queue q JOIN')) {
            Assert::same(true, $this->orderLockHeld);
            Assert::same(false, $this->open);
            $this->events[] = 'recovery.update';
            return ['affected' => 0];
        }
        if (str_starts_with($sql, 'SELECT q.*')) {
            Assert::same(true, $this->open);
            $this->events[] = 'claim.read';
            return ['row' => ['ID' => 17, 'DS_ORDER' => 'ORDER1',
                'ATTEMPTS' => 0, 'STATUS' => 'QUEUED']];
        }
        if (str_starts_with($sql, "UPDATE redsys_callback_queue SET STATUS = 'PROCESSING'")) {
            Assert::same(true, $this->open);
            $this->events[] = 'claim.update';
            $this->lastQueueWriteSql = $sql;
            $this->lastQueueWriteParams = $params;
            return ['affected' => $this->updateCount];
        }
        if (str_starts_with($sql, 'SELECT 1 FROM redsys_callback_queue')) {
            $this->assertProcessingBoundary();
            Assert::same([17, 'worker-a', 'worker-a', 1], $params);
            $this->events[] = 'guard.owner';
            return ['column' => $this->ownsClaim ? 1 : false];
        }
        if (str_contains($sql, 'FROM redsys_payment_intent i')) {
            $this->assertProcessingBoundary();
            $this->events[] = 'guard.intent';
            return ['row' => ['STATUS' => 'PENDING', 'REVOKED_INTENT' => null]];
        }
        if (str_contains($sql, 'FROM redsys_signed_callback_evidence')) {
            $this->assertProcessingBoundary();
            $this->events[] = 'guard.evidence';
            return ['rows' => []]; // Explicit pre-journal compatibility fixture.
        }
        if (str_starts_with($sql, "UPDATE redsys_callback_queue SET STATUS = 'PROCESSED'")) {
            $this->assertProcessingBoundary();
            $this->events[] = 'queue.processed';
            $this->lastQueueWriteSql = $sql;
            $this->lastQueueWriteParams = $params;
            return ['affected' => 1];
        }
        throw new \LogicException('Unexpected SQL in Redsys guard double: ' . $sql);
    }

    public function assertProcessingBoundary(): void
    {
        Assert::same(false, $this->open);
        Assert::same(1, $this->commits);
        Assert::same(true, $this->orderLockHeld);
    }
}

final class RedsysGuardPdoStatement extends \PDOStatement
{
    private array $result = [];
    public function __construct(private RedsysGuardPdo $owner, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->result = $this->owner->executeScript($this->sql, $params ?? []);
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->result['column'] ?? false; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    { return $this->result['rows'] ?? []; }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    { return $this->result['row'] ?? false; }
    public function rowCount(): int { return $this->result['affected'] ?? 0; }
}
