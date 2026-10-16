<?php
declare(strict_types=1);
// Test-only synthetic mysqli model. NEVER include in any real runtime.
class mysqli
{
    public array $enrollments = [];
    public array $audits = [];
    public array $queries = [];
    public ?string $auditEngine = 'InnoDB';
    public bool $failAuditInsert = false;
    public function prepare(string $sql): mysqli_stmt
    {
        $this->queries[] = $sql;
        return new mysqli_stmt($this, $sql);
    }
}
class mysqli_stmt
{
    public int $num_rows = 0;
    public int $affected_rows = 0;
    private array $params = [];
    private array $result = [];
    private array $refs = [];

    public function __construct(private mysqli $db, private string $sql) {}

    public function bind_param(string $types, mixed &...$args): bool
    {
        if (strlen($types) !== count($args)) return false;
        $this->params = $args;
        return true;
    }

    public function execute(): bool
    {
        $sql = $this->sql;
        $args = $this->params;
        $this->result = [];
        if ($sql === Uc107ConfirmationRecovery::OWNED_SQL
            || $sql === Uc107ConfirmationRecovery::SECRETARY_SQL) {
            $ownerCheck = $sql === Uc107ConfirmationRecovery::OWNED_SQL;
            foreach ($this->db->enrollments as $row) {
                if ($row['id'] !== $args[0] || !in_array($row['state'], ['0','1'], true)) continue;
                if ($ownerCheck && ($row['owner'] !== $args[1] || $args[1] === '0')) continue;
                $shared = false;
                foreach ($this->db->enrollments as $other) {
                    if ($other['id'] !== $row['id'] && $other['idpag'] === $row['idpag']) $shared = true;
                }
                if (!$shared) {
                    $this->result[] = [
                        $row['id'], $row['idpag'], $row['owner'], $row['state'], $row['type']
                    ];
                }
            }
        } elseif (str_contains($sql, 'FROM information_schema.TABLES')
            && str_contains($sql, 'uc107_confirmation_reissue_audit')) {
            if ($this->db->auditEngine !== null) $this->result[] = [$this->db->auditEngine];
        } elseif (str_starts_with($sql, 'INSERT INTO uc107_confirmation_reissue_audit')) {
            if ($this->db->failAuditInsert) return false;
            $this->db->audits[] = [
                'id'=>$args[0], 'actor'=>$args[1], 'reference'=>$args[2],
                'token_sha256'=>$args[3]
            ];
            $this->affected_rows = 1;
        } else {
            throw new LogicException('unexpected SQL in UC107 synthetic model');
        }
        $this->num_rows = count($this->result);
        return true;
    }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &...$refs): bool { $this->refs = &$refs; return true; }
    public function fetch(): ?bool
    {
        $row = array_shift($this->result);
        if ($row === null) return null;
        foreach ($row as $i=>$value) $this->refs[$i] = $value;
        return true;
    }
    public function close(): void {}
}
