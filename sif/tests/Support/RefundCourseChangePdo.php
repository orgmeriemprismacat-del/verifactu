<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Support;

/** Exact read-only SQL simulation; no database driver, network or DDL. */
final class RefundCourseChangePdo extends \PDO
{
    public bool $active = true;
    public array $queries = [];
    public array $movements = [];
    public array $credits = [];
    public array $invoices = [];
    public bool $rejectExecute = false;
    public function __construct(public array $fixture) { $this->invoices = $fixture['invoices']; }
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (!$this->active || !str_starts_with(trim($query), 'SELECT ') || !str_ends_with(trim($query), 'FOR UPDATE')) {
            throw new \RuntimeException('Unexpected write, unlocked read or transaction boundary in binding');
        }
        $this->queries[] = $query;
        return new RefundCourseChangeStatement($this, $query);
    }
    public function select(string $sql, array $p): array
    {
        $rows = RefundCourseChangeFixture::select($this->fixture, $sql, $p);
        if ($rows !== null) return $rows;
        $q = preg_replace('/\s+/', ' ', trim($sql));
        if ($q === 'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? LIMIT 2 FOR UPDATE') {
            return isset($this->movements[$p[0]]) ? [$this->movements[$p[0]]] : [];
        }
        if ($q === 'SELECT * FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE') {
            return array_slice(array_values(array_filter($this->movements, static fn ($r) => $r['IDEMPOTENCY_KEY'] === $p[0])), 0, 2);
        }
        if ($q === "SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='REVERSAL' AND REVERSES_UUID_MOVEMENT=? LIMIT 2 FOR UPDATE") {
            return array_slice(array_values(array_filter($this->movements, static fn ($r) => $r['MOVEMENT_TYPE'] === 'REVERSAL'
                && ($r['REVERSES_UUID_MOVEMENT'] ?? null) === $p[0])), 0, 2);
        }
        if ($q === 'SELECT * FROM credit_balance WHERE UUID_CREDIT=? LIMIT 2 FOR UPDATE') return isset($this->credits[$p[0]]) ? [$this->credits[$p[0]]] : [];
        if ($q === 'SELECT * FROM factura WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE') return isset($this->invoices[$p[0]]) ? [$this->invoices[$p[0]]] : [];
        if (in_array($q, ['SELECT * FROM operational_event WHERE UUID_OPERATIONAL_EVENT=? LIMIT 2 FOR UPDATE',
            'SELECT * FROM sif_audit_event WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE'], true)) return [];
        throw new \RuntimeException('Unmodelled binding SQL: ' . $q);
    }
}

final class RefundCourseChangeStatement extends \PDOStatement
{
    private array $rows = [];
    public function __construct(private RefundCourseChangePdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if ($this->db->rejectExecute) return false;
        $this->rows = $this->db->select($this->sql, $params ?? []); return true;
    }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function errorCode(): ?string { return '00000'; }
}
