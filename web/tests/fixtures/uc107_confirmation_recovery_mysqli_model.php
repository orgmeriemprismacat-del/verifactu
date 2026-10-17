<?php
declare(strict_types=1);
// Deterministic mysqli model for offline PHP -n. NO network, financial writes.
class mysqli
{
    public array $enrollments = [];
    public array $verifiedBindings = [];
    public bool $bindingTablePresent = true;
    public array $audits = [];
    public array $queries = [];
    public string $masterKey = 'fixture-only-master-key-for-uc107-v2';
    public ?string $auditEngine = 'InnoDB';
    public ?string $enrollmentEngine = 'InnoDB';
    public ?string $bindingEngine = 'InnoDB';
    public bool $failAuditInsert = false;
    public int $transactionStarts = 0;
    private ?array $snapshot = null;

    public function begin_transaction(): bool
    {
        if ($this->snapshot !== null) throw new LogicException('nested transaction');
        $this->snapshot = $this->audits;
        ++$this->transactionStarts;
        return true;
    }
    public function commit(): bool
    {
        if ($this->snapshot === null) throw new LogicException('missing transaction');
        $this->snapshot = null;
        return true;
    }
    public function rollback(): bool
    {
        if ($this->snapshot === null) throw new LogicException('missing rollback transaction');
        $this->audits = $this->snapshot;
        $this->snapshot = null;
        return true;
    }
    public function prepare(string $sql): mysqli_stmt|false
    {
        $this->queries[] = $sql;
        // A missing UC106 binding migration must fail closed.
        if (!$this->bindingTablePresent
            && str_starts_with($sql, Uc106VerifiedCampusAccess::CONFIRMATION_SQL)) {
            return false;
        }
        return new mysqli_stmt($this,$sql);
    }
}
class mysqli_stmt
{
    public int $num_rows = 0;
    public int $affected_rows = 0;
    private array $args = [];
    private array $rows = [];
    private array $out = [];
    public function __construct(private mysqli $db,private string $sql) {}
    public function bind_param(string $types,mixed &...$params): bool
    {
        if (strlen($types)!==count($params)) return false;
        $this->args=$params;
        return true;
    }
    public function execute(): bool
    {
        $s=$this->sql;
        $a=$this->args;
        $this->rows=[];
        if (str_contains($s,'information_schema.TABLES')) {
            if ($this->db->auditEngine !== null)
                $this->rows[]=['uc107_confirmation_reissue_audit',$this->db->auditEngine];
            if ($this->db->enrollmentEngine !== null)
                $this->rows[]=['inscripcions',$this->db->enrollmentEngine];
            if (str_contains($s,'uc106_campus_enrollment_binding')
                && $this->db->bindingTablePresent && $this->db->bindingEngine !== null) {
                $this->rows[]=['uc106_campus_enrollment_binding',$this->db->bindingEngine];
            }
        } elseif ($s===Uc106VerifiedCampusAccess::CONFIRMATION_SQL . "\nFOR UPDATE") {
            // Lock-aware verified binding. Principal ownership is based on
            // stable Moodle origin and account ID, NOT the legacy WEB owner.
            foreach ($this->db->verifiedBindings as $binding) {
                if ($binding['enrollment_id'] !== $a[0]
                    || $binding['origin'] !== $a[1]
                    || $binding['user_id'] !== $a[2]
                    || $binding['status'] !== 'VERIFIED'
                    || !$binding['verified_at'] || $binding['revoked_at'] !== null
                    || !$binding['verified_by']
                    || preg_match('/^[a-f0-9]{64}$/D', $binding['ref_hash']) !== 1) {
                    continue;
                }
                foreach ($this->db->enrollments as $row) {
                    if ($row['id'] !== $a[0] || $row['idpag'] !== $binding['idpag_snapshot']
                        || $row['owner'] !== $binding['owner_snapshot']
                        || $row['owner'] === '0'
                        || !in_array($row['state'], ['0','1'], true)) continue;
                    $shared=false;
                    foreach ($this->db->enrollments as $other) {
                        if ($other['id']!==$row['id'] && $other['idpag']===$row['idpag'])
                            $shared=true;
                    }
                    if ($shared) continue;
                    $this->rows[] = [
                        $row['id'],$row['idpag'],$row['owner'],$row['course']??'TEST',
                        $row['total']??'90.00',$row['paid']??'90.00',$row['state'],
                        $row['type'],$row['discount']??'0',$row['valid']??'1',
                        $row['year']??'2026',$row['month']??'10',
                        $binding['origin'],$binding['user_id'],$binding['owner_snapshot'],
                        $binding['idpag_snapshot'],
                    ];
                }
            }
        } elseif ($s===Uc107ConfirmationRecovery::SECRETARY_SQL) {
            foreach($this->db->enrollments as $row) {
                if ($row['id']!==$a[0] || !in_array($row['state'],['0','1'],true)) continue;
                $shared=false;
                foreach($this->db->enrollments as $other) {
                    if ($other['id']!==$row['id'] && $other['idpag']===$row['idpag']) $shared=true;
                }
                if (!$shared) $this->rows[]=[
                    $row['id'],$row['idpag'],$row['owner'],$row['state'],$row['type']
                ];
            }
        } elseif (str_contains($s,'SELECT VALOR FROM params')) {
            $this->rows[] = [$this->db->masterKey];
        } elseif (str_starts_with($s,'INSERT INTO uc107_confirmation_reissue_audit')) {
            if ($this->db->failAuditInsert) return false;
            $hash=$a[0];
            foreach($this->db->audits as $past) if ($past['hash']===$hash) return false;
            $this->db->audits[]=[
                'hash'=>$a[0],'channel'=>$a[1],'id'=>$a[2],
                'actor'=>$a[3],'reference'=>$a[4],'token_sha256'=>$a[5],
            ];
            $this->affected_rows=1;
        } else {
            throw new LogicException('unexpected UC107 SQL statement');
        }
        $this->num_rows=count($this->rows);
        return true;
    }
    public function store_result(): bool{return true;}
    public function bind_result(mixed &...$refs): bool{$this->out=&$refs;return true;}
    public function fetch(): ?bool
    {
        $row=array_shift($this->rows);
        if ($row===null)return null;
        foreach($row as $i=>$v)$this->out[$i]=$v;
        return true;
    }
    public function close(): void{}
}
