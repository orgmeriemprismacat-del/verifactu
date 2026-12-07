<?php

declare(strict_types=1);

/** Offline contract; php -n web/tests/uc111_jasom_stage_batch_fake_mysqli.php */
if (class_exists('mysqli', false)) {
    fwrite(STDERR, "Need php -n without mysqli; no tests run\n");
    exit(2);
}
if (!class_exists('mysqli', false)) {
class mysqli
{
    public int $prepares = 0;
    public array $sql = [];
    public array $statements = [];
    public int $sessionChecks=0;
    public int $sessionFailAt=0;
    public function __construct(public array $rows = [], public array $faults = []) {}
    public function prepare(string $sql): FakeBatchStmt|false
    {
        ++$this->prepares;
        $this->sql[] = $sql;
        if (($this->faults['prepare'] ?? false) === true) return false;
        return $this->statements[] = new FakeBatchStmt($this);
    }
}
}
class FakeBatchStmt
{
    public int|string $num_rows=0;
    public int $errno=0;
    public bool $closed = false;
    public int $limit = 0;
    public string $bindType = '';
    private int $i = 0;
    private mixed $target;
    public function __construct(private mysqli $db) {}
    public function bind_param(string $type, int &$limit): bool
    {
        $this->bindType = $type;
        $this->limit = $limit;
        return !($this->db->faults['bind'] ?? false);
    }
    public function execute(): bool {return !($this->db->faults['execute'] ?? false);}
    public function store_result():bool {
        $this->num_rows=$this->db->faults['row_count']??count($this->db->rows);
        return !($this->db->faults['store']??false);
    }
    public function bind_result(mixed &$value): bool
    {
        $this->target =& $value;
        return !($this->db->faults['result'] ?? false);
    }
    public function fetch(): ?bool
    {
        if (($this->db->faults['fetch'] ?? false) === true) return false;
        if ($this->i===($this->db->faults['stop_at']??-1)) {
            $this->errno=$this->db->faults['fetch_errno']??0;
            return null;
        }
        if (!array_key_exists($this->i, $this->db->rows)) return null;
        $this->target = $this->db->rows[$this->i++];
        return true;
    }
    public function close(): void {$this->closed = true;}
}
final class Uc111JasomStageSessionGuard {
    public static function assertOutsideTransaction(mysqli $db):void {
        if(++$db->sessionChecks===$db->sessionFailAt)
            throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNTRUSTED',503);
    }
}
final class Uc111JasomStageDispatchCoordinator
{
    public array $ids = [];
    public function __construct(public array $results = []) {}
    public function dispatch(mysqli $db, int $id): array
    {
        $this->ids[] = $id;
        $result = $this->results[$id] ?? ['ok'=>true,'stage_status'=>'ACKNOWLEDGED'];
        if ($result instanceof Throwable) throw $result;
        return $result;
    }
}
require dirname(__DIR__) . '/app/inc/Uc111JasomStageBatchProcessor.php';
$passed = 0;
function ok(bool $value, string $name): void
{
    global $passed;
    if (!$value) throw new RuntimeException('Failed ' . $name);
    ++$passed;
}
function rejects(callable $run, string $error): void
{
    global $passed;
    try { $run(); } catch (Throwable $e) {
        if ($e->getMessage() !== $error) throw $e;
        ++$passed;
        return;
    }
    throw new RuntimeException('Accepted ' . $error);
}
function enableBatch(): void
{
    putenv('SIF_ENV=test');
    putenv('UC111_STAGE_OUTBOX_DISPATCH_ENABLED=1');
    putenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=1');
}
$db = new mysqli(['7']);
$dispatcher = new Uc111JasomStageDispatchCoordinator();
$runner = new Uc111JasomStageBatchProcessor($dispatcher);
foreach (['SIF_ENV=production','UC111_STAGE_OUTBOX_DISPATCH_ENABLED=0',
          'SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=0'] as $disabled) {
    enableBatch(); putenv($disabled);
    rejects(static fn()=>$runner->run($db), 'UC111_STAGE_BATCH_DISABLED');
    ok($db->prepares===0 && $dispatcher->ids===[], 'gate before DB/dispatch');
}
enableBatch();
foreach ([0,21,-1] as $invalid) {
    rejects(static fn()=>$runner->run($db,$invalid),'UC111_STAGE_BATCH_LIMIT_INVALID');
}
try { new Uc111JasomStageBatchProcessor(new stdClass()); throw new RuntimeException('Accepted invalid dispatcher'); }
catch (TypeError $expected) { ++$passed; }
$db = new mysqli(['7','8']); $dispatcher = new Uc111JasomStageDispatchCoordinator();
$result = (new Uc111JasomStageBatchProcessor($dispatcher))->run($db,2);
ok($result===['selected'=>2,'acknowledged'=>2,'not_acknowledged'=>0], 'batch result');
ok($dispatcher->ids===[7,8], 'stable ascending dispatch');
ok($db->prepares===1, 'one read only SQL');
ok($db->statements[0]->bindType==='i' && $db->statements[0]->limit===2, 'bound limit');
foreach (["STATUS='PENDING'","CLAIM_TOKEN IS NULL","ACK_RESOURCE_UUID IS NULL",
          'ATTEMPTS < 5', 'NEXT_ATTEMPT_AT', 'ORDER BY o.ID ASC LIMIT ?'] as $required) {
    ok(str_contains($db->sql[0],$required),'SQL filter '.$required);
}
ok($db->statements[0]->closed,'statement closed');
$db = new mysqli([]);
$result=(new Uc111JasomStageBatchProcessor(new Uc111JasomStageDispatchCoordinator()))->run($db,10);
ok($result===['selected'=>0,'acknowledged'=>0,'not_acknowledged'=>0],'empty batch');
$db=new mysqli(['5','6','7']);
$dispatcher=new Uc111JasomStageDispatchCoordinator([6=>new RuntimeException('sensitive account no show'),7=>['ok'=>false]]);
$res=(new Uc111JasomStageBatchProcessor($dispatcher))->run($db,5);
ok($res===['selected'=>3,'acknowledged'=>1,'not_acknowledged'=>2],'failure counted, no retry');
ok($dispatcher->ids===[5,6,7],'do not resend failed enrollment');
ok(!str_contains(json_encode($res,JSON_THROW_ON_ERROR),'sensitive'),'no leak');
foreach ([['0'],['01'],['1e3'],['-2'],['9223372036854775808'],[null],[true],[7,7],[1,2,3]] as $bad) {
    $db=new mysqli($bad);$dispatcher=new Uc111JasomStageDispatchCoordinator();
    rejects(static fn()=>(new Uc111JasomStageBatchProcessor($dispatcher))->run($db,2),
        'UC111_STAGE_BATCH_SOURCE_INVALID');
    ok($dispatcher->ids===[], 'invalid selection sends nothing');
    ok($db->statements[0]->closed, 'invalid statement closed');
}
foreach (['prepare','bind','execute','store','result','fetch'] as $fault) {
    $db=new mysqli(['7'],[$fault=>true]);$dispatcher=new Uc111JasomStageDispatchCoordinator();
    rejects(static fn()=>(new Uc111JasomStageBatchProcessor($dispatcher))->run($db,2),
        'UC111_STAGE_BATCH_SELECT_UNAVAILABLE');
    ok($dispatcher->ids===[], 'SQL failure no dispatch');
}
foreach([[],['7']] as $rows) {
    foreach([1,2] as $boundary) {
        $db=new mysqli($rows);$db->sessionFailAt=$boundary;
        $dispatcher=new Uc111JasomStageDispatchCoordinator();
        rejects(static fn()=>(new Uc111JasomStageBatchProcessor($dispatcher))->run($db,2),
            'UC111_STAGE_WEB_SESSION_UNTRUSTED');
        ok($db->prepares===$boundary-1&&$dispatcher->ids===[],'session checked even for empty batch');
    }
}
foreach([['stop_at'=>1],['stop_at'=>2,'fetch_errno'=>2013],['row_count'=>'2']] as $faults) {
    $db=new mysqli(['7','8'],$faults);$dispatcher=new Uc111JasomStageDispatchCoordinator();
    rejects(static fn()=>(new Uc111JasomStageBatchProcessor($dispatcher))->run($db,2),
        'UC111_STAGE_BATCH_SELECT_UNAVAILABLE');
    ok($dispatcher->ids===[]&&$db->statements[0]->closed,'partial/failed result never dispatched');
}
echo "UC111 stage batch (offline): {$passed} PASS / 0 FAIL; no DB/HTTP.\n";
