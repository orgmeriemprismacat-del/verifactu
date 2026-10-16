<?php
declare(strict_types=1);
// PENDENT FINAL. Deterministic mysqli model, NOT a SQL/MySQL/concurrency test.
if (extension_loaded('mysqli')) {
    echo "UC107 receipt model SKIP: run with php -n, then run the separate MySQL package\n";
    exit(0);
}
class mysqli
{
    public array $attempts = [];
    public array $enrollments = [];
    public int $writes = 0;
    public function prepare(string $sql): mysqli_stmt { return new mysqli_stmt($this, $sql); }
}
class mysqli_stmt
{
    public int $affected_rows = 0;
    private array $params = [];
    private array $output = [];
    private array $result = [];
    public function __construct(private mysqli $db, private string $sql) {}
    public function bind_param(string $types, mixed &...$params): bool { $this->params = $params; return true; }
    public function execute(): bool
    {
        $p = $this->params; $s = $this->sql;
        if (str_contains($s, '@@autocommit')) $this->result = [[1]];
        elseif (str_contains($s, 'information_schema')) $this->result = [['inscripcions','InnoDB'],['uc107_enrollment_receipt','InnoDB']];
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
            if (isset($this->db->attempts[$p[0]])) return false;
            $this->db->attempts[$p[0]] = ['academic'=>$p[1],'payload'=>$p[2],'channel'=>$p[3],
                'status'=>'STARTED','idpag'=>null,'id'=>null,'token'=>null];
            $this->affected_rows = 1; ++$this->db->writes;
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
    public function store_result(): bool { return true; }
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
require_once __DIR__ . '/../inc/Uc107EnrollmentReceipt.php';
$n = 0;
$check = static function(bool $ok, string $label) use (&$n): void {
    ++$n; if (!$ok) throw new LogicException($label);
};
$expect = static function(callable $action, string $code) use ($check): void {
    try { $action(); } catch (RuntimeException $e) { $check($e->getMessage() === $code, $code); return; }
    throw new LogicException('missing refusal');
};
$db = new mysqli();
$identity = ['dni'=>'X123A','curs'=>'TEA','any'=>2026,'mes'=>'10'];
$request = ['dni'=>'X123A','codiCurs'=>'TEA','any'=>'2026','edicio'=>'10','requestToken'=>str_repeat('a',64)];
$make = static fn(array $r) => new Uc107EnrollmentReceipt($db, 'web_dev', $identity, 'CURS', $r);
$attempt = $make($request);
$check($attempt->begin('synthetic-key') === null && $db->writes === 0, 'inspection does not claim before price guards');
$attempt->start();
$attempt->recordIdpag(17);
$expect(fn() => $make($request)->begin('synthetic-key'), 'UC107_ATTEMPT_REVIEW_REQUIRED');
$check($db->writes === 2, 'uncertain attempt never reserves or sends again');
$other = array_replace($request, ['requestToken'=>str_repeat('b',64)]);
$expect(fn() => $make($other)->start(), 'UC107_ATTEMPT_REVIEW_REQUIRED');
$changed = array_replace($request, ['codiCurs'=>'OTHER']);
$expect(fn() => $make($changed)->begin('synthetic-key'), 'UC107_REQUEST_PAYLOAD_CONFLICT');
$db->enrollments[] = ['id'=>91,'idpag'=>17,'dni'=>'X123A','curs'=>'TEA','any'=>2026,'mes'=>'10','state'=>'0'];
$token = $attempt->complete(17, 91, 'synthetic-key');
$writes = $db->writes;
$check($make($request)->begin('synthetic-key') === $token && $db->writes === $writes, 'same committed receipt, no new effects');
$expect(fn() => $make($other)->start(), 'UC107_EXISTING_ACTIVE_ENROLLMENT');
$encoded = json_encode($db->attempts);
$check(!str_contains($encoded, $request['requestToken']) && !str_contains($encoded, 'X123A'), 'no raw capability or identity in journal');
$db->enrollments[] = ['id'=>92,'idpag'=>17,'dni'=>'Y456B','curs'=>'TEA','any'=>2026,'mes'=>'10','state'=>'0'];
$expect(fn() => $make($request)->begin('synthetic-key'), 'UC107_ATTEMPT_REVIEW_REQUIRED');
$db->enrollments = [];
$db->attempts[hash('sha256', $request['requestToken'])]['status'] = 'RECONCILED_ABORTED';
$expect(fn() => $make($request)->begin('synthetic-key'), 'UC107_RECONCILED_REQUEST_RETIRED');
$fresh = $make($other);
$check($fresh->begin('synthetic-key') === null, 'new capability can be inspected after explicit reconciliation');
$fresh->start();
$check(count($db->attempts) === 2, 'reconciled history preserved instead of deletion');
echo "UC107 receipt model: {$n} checks PASS (synthetic only)\n";
