<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Support;

/** Read-only, locked SQL simulation; no driver, database, DDL or network. */
final class RefundCancellationPdo extends \PDO
{
    public bool $active = true;
    public bool $rejectExecute = false;
    public array $queries = [];
    public array $movements = [];
    public array $credits = [];
    public array $payments = [];
    public array $allocations = [];
    public array $invoices = [];
    public function __construct(public array $fixture) { $this->invoices = $fixture['invoices']; }
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (!$this->active || !str_starts_with(trim($query), 'SELECT ') || !str_ends_with(trim($query), 'FOR UPDATE')) {
            throw new \RuntimeException('Unexpected write, unlocked read or transaction boundary in cancellation binding');
        }
        $this->queries[] = $query; return new RefundCancellationStatement($this, $query);
    }
    public function select(string $sql, array $p): array
    {
        $rows = RefundCancellationFixture::select($this->fixture, $sql, $p); if ($rows !== null) return $rows;
        $q = preg_replace('/\s+/', ' ', trim($sql));
        if ($q === 'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? LIMIT 2 FOR UPDATE') return isset($this->movements[$p[0]]) ? [$this->movements[$p[0]]] : [];
        if ($q === 'SELECT * FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE') return array_slice(array_values(array_filter($this->movements, static fn ($r) => $r['IDEMPOTENCY_KEY'] === $p[0])), 0, 2);
        if ($q === "SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='REVERSAL' AND REVERSES_UUID_MOVEMENT=? LIMIT 2 FOR UPDATE") return array_slice(array_values(array_filter($this->movements, static fn ($r) => $r['MOVEMENT_TYPE'] === 'REVERSAL' && ($r['REVERSES_UUID_MOVEMENT'] ?? null) === $p[0])), 0, 2);
        foreach (['credit_balance' => ['credits', 'UUID_CREDIT'], 'factura' => ['invoices', 'UUID_FACTURA'], 'payment_transaction' => ['payments', 'UUID_PAYMENT']] as $table => [$key, $field]) {
            if ($q === "SELECT * FROM {$table} WHERE {$field}=? LIMIT 2 FOR UPDATE") return isset($this->{$key}[$p[0]]) ? [$this->{$key}[$p[0]]] : [];
        }
        if ($q === 'SELECT UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE') return array_slice(array_values(array_filter($this->allocations, static fn ($r) => $r['UUID_PAYMENT'] === $p[0])), 0, 2);
        if (in_array($q, ['SELECT * FROM operational_event WHERE UUID_OPERATIONAL_EVENT=? LIMIT 2 FOR UPDATE', 'SELECT * FROM sif_audit_event WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE'], true)) return [];
        throw new \RuntimeException('Unmodelled cancellation binding SQL: ' . $q);
    }
}

final class RefundCancellationStatement extends \PDOStatement
{
    private array $rows = [];
    public function __construct(private RefundCancellationPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if ($this->db->rejectExecute) return false;
        $this->rows = $this->db->select($this->sql, $params ?? []); return true;
    }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function errorCode(): ?string { return '00000'; }
}
