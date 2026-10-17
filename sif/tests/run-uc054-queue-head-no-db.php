<?php

// UC-054 queue head projection with PDO doubles. No MySQL, SOAP or network.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Repository\FiscalQueueMetricsRepository;

final class Uc054QueueHeadPdo extends \PDO
{
    public array $sql = [];

    public function __construct(private ?array $headRow)
    {
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        $this->sql[] = $query;
        if (str_contains($query, 'GROUP BY STATUS')) {
            return new Uc054QueueHeadStatement([
                ['STATUS' => 'PENDING', 'TOTAL' => '2'],
                ['STATUS' => 'REVIEW', 'TOTAL' => '1'],
            ]);
        }
        if (str_contains($query, 'SELECT COUNT(*) FROM fiscal_queue')) {
            return new Uc054QueueHeadStatement(null, 2);
        }
        if (str_contains($query, 'SELECT MIN(')) {
            return new Uc054QueueHeadStatement(null, '2026-10-18 00:00:00');
        }
        if (str_contains($query, 'SELECT ID, STATUS, ATTEMPTS, NEXT_RETRY_AT, LOCKED_AT')) {
            return new Uc054QueueHeadStatement(null, null, $this->headRow);
        }

        throw new \RuntimeException('Unexpected SQL in UC054 queue head SELECT fixture.');
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->sql[] = $query;
        if (!str_contains($query, "WHERE STATUS = 'PROCESSING'")) {
            throw new \RuntimeException('Unexpected prepared SQL in UC054 queue head fixture.');
        }
        return new Uc054QueueHeadStatement(null, 1);
    }
}

final class Uc054QueueHeadStatement extends \PDOStatement
{
    public function __construct(
        private ?array $all = null,
        private mixed $column = null,
        private ?array $row = null
    ) {
    }

    public function execute(?array $params = null): bool
    {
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
];

$failed = 0;
foreach ($cases as $case) {
    try {
        $db = new Uc054QueueHeadPdo($case['head']);
        $metrics = (new FiscalQueueMetricsRepository())->snapshot($db, 900);
        if (($metrics['head'] ?? null) !== $case['expected']) {
            throw new \RuntimeException('Projected head differs from the selected fiscal order head.');
        }
        if ($metrics['counts']['REVIEW'] !== 1 || $metrics['due'] !== 2
            || $metrics['stale_locks'] !== 1
        ) {
            throw new \RuntimeException('Existing queue metrics changed.');
        }
        $joined = implode("\n", $db->sql);
        foreach (["WHERE STATUS <> 'SENT'", 'ORDER BY ID LIMIT 1'] as $predicate) {
            if (!str_contains($joined, $predicate)) {
                throw new \RuntimeException('Head selection no longer matches the serial fiscal worker.');
            }
        }
        foreach ($db->sql as $sql) {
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
