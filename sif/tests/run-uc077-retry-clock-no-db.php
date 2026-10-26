<?php

declare(strict_types=1);

// Exercise the real failure handler + repository without issuing SQL or SOAP.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\FiscalQueueRepository;
use Prisma\Sif\Service\FiscalQueueProcessor;

final class Uc077RetryStatement extends PDOStatement
{
    public function __construct(private Uc077RetryPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool { $this->db->executed[] = [$this->sql, $params]; return true; }
    public function fetchColumn(int $column = 0): mixed { return $this->db->deadline; }
    public function rowCount(): int { return 1; }
}
final class Uc077RetryPdo extends PDO
{
    public array $executed = [];
    public bool $active = false;
    public bool $rolledBack = false;
    public function __construct(public mixed $deadline = '2026-10-26 12:01:00') {}
    public function beginTransaction(): bool { $this->active = true; return true; }
    public function inTransaction(): bool { return $this->active; }
    public function commit(): bool { $this->active = false; return true; }
    public function rollBack(): bool { $this->rolledBack = true; $this->active = false; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!$this->active) { throw new LogicException('Retry SQL outside transaction'); }
        if (!str_starts_with(ltrim($query), 'SELECT DATE_ADD(')
            && !str_starts_with(ltrim($query), 'UPDATE fiscal_queue')) {
            throw new LogicException('Unexpected retry query');
        }
        return new Uc077RetryStatement($this, $query);
    }
}
function uc077Retry(Uc077RetryPdo $db, int $attempts = 1, int $base = 60, int $cap = 3600): array
{
    $processor = new FiscalQueueProcessor(new TransactionRunner($db), new FiscalQueueRepository(),
        new class implements AeatTransport {
            public function send(array $fiscalPayload): array { throw new LogicException('SOAP forbidden'); }
        }, PHP_INT_MAX, $base, $cap);
    // Reach this internal branch without faking the unrelated claim/integrity path.
    return (new ReflectionMethod($processor, 'failure'))->invoke($processor,
        ['ID' => 1, 'ATTEMPTS' => $attempts, 'CLAIM_TOKEN' => '11111111-2222-4333-8444-555555555555'],
        new RuntimeException('synthetic retryable failure'));
}
$failed = 0;
$previousTimezone = date_default_timezone_get();
try {
    foreach ([['UTC', 1, 60, 3600, 60], ['Pacific/Honolulu', 1, 60, 3600, 60],
        ['Europe/Madrid', 2, 60, 3600, 120], ['UTC', 99, 60, 3600, 3600],
        ['UTC', 62, 1, PHP_INT_MAX, 2305843009213693952],
        ['UTC', 63, 1, PHP_INT_MAX, 4611686018427387904],
        ['UTC', 64, 1, PHP_INT_MAX, PHP_INT_MAX],
        ['UTC', 1000, 1, PHP_INT_MAX, PHP_INT_MAX]] as $index => [$zone, $attempt, $base, $cap, $expected]) {
        try {
            date_default_timezone_set($zone);
            $db = new Uc077RetryPdo();
            $result = uc077Retry($db, $attempt, $base, $cap);
            if (count($db->executed) !== 2
                || $db->executed[0] !== ['SELECT DATE_ADD(NOW(), INTERVAL ? SECOND)', [$expected]]
                || $db->executed[1][1][2] !== $db->deadline
                || $result['next_retry_at'] !== $db->deadline
                || $result['queue_status'] !== 'RETRY'
                || $db->active || $db->rolledBack) {
                throw new RuntimeException('Retry deadline/backoff did not use the database clock');
            }
            echo '[PASS] UC077 retry clock/backoff ' . $index . PHP_EOL;
        } catch (Throwable $error) { ++$failed; fwrite(STDERR, '[FAIL] UC077 retry ' . $index . ': ' . $error->getMessage() . PHP_EOL); }
    }
    foreach ([false, null, 'invalid'] as $index => $invalid) {
        try {
            $db = new Uc077RetryPdo($invalid);
            try { uc077Retry($db); throw new LogicException('Invalid deadline accepted'); }
            catch (RuntimeException $error) {
                if ($error->getMessage() !== 'AEAT retry database clock is unavailable.') { throw $error; }
            }
            if (count($db->executed) !== 1 || !$db->rolledBack || $db->active) { throw new RuntimeException('Invalid clock updated queue'); }
            echo '[PASS] UC077 invalid retry clock ' . $index . PHP_EOL;
        } catch (Throwable $error) { ++$failed; fwrite(STDERR, '[FAIL] UC077 retry clock: ' . $error->getMessage() . PHP_EOL); }
    }
} finally { date_default_timezone_set($previousTimezone); }
exit($failed === 0 ? 0 : 1);
