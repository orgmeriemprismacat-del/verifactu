<?php

// UC-054 queue head projection with PDO doubles. No MySQL, SOAP or network.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Repository\FiscalQueueMetricsRepository;

final class Uc054QueueHeadPdo extends \PDO
{
    public array $sql = [];
    public ?array $staleParams = null;

    public function __construct(private ?array $headRow, private bool $held = false)
    {
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        $this->sql[] = $query;
        if (str_contains($query, 'GROUP BY STATUS')) {
            return new Uc054QueueHeadStatement($this->headRow === null ? [
                ['STATUS' => 'SENT', 'TOTAL' => '2'],
            ] : [
                ['STATUS' => 'PENDING', 'TOTAL' => '2'],
                ['STATUS' => 'REVIEW', 'TOTAL' => '1'],
            ]);
        }
        if (str_contains($query, 'SELECT COUNT(*) FROM fiscal_queue')) {
            return new Uc054QueueHeadStatement(null, $this->headRow === null ? 0 : 2);
        }
        if (str_contains($query, 'SELECT MIN(')) {
            return new Uc054QueueHeadStatement(null, $this->headRow === null ? null : '2026-10-18 00:00:00');
        }
        if (str_contains($query, "WHERE STATUS = 'DEAD_LETTER' ORDER BY ID")) {
            return new Uc054QueueHeadStatement();
        }
        if (str_contains($query, 'SELECT NEXT_SEND_AT FROM aeat_worker_state WHERE ID = 1')) {
            return new Uc054QueueHeadStatement(null, $this->held ? '9999-12-31 23:59:59' : null);
        }

        throw new \RuntimeException('Unexpected SQL in UC054 queue head SELECT fixture.');
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->sql[] = $query;
        if (str_contains($query, "WHERE STATUS <> 'SENT'")) {
            return new Uc054QueueHeadStatement(null, null, $this->headRow);
        }
        if (!str_contains($query, "WHERE STATUS = 'PROCESSING'")) {
            throw new \RuntimeException('Unexpected prepared SQL in UC054 queue head fixture.');
        }
        return new Uc054QueueHeadStatement(
            null,
            $this->headRow === null ? 0 : 1,
            null,
            $this
        );
    }
}

final class Uc054QueueHeadStatement extends \PDOStatement
{
    public function __construct(
        private ?array $all = null,
        private mixed $column = null,
        private ?array $row = null,
        private ?Uc054QueueHeadPdo $staleOwner = null
    ) {
    }

    public function execute(?array $params = null): bool
    {
        if ($this->staleOwner !== null) {
            $this->staleOwner->staleParams = $params;
        }
        return true;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->all ?? [];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->column;
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->row ?? false;
    }
}

$cases = [
    ['name' => 'review_head', 'head' => [
        'ID' => '7', 'STATUS' => 'REVIEW', 'ATTEMPTS' => '2',
        'NEXT_RETRY_AT' => null, 'LOCKED_AT' => null,
    ], 'expected' => [
        'queue_id' => 7, 'status' => 'REVIEW', 'attempts' => 2,
        'next_retry_at' => null, 'locked_at' => null,
    ]],
    ['name' => 'retry_head', 'head' => [
        'ID' => '12', 'STATUS' => 'RETRY', 'ATTEMPTS' => '1',
        'NEXT_RETRY_AT' => '2026-10-18 13:00:00', 'LOCKED_AT' => null,
    ], 'expected' => [
        'queue_id' => 12, 'status' => 'RETRY', 'attempts' => 1,
        'next_retry_at' => '2026-10-18 13:00:00', 'locked_at' => null,
    ]],
    ['name' => 'processing_head', 'head' => [
        'ID' => '20', 'STATUS' => 'PROCESSING', 'ATTEMPTS' => '3',
        'NEXT_RETRY_AT' => null, 'LOCKED_AT' => '2026-10-18 00:00:00',
    ], 'expected' => [
        'queue_id' => 20, 'status' => 'PROCESSING', 'attempts' => 3,
        'next_retry_at' => null, 'locked_at' => '2026-10-18 00:00:00',
    ]],
    ['name' => 'empty_head', 'head' => null, 'expected' => null],
    ['name' => 'flow_control_hold', 'head' => [
        'ID' => '7', 'STATUS' => 'REVIEW', 'ATTEMPTS' => '2',
        'NEXT_RETRY_AT' => null, 'LOCKED_AT' => null,
    ], 'held' => true, 'expected' => [
        'queue_id' => 7, 'status' => 'REVIEW', 'attempts' => 2,
        'next_retry_at' => null, 'locked_at' => null,
    ]],
    ['name' => 'hold_without_head', 'head' => null, 'held' => true, 'expected' => null],
];

$failed = 0;
foreach ($cases as $case) {
    try {
        $db = new Uc054QueueHeadPdo($case['head'], $case['held'] ?? false);
        $metrics = (new FiscalQueueMetricsRepository())->snapshot($db, 900);
        if (($metrics['head'] ?? null) !== $case['expected']) {
            throw new \RuntimeException('Projected head differs from the selected fiscal order head.');
        }
        if ($metrics['flow_control_hold'] !== ($case['held'] ?? false)) {
            throw new \RuntimeException('Flow-control HOLD was not read correctly.');
        }
        if ($metrics['resolved_terminal'] !== 0 || $metrics['unresolved_dead_letter'] !== 0) {
            throw new \RuntimeException('Unexpected terminal resolution counters.');
        }
        $expectedReview = $case['head'] === null ? 0 : 1;
        $expectedDue = $case['head'] === null ? 0 : 2;
        $expectedStale = $case['head'] === null ? 0 : 1;
        if ($metrics['counts']['REVIEW'] !== $expectedReview || $metrics['due'] !== $expectedDue
            || $metrics['stale_locks'] !== $expectedStale
        ) {
            throw new \RuntimeException('Existing queue metrics changed.');
        }
        if ($db->staleParams !== [900]) {
            throw new \RuntimeException('Stale interval must use numeric MySQL-bound seconds.');
        }
        $joined = implode("\n", $db->sql);
        foreach ([
            "WHERE STATUS <> 'SENT'",
            'ORDER BY ID LIMIT 1',
            'SELECT NEXT_SEND_AT FROM aeat_worker_state WHERE ID = 1',
            'LOCKED_AT < DATE_SUB(NOW(), INTERVAL ? SECOND)',
        ] as $predicate) {
            if (!str_contains($joined, $predicate)) {
                throw new \RuntimeException('Head selection no longer matches the serial fiscal worker.');
            }
        }
        foreach ($db->sql as $sql) {
            if (str_contains($sql, "LOCKED_AT < ?")) {
                throw new \RuntimeException('Stale query uses PHP host clock instead of MySQL NOW().');
            }
            if (preg_match('/^\s*(?:UPDATE|DELETE|INSERT|ALTER|DROP)\b/i', $sql)) {
                throw new \RuntimeException('Metrics query attempted a mutation.');
            }
        }
        echo '[PASS] UC054 ' . $case['name'] . PHP_EOL;
    } catch (\Throwable $error) {
        fwrite(STDERR, '[FAIL] UC054 ' . $case['name'] . ': ' . $error->getMessage() . PHP_EOL);
        $failed++;
    }
}

exit($failed === 0 ? 0 : 1);
