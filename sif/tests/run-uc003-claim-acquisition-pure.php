<?php

declare(strict_types=1);

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;

require __DIR__ . '/bootstrap.php';

/**
 * Isolated PDO simulation, NOT a test of MySQL row locks or parallel sessions.
 * It verifies the real repository's observable claim and result contracts.
 */
final class Uc003ClaimStatement extends PDOStatement
{
    public function __construct(private Uc003ClaimPdo $owner, private bool $select) {}

    public function execute(?array $params = null): bool
    {
        $this->owner->lastParams = $params ?? [];
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->select ? ['ID' => 17, 'ATTEMPTS' => 0, 'STATUS' => 'QUEUED'] : false;
    }

    public function rowCount(): int
    {
        return $this->owner->updatedRows;
    }
}

final class Uc003ClaimPdo extends PDO
{
    public int $updatedRows = 0;
    public bool $transaction = false;
    public bool $rolledBack = false;
    public int $commits = 0;
    public int $prepares = 0;
    public string $lastSql = '';
    public array $lastParams = [];

    public function __construct() {}

    public function beginTransaction(): bool
    {
        $this->transaction = true;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->transaction;
    }

    public function commit(): bool
    {
        ++$this->commits;
        $this->transaction = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->rolledBack = true;
        $this->transaction = false;
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepares;
        $this->lastSql = $query;
        return new Uc003ClaimStatement($this, str_contains($query, 'SELECT q.*'));
    }
}

$checks = 0;
function ensureUc003(bool $condition, string $name): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException('FAILED: ' . $name);
    }
    ++$checks;
    echo '[PASS] ' . $name . PHP_EOL;
}

function rejectsUc003(callable $action, int $code, string $name): void
{
    try {
        $action();
    } catch (SifException $e) {
        ensureUc003($e->getCode() === $code, $name);
        return;
    }
    throw new RuntimeException('FAILED: ' . $name . ' did not throw');
}

$repository = new RedsysCallbackQueueRepository(new UuidGenerator());
$now = new DateTimeImmutable('2030-06-19 10:00:00');

$emptyIdentity = new Uc003ClaimPdo();
rejectsUc003(fn () => $repository->claimNext($emptyIdentity, '  ', $now), 422, 'missing worker ID rejected');
ensureUc003($emptyIdentity->prepares === 0 && !$emptyIdentity->transaction, 'worker ID rejected before SQL');

$lost = new Uc003ClaimPdo();
rejectsUc003(fn () => $repository->claimNext($lost, 'unit-worker', $now), 409, 'lost claim rejected');
ensureUc003($lost->rolledBack && $lost->commits === 0, 'lost claim rolls back');
ensureUc003(str_contains($lost->lastSql, "AND STATUS IN ('QUEUED', 'RETRY')"), 'claim update checks old state');
ensureUc003($lost->lastParams === ['2030-06-19 10:00:00', 'unit-worker', 17], 'claim binds expected parameters');

$owned = new Uc003ClaimPdo();
$owned->updatedRows = 1;
$job = $repository->claimNext($owned, 'unit-worker', $now);
ensureUc003($owned->commits === 1 && !$owned->rolledBack, 'owned claim commits');
ensureUc003(is_array($job) && $job['LOCKED_BY'] === 'unit-worker' && $job['ATTEMPTS'] === 1, 'owned job returns lease identity');

$invalidDb = new Uc003ClaimPdo();
$invalidResults = [
    ['ok' => false, 'uuid_factura' => 'f', 'uuid_payment' => 'p'],
    ['ok' => true, 'uuid_factura' => '', 'uuid_payment' => 'p'],
    ['ok' => true, 'uuid_factura' => 'f', 'uuid_payment' => null],
    ['ok' => 1, 'uuid_factura' => 'f', 'uuid_payment' => 'p'],
];
foreach ($invalidResults as $index => $result) {
    rejectsUc003(fn () => $repository->markProcessed($invalidDb, 17, $result, $now, 'unit-worker', 1), 409, 'invalid processed result ' . $index);
}
ensureUc003($invalidDb->prepares === 0, 'invalid result rejected before SQL');

$completeDb = new Uc003ClaimPdo();
$completeDb->updatedRows = 1;
$repository->markProcessed($completeDb, 17, [
    'ok' => true,
    'uuid_factura' => '11111111-1111-4111-8111-111111111111',
    'uuid_payment' => '22222222-2222-4222-8222-222222222222',
], $now, 'unit-worker', 1);
ensureUc003(str_contains($completeDb->lastSql, "STATUS = 'PROCESSED'"), 'complete result reaches persistence');
ensureUc003($completeDb->lastParams[4] === 17, 'processed job identity bound');
ensureUc003(array_slice($completeDb->lastParams, -2) === ['unit-worker', 1], 'processed lease identity bound');

echo sprintf('UC-003 pure queue guards: %d checks passed, 0 failed', $checks) . PHP_EOL;
