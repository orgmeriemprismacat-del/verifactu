<?php

declare(strict_types=1);

/** Scripted PDO fault injector. No driver, DSN, SQL engine or live transport. */
final class Uc111FaultPdo extends PDO
{
    public bool $active = false;
    public int $begins = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    public array $queries = [];
    public array $captured = [];

    public function __construct(public array $plans, public array $faults = []) {}

    public function inTransaction(): bool { return $this->active; }

    public function getAttribute(int $attribute): mixed
    {
        return match ($attribute) {
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DRIVER_NAME => 'mysql',
            default => null,
        };
    }

    public function beginTransaction(): bool
    {
        ++$this->begins;
        if ($this->faults['begin_false'] ?? false) return false;
        $this->active = true;
        return true;
    }

    public function commit(): bool
    {
        ++$this->commits;
        if ($this->faults['commit_false'] ?? false) return false;
        $this->active = false;
        if ($this->faults['commit_false_closed'] ?? false) return false;
        if ($this->faults['lost_commit'] ?? false) {
            throw new RuntimeException('OFFLINE_LOST_COMMIT_CONFIRMATION');
        }
        return true;
    }

    public function rollBack(): bool
    {
        ++$this->rollbacks;
        if ($this->faults['rollback_false'] ?? false) return false;
        $this->active = false;
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        $plan = array_shift($this->plans);
        if (!is_array($plan)) throw new LogicException('Unexpected offline SQL');
        if (isset($plan['sql']) && !str_contains($query, $plan['sql'])) {
            throw new LogicException('Unexpected offline SQL source/order');
        }
        if (($plan['prepare_ok'] ?? true) === false) return false;
        return new Uc111FaultStatement($this, $plan);
    }
}

final class Uc111FaultStatement extends PDOStatement
{
    private array $parameters = [];

    public function __construct(private Uc111FaultPdo $db, private array $plan) {}

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        return $this->plan['bind_ok'] ?? true;
    }

    public function execute(?array $params = null): bool
    {
        $this->parameters = $params ?? [];
        if (isset($this->plan['exception'])) throw $this->plan['exception'];
        if (($this->plan['execute_ok'] ?? true) === false) return false;
        if (isset($this->plan['capture'])) {
            $this->db->captured[$this->plan['capture']] = $this->parameters;
        }
        return true;
    }

    public function errorCode(): ?string
    {
        return $this->plan['sql_state'] ?? '00000';
    }

    public function errorInfo(): array { return [$this->errorCode(), null, null]; }

    public function closeCursor(): bool { return $this->plan['close_ok'] ?? true; }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = $this->plan['rows'] ?? [];
        return is_callable($rows) ? $rows($this->db) : $rows;
    }

    public function fetchColumn(int $column=0): mixed
    {
        $rows=$this->fetchAll();
        if($rows===[])return false;
        return is_array($rows[0])?(array_values($rows[0])[$column]??false):$rows[0];
    }

    public function rowCount(): int { return $this->plan['affected'] ?? 1; }
}

