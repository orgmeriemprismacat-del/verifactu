<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

/** SQL recorder only: never opens a connection or executes SQL. */
final class Uc023RecordingPdo extends \PDO
{
    public array $executions = [];
    public array $allocationRows = [];
    public ?array $invoiceRow = null;

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new Uc023RecordingStatement($this, $query);
    }
}

final class Uc023RecordingStatement extends \PDOStatement
{
    public function __construct(private Uc023RecordingPdo $db, private string $query)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->executions[] = ['sql' => $this->query, 'params' => $params ?? []];
        return true;
    }

    public function fetch(int $mode=\PDO::FETCH_DEFAULT,int $cursorOrientation=\PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed
    {
        if (str_starts_with($this->query,'SELECT * FROM factura WHERE ')) return $this->db->invoiceRow??false;
        throw new \RuntimeException('Unexpected recording fetch: '.$this->query);
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (str_contains($this->query, 'SELECT TOTAL FROM factura')) {
            return '120.00';
        }
        if (str_contains($this->query, 'SELECT 1') && str_contains($this->query, 'FROM fact_rels')) {
            return false; // Deliberately unrelated inscription.
        }
        throw new \RuntimeException('Unexpected recording query: ' . $this->query);
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->query, 'FROM payment_allocation')) {
            return $this->db->allocationRows;
        }
        throw new \RuntimeException('Unexpected recording fetchAll: ' . $this->query);
    }
}
