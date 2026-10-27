<?php
declare(strict_types=1);
// Synthetic SQL adapter for FINAL offline receipt/batch tests; no network.
class mysqli
{
    public array $attempts = [];
    public array $enrollments = [];
    /** GET_LOCK academic ownership on this synthetic physical session. */
    public array $ownedLocks = [];
    public int $writes = 0;
    public bool $operationalJournalPresent = true;
    /** Selected schema of the synthetic physical mysqli session. */
    public ?string $selectedDatabase = 'web_dev';
    public int $autocommitFlag = 1;
    public ?string $enrollmentEngine = 'InnoDB';
    public ?string $receiptEngine = 'InnoDB';
    public ?string $sequenceEngine = 'InnoDB';
    public bool $sequenceInitialized = true;
    public int $failBatchComponent = 0;
    public function prepare(string $sql): mysqli_stmt { return new mysqli_stmt($this, $sql); }
}
class mysqli_stmt
{
    public int $affected_rows = 0;
    public int $num_rows = 0;
    public int $errno = 0;
    private array $params = [];
    private array $output = [];
    private array $result = [];
    public function __construct(private mysqli $db, private string $sql) {}
    public function bind_param(string $types, mixed &...$params): bool { $this->params = $params; return true; }
    public function execute(): bool
    {
        $p = $this->params; $s = $this->sql;
        if ($s === 'SELECT DATABASE()') $this->result = [[$this->db->selectedDatabase]];
        elseif (str_contains($s, 'IS_USED_LOCK(')) {
            $this->result = [[isset($this->db->ownedLocks[$p[0] ?? '']) ? 1 : 0]];
        }
        elseif (str_contains($s, '@@autocommit')) $this->result = [[$this->db->autocommitFlag]];
        elseif (str_starts_with($s, 'SELECT EXISTS(SELECT 1 FROM idpag_sequence')) {
            $this->result = [[$this->db->sequenceInitialized ? 1 : 0]];
        }
        elseif (str_contains($s, 'information_schema')) {
            $this->result = [];
            if ($this->db->enrollmentEngine !== null)
                $this->result[] = ['inscripcions', $this->db->enrollmentEngine];
            if ($this->db->receiptEngine !== null)
                $this->result[] = ['uc107_enrollment_receipt', $this->db->receiptEngine];
            if ($this->db->sequenceEngine !== null)
                $this->result[] = ['idpag_sequence', $this->db->sequenceEngine];
            if (str_contains($s, 'course_enrollment_attempt_journal')
                && $this->db->operationalJournalPresent) {
                $this->result[] = ['course_enrollment_attempt_journal','InnoDB'];
            }
        }
        elseif (str_starts_with($s, 'SELECT ACADEMIC_KEY')) {
            $a = $this->db->attempts[$p[0]] ?? null;
            $this->result = $a ? [array_values($a)] : [];
        } elseif (str_starts_with($s, 'SELECT REQUEST_HASH')) {
            foreach ($this->db->attempts as $hash => $a) {
                if ($a['academic'] === $p[0] && !in_array($a['status'], ['COMMITTED','RECONCILED_ABORTED'], true)) $this->result[] = [$hash];
            }
        } elseif (str_starts_with($s, 'SELECT ID FROM inscripcions')) {
            foreach ($this->db->enrollments as $r) if ($r['idpag'] === $p[0]) $this->result[] = [$r['id']];
        } elseif (str_starts_with($s, 'SELECT ID,IDPAG')) {
            foreach ($this->db->enrollments as $r) {
                if ([$r['dni'],$r['curs'],$r['any'],$r['mes']] === array_slice($p,0,4)
                    && in_array($r['state'], ['0','1'], true)
                    && (count($p) === 4 || $r['idpag'] === $p[4])) $this->result[] = [$r['id'],$r['idpag']];
            }
        } elseif (str_starts_with($s, 'INSERT INTO uc107_')) {
            // InnoDB treats one multi-row INSERT as a statement-atomic claim.
            // Injecting failure at a later tuple must not persist earlier ones.
            $count = substr_count($s, "'STARTED'");
            if ($count < 1 || count($p) !== $count * 4) {
                throw new LogicException('unexpected UC107 claim shape');
            }
            $staged = [];
            for ($i = 0; $i < $count; $i++) {
                $offset = $i * 4;
                $request = $p[$offset];
                if ($this->db->failBatchComponent === $i + 1
                    || isset($this->db->attempts[$request]) || isset($staged[$request])) {
                    return false;
                }
                $staged[$request] = ['academic'=>$p[$offset+1],
                    'payload'=>$p[$offset+2],'channel'=>$p[$offset+3],
                    'status'=>'STARTED','idpag'=>null,'id'=>null,'token'=>null];
            }
            foreach ($staged as $key => $row) $this->db->attempts[$key] = $row;
            $this->affected_rows = $count;
            $this->db->writes += $count;
        } elseif (str_contains($s, "SET IDPAG=?")) {
            $a = &$this->db->attempts[$p[1]];
            if ($a['status'] === 'STARTED' && $a['idpag'] === null) {
                $a['idpag'] = $p[0]; $a['status'] = 'ID_RESERVED'; $this->affected_rows = 1; ++$this->db->writes;
            }
        } elseif (str_contains($s, 'SET ID_INSC=?')) {
            $a = &$this->db->attempts[$p[2]];
            if ($a['status'] === 'ID_RESERVED' && $a['idpag'] === $p[3]) {
                $a['id'] = $p[0]; $a['token'] = $p[1]; $a['status'] = 'COMMITTED';
                $this->affected_rows = 1; ++$this->db->writes;
            }
        } else throw new LogicException('unexpected statement in model');
        return true;
    }
    public function store_result(): bool { $this->num_rows = count($this->result); return true; }
    public function bind_result(mixed &...$output): bool { $this->output = &$output; return true; }
    public function fetch(): ?bool
    {
        $row = array_shift($this->result);
        if ($row === null) return null;
        foreach ($row as $i => $value) $this->output[$i] = $value;
        return true;
    }
    public function close(): void {}
}
