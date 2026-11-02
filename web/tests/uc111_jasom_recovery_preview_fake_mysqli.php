<?php

declare(strict_types=1);

/** Run: php -n web/tests/uc111_jasom_recovery_preview_fake_mysqli.php. No DB/network. */
if (extension_loaded('mysqli')) {
    fwrite(STDERR, "Requires php -n without mysqli\n");
    exit(2);
}
if (!class_exists('mysqli', false)) {
    class mysqli
    {
        public int $sessionChecks=0; public int $sessionFailAt=0;
        public int $reads = 0;
        public array $sql = [];
        public array $statements = [];
        public function __construct(public array $rows, public ?string $fault = null) {}
        public function prepare(string $sql): FakeRecoveryStmt|false
        {
            if ($this->fault === 'prepare') return false;
            $this->sql[] = $sql;
            $entry = $this->rows[$this->reads++] ?? [];
            return $this->statements[] = new FakeRecoveryStmt($entry, $this->fault);
        }
    }
}
final class FakeRecoveryStmt
{
    public int $num_rows;
    public bool $closed = false;
    public ?string $idempotencyKey = null;
    private array $targets = [];
    public function __construct(private array $rows, private ?string $fault)
    {
        $this->num_rows = count($rows);
    }
    public function bind_param(string $type, int &$id, string &$key): bool
    {
        $this->idempotencyKey = $key;
        return $type === 'is' && $id === 77 && $this->fault !== 'bind';
    }
    public function execute(): bool { return $this->fault !== 'execute'; }
    public function store_result(): bool { return $this->fault !== 'store'; }
    public function bind_result(&...$values): bool
    {
        foreach ($values as &$value) $this->targets[] =& $value;
        return $this->fault !== 'result';
    }
    public function fetch(): ?bool
    {
        if ($this->fault === 'fetch') return false;
        if ($this->rows === []) return null;
        $row = array_shift($this->rows);
        foreach ($row as $index => $value) $this->targets[$index] = $value;
        return true;
    }
    public function close(): void { $this->closed = true; }
}
final class SifNoviceEnrollmentStageClient
{
    public array $calls = [];
    public function __construct(public mixed $response) {}
    public function lookupCommitted(int $id): mixed
    {
        $this->calls[] = $id;
        if ($this->response instanceof Throwable) throw $this->response;
        return $this->response;
    }
}
// Session policy is exercised separately against the real guard; this double
// verifies that recovery calls it before PAY and before the second WEB read.
final class Uc111JasomStageSessionGuard {
    public static function assertOutsideTransaction(mysqli $db):void {
        if (++$db->sessionChecks === $db->sessionFailAt)
            throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNTRUSTED',503);
    }
}
require dirname(__DIR__) . '/app/inc/Uc111JasomStageRecoveryPreview.php';
$passed = 0;
function check(bool $condition, string $case): void
{
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL ' . $case);
    ++$passed;
}
function denied(callable $fn, string $code): void
{
    global $passed;
    try { $fn(); } catch (Throwable $error) {
        if ($error->getMessage() !== $code) throw $error;
        ++$passed; return;
    }
    throw new RuntimeException('Accepted unsafe: ' . $code);
}
function enablePreview(): void
{
    putenv('SIF_ENV=test');
    putenv('SIF_NOVICE_STAGE_RECOVERY_ENABLED=1');
}
$uuid = 'a981d09c-f820-4f54-93aa-e33a17ab2012';
$claim = 'b981d09c-f820-4f54-93aa-e33a17ab2014';
// Technical origin followed by the opaque academic/commercial continuity row.
$digest = hash('sha256', 'uc111:stage-intent:v1|77|90');
$base = ['INSCRIPCIO','77','NOVICE_JASOM_STAGE_REQUESTED','REVIEW_REQUIRED',null,null,
         $digest,1,'JASOM',90,0,'CURS','COMMITTED',90,
         '12345678Z','DNI','ES','Offline','Fixture',0,2026,'10','100.00',0,1,0,'{"original":"quote"}'];
$eligible = [
    'found'=>true, 'ack_eligible'=>true, 'manual_review'=>false,
    'operation'=>[
        'uuid_operation'=>$uuid, 'uuid_validation'=>'a981d09c-f820-4f54-93aa-e33a17ab2013',
        'status'=>'PENDING_VALIDATION', 'idempotency_reused'=>true,
    ],
];
$absent = ['found'=>false,'ack_eligible'=>false,'manual_review'=>true];
$advanced = ['found'=>true,'ack_eligible'=>false,'manual_review'=>true];
$db = new mysqli([[$base],[$base]]); $remote=new SifNoviceEnrollmentStageClient($eligible);
$preview=new Uc111JasomStageRecoveryPreview($remote);
putenv('SIF_ENV=production');
denied(static fn()=> $preview->preview($db,77),'UC111_RECOVERY_PREVIEW_DISABLED');
check($db->reads===0 && $remote->calls===[], 'production disabled before I/O');
enablePreview();putenv('SIF_NOVICE_STAGE_RECOVERY_ENABLED=0');
denied(static fn()=> $preview->preview($db,77),'UC111_RECOVERY_PREVIEW_DISABLED');
check($db->reads===0,'flag off before I/O');
enablePreview();
denied(static fn()=> $preview->preview($db,0),'UC111_RECOVERY_PREVIEW_INVALID_ID');
foreach ([1,2] as $boundary) {
    $dirty=new mysqli([[$base],[$base]]);$dirty->sessionFailAt=$boundary;
    $pay=new SifNoviceEnrollmentStageClient($eligible);
    denied(static fn()=>(new Uc111JasomStageRecoveryPreview($pay))->preview($dirty,77),
        'UC111_STAGE_WEB_SESSION_UNTRUSTED');
    check($dirty->reads===$boundary-1 && count($pay->calls)===$boundary-1,
        'dirty session cannot contact PAY or return stale WEB classification');
}
check($db->reads===0,'bad id before I/O');
$result=$preview->preview($db,77);
check($result===['classification'=>'PAY_FOUND_WEB_UNCERTAIN_MANUAL_REVIEW','manual_review'=>true], 'PAY found WEB uncertain');
check($remote->calls===[77],'one remote query');
check($db->reads===2 && count($db->statements)===2,'two local reads');
check(array_reduce($db->statements,static fn($v,$s)=>$v && $s->closed,true),'all statements closed');
check($db->statements[0]->idempotencyKey==='UC111|JASOM|INSCRIPCIO:77','correct key');
check(!str_contains(json_encode($result,JSON_THROW_ON_ERROR), $uuid),'no UUID leak');
check(!str_contains(json_encode($result,JSON_THROW_ON_ERROR),'12345678Z')
    &&!str_contains(json_encode($result,JSON_THROW_ON_ERROR),'original'),'no document or quote leak');
check(str_contains($db->sql[0], 'LIMIT 2'),'ambiguity guard');
check(!str_contains(implode(' ', $db->sql),'UPDATE '),'read only SQL');
foreach ([
    [$base,$absent,'PAY_ABSENT_MANUAL_REVIEW'],
    [$base,$advanced,'PAY_ADVANCED_MANUAL_REVIEW'],
    [array_replace($base,[3=>'PROCESSING',5=>$claim]),$eligible,'PAY_FOUND_WEB_UNCERTAIN_MANUAL_REVIEW'],
    [array_replace($base,[3=>'ACKNOWLEDGED',4=>$uuid]),$eligible,'ALREADY_ACKNOWLEDGED_NO_ACTION'],
    [array_replace($base,[3=>'ACKNOWLEDGED',4=>$uuid]),$absent,'PAY_ABSENT_MANUAL_REVIEW'],
] as [$row,$recovery,$classification]) {
    $db = new mysqli([[$row],[$row]]);
    $remote = new SifNoviceEnrollmentStageClient($recovery);
    $result=(new Uc111JasomStageRecoveryPreview($remote))->preview($db,77);
    check($result['classification']===$classification, 'expected classification '.$classification);
    check($result['manual_review']===($classification!=='ALREADY_ACKNOWLEDGED_NO_ACTION'), 'no silent ACK');
}
foreach ([
    ['kind'=>'OTHER'], ['source_id'=>'78'], ['event'=>'OTHER'],
    ['status'=>'PAID'], ['ack'=>$uuid], ['claim'=>$claim],
] as $change) {
    $row=array_replace(['kind'=>$base[0], 'source_id'=>$base[1], 'event'=>$base[2],
        'status'=>$base[3], 'ack'=>$base[4], 'claim'=>$base[5]], $change);
    denied(static fn()=> Uc111JasomStageRecoveryPreview::validateRow($row,77),
        'UC111_RECOVERY_PREVIEW_ROW_UNTRUSTED');
}
foreach ([
    [3=>'ACKNOWLEDGED',4=>null],
    [3=>'ACKNOWLEDGED',4=>'a-non-uuid'],
    [3=>'PROCESSING',5=>null],
    [3=>'PROCESSING',5=>'not-a-token'],
    [3=>'PENDING',4=>$uuid],
    [3=>'FAILED',5=>$claim],
] as $patch) {
    $row=array_replace($base,$patch);
    $assoc=['kind'=>$row[0],'source_id'=>$row[1],'event'=>$row[2],
        'status'=>$row[3],'ack'=>$row[4],'claim'=>$row[5]];
    denied(static fn()=> Uc111JasomStageRecoveryPreview::validateRow($assoc,77),
        'UC111_RECOVERY_PREVIEW_ROW_UNTRUSTED');
}
foreach ([
    [[$base], [array_replace($base,[3=>'ACKNOWLEDGED',4=>$uuid])]],
    [[$base], [array_replace($base,[3=>'PROCESSING',5=>$claim])]],
] as $rows) {
    $db=new mysqli($rows);$remote=new SifNoviceEnrollmentStageClient($eligible);
    denied(static fn()=> (new Uc111JasomStageRecoveryPreview($remote))->preview($db,77),
        'UC111_RECOVERY_PREVIEW_SOURCE_CHANGED');
    check(count($remote->calls)===1,'no second PAY query on WEB drift');
}
foreach (['prepare','bind','execute','store','result','fetch'] as $fault) {
    $db=new mysqli([[$base]],$fault);
    $remote=new SifNoviceEnrollmentStageClient($eligible);
    denied(static fn()=> (new Uc111JasomStageRecoveryPreview($remote))->preview($db,77),
        'UC111_RECOVERY_PREVIEW_WEB_UNAVAILABLE');
    check($remote->calls===[],'no PAY on WEB read failure');
}
foreach ([[],[$base,$base]] as $rows) {
    $db=new mysqli([$rows]);$remote=new SifNoviceEnrollmentStageClient($eligible);
    denied(static fn()=> (new Uc111JasomStageRecoveryPreview($remote))->preview($db,77),
        'UC111_RECOVERY_PREVIEW_WEB_UNAVAILABLE');
    check($remote->calls===[],'no PAY on absent or duplicate WEB');
}
$db=new mysqli([[$base],[$base]]);$remote=new SifNoviceEnrollmentStageClient(new RuntimeException('sensitive host/SQL'));
denied(static fn()=> (new Uc111JasomStageRecoveryPreview($remote))->preview($db,77),
    'UC111_RECOVERY_PREVIEW_PAY_UNAVAILABLE');
check($db->reads===1,'no reread after remote unavailable');
$db=new mysqli([[$base],[$base]]);$remote=new SifNoviceEnrollmentStageClient(['found'=>'yes']);
denied(static fn()=> (new Uc111JasomStageRecoveryPreview($remote))->preview($db,77),
    'UC111_RECOVERY_PREVIEW_PAY_UNTRUSTED');
check(count($remote->calls)===1, 'no retry on untrusted PAY');
foreach([false,[],str_repeat('x',8193)] as $badContinuity) {
    $db=new mysqli([[array_replace($base,[26=>$badContinuity])]]);
    $remote=new SifNoviceEnrollmentStageClient($eligible);
    denied(static fn()=>(new Uc111JasomStageRecoveryPreview($remote))->preview($db,77),
        'UC111_RECOVERY_PREVIEW_WEB_UNAVAILABLE');
    check($remote->calls===[],'malformed continuity refused before PAY');
}
echo "UC111 WEB/PAY recovery preview: {$passed} PASS / 0 FAIL; offline, read-only.\n";
