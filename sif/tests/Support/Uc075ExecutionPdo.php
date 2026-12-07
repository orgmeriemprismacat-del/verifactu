<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

use PDO;
use PDOStatement;
use RuntimeException;

/** In-memory PDO model for real UC-075 service tests; never opens a connection. */
final class Uc075ExecutionStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private Uc075ExecutionPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    { $this->rows = $this->db->execute($this->sql, $params ?? []); return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed { return array_shift($this->rows) ?? false; }
    public function fetchColumn(int $column = 0): mixed
    { $row = $this->fetch(); return is_array($row) ? (array_values($row)[$column] ?? false) : false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}
class Uc075ExecutionPdo extends PDO
{
    public array $invoice;
    public array $records = [];
    public array $queues = [];
    public array $audits = [];
    public array $approval;
    public array $chain;
    public bool $failAudit = false;
    public int $begins = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    private bool $transaction = false;
    private array $backup = [];
    public function __construct(array $invoice, array $record, array $approval)
    {
        $this->invoice = $invoice; $this->records = [$record]; $this->approval = $approval;
        $this->queues = [['ID' => 1, 'STATUS' => 'SENT', 'ATTEMPTS' => 1,
            'UUID_FACTURA' => $invoice['UUID_FACTURA'], 'IDEMPOTENCY_KEY' => 'AEAT|SYNTHETIC-ALTA',
            'PAYLOAD_JSON' => $record['PAYLOAD_JSON']]];
        $this->chain = ['ID' => 1, 'LAST_FISCAL_ORDER' => 1, 'LAST_HASH' => $record['HASH_FACT']];
    }
    public function beginTransaction(): bool
    {
        if ($this->transaction) { throw new RuntimeException('Unexpected nested transaction'); }
        ++$this->begins; $this->transaction = true;
        $this->backup = [$this->invoice, $this->records, $this->queues, $this->audits, $this->chain];
        return true;
    }
    public function inTransaction(): bool { return $this->transaction; }
    public function commit(): bool { ++$this->commits; $this->transaction = false; return true; }
    public function rollBack(): bool
    {
        ++$this->rollbacks;
        [$this->invoice, $this->records, $this->queues, $this->audits, $this->chain] = $this->backup;
        $this->transaction = false; return true;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    { return new Uc075ExecutionStatement($this, $query); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    { $stmt = $this->prepare($query); $stmt->execute(); return $stmt; }
    public function execute(string $sql, array $params): array
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql));
        if ($sql === 'SELECT * FROM factura WHERE UUID_FACTURA = ? FOR UPDATE') { return [$this->invoice]; }
        if (str_starts_with($sql, 'SELECT * FROM factura_registres WHERE UUID_FACTURA = ? ORDER BY')) {
            return [end($this->records)];
        }
        if (str_starts_with($sql, 'SELECT ID, STATUS, ATTEMPTS, PAYLOAD_JSON FROM fiscal_queue')) {
            return array_reverse($this->queues);
        }
        if (str_starts_with($sql, 'SELECT * FROM fiscal_queue WHERE IDEMPOTENCY_KEY = ?')) {
            return array_values(array_filter($this->queues, static fn ($row) => $row['IDEMPOTENCY_KEY'] === $params[0]));
        }
        if (str_starts_with($sql, 'SELECT HASH_FACT FROM factura_registres WHERE UUID_FACTURA = ? AND FISCAL_ORDER = ?')) {
            foreach ($this->records as $row) { if ($row['FISCAL_ORDER'] === $params[1]) { return [['HASH_FACT' => $row['HASH_FACT']]]; } }
            return [];
        }
        if (str_starts_with($sql, 'SELECT PAYLOAD_JSON, HASH_FACT, HASH_FACT_ANT FROM factura_registres')) {
            foreach ($this->records as $row) {
                if ($row['UUID_FACTURA'] === $params[0] && $row['FISCAL_ORDER'] === $params[1]) {
                    return [['PAYLOAD_JSON' => $row['PAYLOAD_JSON'], 'HASH_FACT' => $row['HASH_FACT'],
                        'HASH_FACT_ANT' => $row['HASH_FACT_ANT']]];
                }
            }
            return [];
        }
        if (str_starts_with($sql, 'SELECT UUID_EVENT, ACTION, RESULT, RESOURCE_TYPE')) { return [$this->approval]; }
        if ($sql === 'SELECT * FROM fiscal_chain_state WHERE ID = 1 FOR UPDATE') { return [$this->chain]; }
        if ($sql === 'SELECT PAYLOAD_JSON FROM factura_registres WHERE FISCAL_ORDER = ?') {
            foreach ($this->records as $row) { if ($row['FISCAL_ORDER'] === $params[0]) { return [['PAYLOAD_JSON' => $row['PAYLOAD_JSON']]]; } }
            return [];
        }
        if (str_starts_with($sql, 'INSERT INTO factura_registres')) {
            $this->records[] = ['ID' => count($this->records) + 1, 'UUID_FACTURA' => $params[0],
                'FISCAL_ORDER' => $params[1], 'TIPUS_REGISTRE' => $params[2], 'HASH_FACT' => $params[3],
                'HASH_FACT_ANT' => $params[4], 'PAYLOAD_JSON' => $params[5], 'ESTAT_AEAT' => 'PENDING']; return [];
        }
        if (str_starts_with($sql, 'UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER')) {
            $this->chain['LAST_FISCAL_ORDER'] = $params[0]; $this->chain['LAST_HASH'] = $params[1]; return [];
        }
        if (str_starts_with($sql, 'INSERT INTO fiscal_queue')) {
            $this->queues[] = ['ID' => count($this->queues) + 1, 'UUID_FACTURA' => $params[0],
                'IDEMPOTENCY_KEY' => $params[1], 'PAYLOAD_JSON' => $params[2], 'STATUS' => 'PENDING', 'ATTEMPTS' => 0]; return [];
        }
        if (str_starts_with($sql, 'UPDATE factura SET ESTAT_FACTURA')) {
            $this->invoice['ESTAT_FACTURA'] = $params[0]; return [];
        }
        if (str_starts_with($sql, 'INSERT INTO sif_audit_event')) {
            if ($this->failAudit) { throw new RuntimeException('SYNTHETIC_AUDIT_FAILURE'); }
            $this->audits[] = $params; return [];
        }
        throw new RuntimeException('Unexpected SQL in no-DB harness: ' . $sql);
    }
}
