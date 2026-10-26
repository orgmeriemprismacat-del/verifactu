<?php

declare(strict_types=1);

// Real repository with PDO doubles. No MySQL, HTTP, SOAP, secrets or DML.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Repository\FiscalQueueMetricsRepository;

final class Uc054InvalidMetricsPdo extends PDO
{
    public function __construct(
        public array $counts,
        public mixed $due = '1',
        public mixed $stale = '0',
        public mixed $head = false,
        public mixed $flow = false,
        public mixed $oldest = false
    ) {}

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (str_contains($query, 'GROUP BY STATUS')) {
            return new Uc054InvalidMetricsStatement($this->counts, null, false);
        }
        if (str_contains($query, 'SELECT COUNT(*) FROM fiscal_queue')) {
            return new Uc054InvalidMetricsStatement([], $this->due, false);
        }
        if (str_contains($query, 'SELECT ID, STATUS, ATTEMPTS')) {
            return new Uc054InvalidMetricsStatement([], null, $this->head);
        }
        if (str_contains($query, 'SELECT MIN(')) {
            return new Uc054InvalidMetricsStatement([], $this->oldest, false);
        }
        if (str_contains($query, 'SELECT NEXT_SEND_AT FROM aeat_worker_state')) {
            return new Uc054InvalidMetricsStatement([], $this->flow, false);
        }
        throw new RuntimeException('Unexpected metrics SQL in read-only fake PDO.');
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'LOCKED_AT < DATE_SUB(NOW(), INTERVAL ? SECOND)')) {
            throw new RuntimeException('Expected MySQL clock and bound interval for stale locks.');
        }
        return new Uc054InvalidMetricsStatement([], $this->stale, false);
    }
}

final class Uc054InvalidMetricsStatement extends PDOStatement
{
    public function __construct(
        private array $rows = [],
        private mixed $column = null,
        private mixed $row = false
    ) {}

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->column;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->row;
    }

    public function execute(?array $params = null): bool
    {
        if ($params !== [900]) {
            throw new RuntimeException('Stale query must use bound seconds [900].');
        }
        return true;
    }
}

$head = [
    'ID' => '42', 'STATUS' => 'PENDING', 'ATTEMPTS' => '2',
    'NEXT_RETRY_AT' => null, 'LOCKED_AT' => null,
];
$valid = [['STATUS' => 'PENDING', 'TOTAL' => '3'],
    ['STATUS' => 'SENT', 'TOTAL' => '2']];
$cases = [
    ['valid_mysql_decimal_strings', $valid, '1', '0', $head, true],
    ['valid_padded_counters', [['STATUS' => 'RETRY', 'TOTAL' => '0002']], '0001', '0000', $head, true],
    ['valid_empty_queue', [], '0', '0', false, true],
    ['invalid_status', [['STATUS' => 'UNKNOWN', 'TOTAL' => '1']], '1', '0', $head, false],
    ['duplicate_status', [['STATUS' => 'PENDING', 'TOTAL' => '1'],
        ['STATUS' => 'PENDING', 'TOTAL' => '3']], '1', '0', $head, false],
    ['invalid_count_text', [['STATUS' => 'PENDING', 'TOTAL' => 'bad']], '1', '0', $head, false],
    ['invalid_count_decimal', [['STATUS' => 'PENDING', 'TOTAL' => '1.5']], '1', '0', $head, false],
    ['invalid_count_negative', [['STATUS' => 'PENDING', 'TOTAL' => '-1']], '1', '0', $head, false],
    ['invalid_count_overflow', [['STATUS' => 'PENDING', 'TOTAL' => ((string) PHP_INT_MAX) . '0']], '1', '0', $head, false],
    ['invalid_due_false', $valid, false, '0', $head, false],
    ['invalid_due_decimal', $valid, '1.5', '0', $head, false],
    ['invalid_stale_string', $valid, '1', 'oops', $head, false],
    ['invalid_head_id', $valid, '1', '0', array_replace($head, ['ID' => 'none']), false],
    ['invalid_head_zero_id', $valid, '1', '0', array_replace($head, ['ID' => '0']), false],
    ['invalid_head_attempts', $valid, '1', '0', array_replace($head, ['ATTEMPTS' => 'bad']), false],
    ['invalid_head_attempts_overflow', $valid, '1', '0', array_replace($head, ['ATTEMPTS' => ((string) PHP_INT_MAX) . '0']), false],
    ['invalid_head_sent', $valid, '1', '0', array_replace($head, ['STATUS' => 'SENT']), false],
    ['invalid_processing_head_missing_lock', $valid, '1', '0',
        array_replace($head, ['STATUS' => 'PROCESSING', 'LOCKED_AT' => null]), false],
    ['valid_processing_head_with_lock', $valid, '1', '0',
        array_replace($head, ['STATUS' => 'PROCESSING', 'LOCKED_AT' => '2026-10-21 08:00:00']), true],
    ['invalid_processing_head_zero_attempts', $valid, '1', '0',
        array_replace($head, ['STATUS' => 'PROCESSING', 'ATTEMPTS' => '0',
            'LOCKED_AT' => '2026-10-21 08:00:00']), false],
    ['invalid_head_timestamp', $valid, '1', '0', array_replace($head, ['LOCKED_AT' => 123]), false],
    ['valid_head_timestamp', $valid, '1', '0',
        array_replace($head, ['LOCKED_AT' => '2026-10-20 12:00:00']), true],
    ['valid_head_microseconds', $valid, '1', '0',
        array_replace($head, ['NEXT_RETRY_AT' => '2026-10-20 12:00:00.123456']), true],
    ['invalid_head_zero_date', $valid, '1', '0',
        array_replace($head, ['LOCKED_AT' => '0000-00-00 00:00:00']), false],
    ['invalid_head_feb_29', $valid, '1', '0',
        array_replace($head, ['NEXT_RETRY_AT' => '2026-02-29 12:00:00']), false],
    ['valid_head_leap_date', $valid, '1', '0',
        array_replace($head, ['NEXT_RETRY_AT' => '2024-02-29 12:00:00']), true],
    ['invalid_mysql_datetime_year_0999', $valid, '1', '0',
        array_replace($head, ['NEXT_RETRY_AT' => '0999-12-31 23:59:59']), false],
    ['valid_mysql_datetime_year_1000', $valid, '1', '0',
        array_replace($head, ['NEXT_RETRY_AT' => '1000-01-01 00:00:00']), true],
    ['invalid_head_hour_24', $valid, '1', '0',
        array_replace($head, ['LOCKED_AT' => '2026-10-20 24:00:00']), false],
    ['invalid_head_second_60', $valid, '1', '0',
        array_replace($head, ['LOCKED_AT' => '2026-10-20 12:00:60']), false],
    ['invalid_head_timestamp_extra_precision', $valid, '1', '0',
        array_replace($head, ['LOCKED_AT' => '2026-10-20 12:00:00.1234567']), false],
    ['valid_flow_sentinel', $valid, '1', '0', $head, true, '9999-12-31 23:59:59'],
    ['valid_flow_future', $valid, '1', '0', $head, true, '2026-10-20 15:00:00'],
    ['invalid_flow_zero_date', $valid, '1', '0', $head, false, '0000-00-00 00:00:00'],
    ['invalid_flow_bad_text', $valid, '1', '0', $head, false, 'not-a-date'],
    ['invalid_flow_bool', $valid, '1', '0', $head, false, true],
    ['valid_oldest_datetime', $valid, '1', '0', $head, true, false, '2026-10-20 10:57:00'],
    ['invalid_oldest_datetime', $valid, '1', '0', $head, false, false, 'bad'],
];

$failures = 0;
foreach ($cases as $case) {
    [$name, $counts, $due, $stale, $headRow, $expectedOk] = $case;
    try {
        $flow = $case[6] ?? false;
        $oldest = $case[7] ?? false;
        $result = (new FiscalQueueMetricsRepository())->snapshot(
            new Uc054InvalidMetricsPdo($counts, $due, $stale, $headRow, $flow, $oldest), 900
        );
        $ok = $expectedOk && $result['counts']['PENDING'] >= 0
            && ($headRow === false || $result['head']['queue_id'] === 42)
            && is_int($result['stale_locks'])
            && ($flow !== '9999-12-31 23:59:59' || $result['flow_control_hold'] === true)
            && ($oldest === false || $result['oldest_actionable_at'] === $oldest);
    } catch (UnexpectedValueException $error) {
        $ok = !$expectedOk;
    } catch (Throwable $error) {
        $ok = false;
    }

    echo ($ok ? '[PASS] ' : '[FAIL] ') . 'UC054 metrics ' . $name . PHP_EOL;
    if (!$ok) {
        $failures++;
    }
}
exit($failures === 0 ? 0 : 1);
