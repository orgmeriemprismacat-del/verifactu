<?php

declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\FiscalQueueRepository;
use Prisma\Sif\Service\FiscalQueueProcessor;

final class IntegrityReadStatement extends PDOStatement
{
    public function __construct(private IntegrityReadPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->db->log[] = [$this->sql, $params];
        if (str_contains($this->sql, "SET STATUS = 'PROCESSING'")) { $this->db->claimToken = $params[0]; }
        if (str_contains($this->sql, 'SELECT PAYLOAD_JSON, HASH_FACT')) {
            throw new PDOException('Synthetic fiscal read unavailable');
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return ['ID' => 1, 'UUID_FACTURA' => '11111111-2222-4333-8444-555555555555',
            'ATTEMPTS' => $this->db->attempts, 'STATUS' => 'RETRY', 'IS_DUE' => 1,
            'PAYLOAD_JSON' => '{"fiscal_order":1}'];
    }
    public function fetchColumn(int $column = 0): mixed { return str_contains($this->sql, 'SELECT CLAIM_TOKEN') ? $this->db->claimToken : '2026-10-26 12:01:00'; }
    public function rowCount(): int { return 1; }
}
final class IntegrityReadPdo extends PDO
{
    public array $log = [];
    public string $claimToken = '';
    public bool $active = false;
    public int $rollbacks = 0;
    public function __construct(public int $attempts) {}
    public function beginTransaction(): bool { $this->active = true; return true; }
    public function commit(): bool { $this->active = false; return true; }
    public function inTransaction(): bool { return $this->active; }
    public function rollBack(): bool { ++$this->rollbacks; $this->active = false; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!$this->active) { throw new LogicException('SQL outside transaction'); }
        if (!str_contains($query, 'UPDATE fiscal_queue')
            && !str_contains($query, 'SELECT CLAIM_TOKEN')
            && !str_contains($query, 'SELECT PAYLOAD_JSON, HASH_FACT')
            && !str_contains($query, 'SELECT DATE_ADD(NOW()')) {
            throw new LogicException('Unexpected fiscal/incident/attempt write');
        }
        return new IntegrityReadStatement($this, $query);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (!str_contains($query, 'FROM fiscal_queue')) { throw new LogicException('Unexpected query'); }
        $this->log[] = [$query, null];
        return new IntegrityReadStatement($this, $query);
    }
}
$failed = 0;
foreach ([0, 1] as $previousAttempts) {
    $db = new IntegrityReadPdo($previousAttempts);
    $transport = new class implements AeatTransport {
        public int $calls = 0;
        public function send(array $fiscalPayload): array { ++$this->calls; throw new LogicException('Must not send'); }
    };
    try {
        $result = (new FiscalQueueProcessor(new TransactionRunner($db), new FiscalQueueRepository(), $transport))->processNext();
        $last = end($db->log);
        if ($result['queue_status'] !== 'RETRY' || $result['attempts'] !== $previousAttempts + 1
            || $last[1][0] !== 'RETRY' || $db->rollbacks !== 1 || $db->active
            || $transport->calls !== 0 || $result['incident_id'] !== null) {
            throw new RuntimeException('Technical read failure misclassified as fiscal conflict');
        }
        echo '[PASS] technical integrity read returns RETRY at attempt ' . ($previousAttempts + 1) . PHP_EOL;
    } catch (Throwable $error) { ++$failed; fwrite(STDERR, '[FAIL] ' . $error->getMessage() . PHP_EOL); }
}
exit($failed ? 1 : 0);
