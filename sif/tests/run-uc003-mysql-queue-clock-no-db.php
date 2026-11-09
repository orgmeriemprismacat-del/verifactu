<?php

declare(strict_types=1);

/**
 * UC-003/052: the queue stores MySQL-session-local DATETIME values.
 * Test the real clock + claim repository with a PDO double. No real MySQL,
 * HTTP, payment, invoice, bank, secrets or fiscal mutation.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Service\RedsysCallbackQueueClock;

final class QueueClockStatement extends PDOStatement
{
    private array $parameters = [];
    public function __construct(private QueueClockPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->parameters = $params ?? [];
        $this->db->executed[] = ['sql' => $this->sql, 'params' => $this->parameters];
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->db->wallTime; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (!str_contains($this->sql, 'SELECT q.*')) return false;
        $cutoff = $this->parameters[count($this->parameters) - 1] ?? '';
        return is_string($cutoff) && $cutoff >= $this->db->availableAt
            ? ['ID' => 42, 'STATUS' => 'QUEUED', 'ATTEMPTS' => 0]
            : false;
    }
    public function rowCount(): int { return 1; }
}

final class QueueClockPdo extends PDO
{
    public bool $transaction = false;
    public array $executed = [];
    public function __construct(public mixed $wallTime, public string $availableAt = '2026-11-09 19:50:17') {}
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query !== 'SELECT NOW()') throw new LogicException('Unexpected query');
        return new QueueClockStatement($this, $query);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    { return new QueueClockStatement($this, $query); }
    public function beginTransaction(): bool { return $this->transaction = true; }
    public function inTransaction(): bool { return $this->transaction; }
    public function commit(): bool { $this->transaction = false; return true; }
    public function rollBack(): bool { $this->transaction = false; return true; }
}

$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$passed;
    echo 'PASS ', $label, PHP_EOL;
};

$originalTimezone = date_default_timezone_get();
try {
    $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
    foreach (['UTC', 'Europe/Madrid', 'Pacific/Honolulu'] as $phpZone) {
        date_default_timezone_set($phpZone);
        $db = new QueueClockPdo('2026-11-09 20:04:15');
        $clock = RedsysCallbackQueueClock::now($db);
        $check($clock->format('Y-m-d H:i:s') === '2026-11-09 20:04:15',
            'same MySQL wall time with PHP=' . $phpZone);
        $check($clock->modify('-15 minutes')->format('Y-m-d H:i:s') === '2026-11-09 19:49:15',
            'same stale cutoff with PHP=' . $phpZone);
        $check($clock->modify('+5 minutes')->format('Y-m-d H:i:s') === '2026-11-09 20:09:15',
            'same retry cutoff with PHP=' . $phpZone);
        $claimed = $queue->claimNext($db, 'fixture-worker', $clock);
        $check(($claimed['STATUS'] ?? null) === 'PROCESSING' && ($claimed['ATTEMPTS'] ?? 0) === 1,
            'queued 19:50 job claimed at MySQL 20:04, PHP=' . $phpZone);
        $update = array_values(array_filter($db->executed,
            static fn(array $entry): bool => str_contains($entry['sql'], 'UPDATE redsys_callback_queue')));
        $check(count($update) === 1 && $update[0]['params'] === ['2026-11-09 20:04:15', 'fixture-worker', 42],
            'lock timestamp persists MySQL wall time with PHP=' . $phpZone);
    }

    $db = new QueueClockPdo('2026-11-09 19:04:15');
    $pending = $queue->claimNext($db, 'fixture-worker', RedsysCallbackQueueClock::now($db));
    $check($pending === null, 'not yet eligible queue job is not claimed');

    foreach (['', '2026-02-30 20:04:15', '2026-11-09T20:04:15Z', null] as $bad) {
        $rejected = false;
        try { RedsysCallbackQueueClock::now(new QueueClockPdo($bad)); }
        catch (RuntimeException) { $rejected = true; }
        $check($rejected, 'invalid MySQL wall time fails closed');
    }

    $source = file_get_contents(dirname(__DIR__) . '/scripts/process-redsys-callback-queue.php');
    $health = file_get_contents(dirname(__DIR__) . '/scripts/verify-redsys-callback-queue-health.php');
    $inspect = file_get_contents(dirname(__DIR__) . '/scripts/inspect-redsys-callback-queue.php');
    foreach (['worker' => $source, 'health' => $health, 'inspector' => $inspect] as $name => $body) {
        $check(is_string($body) && str_contains($body, 'RedsysCallbackQueueClock::now($db)'),
            $name . ' uses MySQL wall clock');
    }
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__) . '/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
    $check(count(array_filter($manifest['sifFiles'] ?? [],
        static fn(string $path): bool => $path === 'src/Service/RedsysCallbackQueueClock.php')) === 1,
        'PAY release includes clock dependency exactly once');
} finally {
    date_default_timezone_set($originalTimezone);
}

echo "UC-003 MySQL queue clock: {$passed} passed, 0 failed. No real DB or economic effects.", PHP_EOL;
