<?php

declare(strict_types=1);

// Offline UC-020: exercise canonical commercial repositories without opening DB.
require_once dirname(__DIR__) . '/src/autoload.php';
require_once dirname(__DIR__) . '/src/Repository/CommercialOperationRepository.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialPdoBoundary;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Repository\CommercialOperationLineRepository;
use Prisma\Sif\Repository\OperationalEventRepository;

final class Uc020CommercialStmt extends PDOStatement
{
    public array $bindings = [];
    public function __construct(private array $step) {}
    public function execute(?array $params = null): bool
    {
        $this->bindings = $params ?? [];
        if ($this->step['executeThrow'] ?? false) throw new PDOException('PRIVATE SQL');
        return !($this->step['executeFalse'] ?? false);
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed
    {
        if ($this->step['fetchThrow'] ?? false) throw new PDOException('PRIVATE SQL');
        return $this->step['row'] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        if ($this->step['allThrow'] ?? false) throw new PDOException('PRIVATE SQL');
        if ($this->step['allFalse'] ?? false) return false;
        return $this->step['rows'] ?? [];
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->step['columnThrow'] ?? false) throw new PDOException('PRIVATE SQL');
        return $this->step['column'] ?? false;
    }
    public function rowCount(): int
    {
        if ($this->step['countThrow'] ?? false) throw new PDOException('PRIVATE SQL');
        return $this->step['affected'] ?? 1;
    }
    public function errorCode(): ?string { return $this->step['state'] ?? '00000'; }
}

final class Uc020CommercialPdo extends PDO
{
    public array $queries = [];
    public array $statements = [];
    private int $next = 0;
    public function __construct(private array $steps, private bool $transaction = false) {}
    public function inTransaction(): bool { return $this->transaction; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!array_key_exists($this->next, $this->steps)) throw new LogicException('Unexpected query');
        $step = $this->steps[$this->next++];
        if ($step['prepareThrow'] ?? false) throw new PDOException('PRIVATE SQL');
        if ($step['prepareFalse'] ?? false) return false;
        return $this->statements[] = new Uc020CommercialStmt($step);
    }
}

function uc020Check(bool $condition, string $name): void
{
    global $pass, $fail;
    echo ($condition ? 'PASS ' : 'FAIL ') . $name . "\n";
    $condition ? ++$pass : ++$fail;
}
function uc020Fails(callable $action, int $code): bool
{
    try { $action(); return false; }
    catch (Throwable $e) { return $e instanceof SifException && $e->getCode() === $code
        && !str_contains($e->getMessage(), 'PRIVATE'); }
}
function uc020Party(): array
{
    return ['uuid_operation'=>'op-1','party_key'=>'student-1','party_role'=>'PARTICIPANT',
        'legacy_person_id'=>null,'nif_cif'=>'NIF','nom_rao'=>'Alumne','email'=>null,
        'product_code'=>'ABC','product_edition'=>'2026/10','line_amount'=>'90.00','snapshot_json'=>'{}'];
}
function uc020Line(): array
{
    return ['uuid_line'=>'line-1','uuid_operation'=>'op-1','parent_uuid_line'=>null,
        'line_type'=>'COURSE','order'=>1,'product_type'=>'CURS','product_code'=>'ABC',
        'product_edition'=>'2026/10','participant_party_key'=>'student-1','description'=>'Curs',
        'quantity'=>'1.00','unit_price'=>'120.00','gross_amount'=>'120.00',
        'discount_amount'=>'30.00','net_amount'=>'90.00','tax_regime'=>'EXEMPT',
        'tax_rate'=>'0.00','tax_amount'=>'0.00','exemption_reason'=>'E1',
        'price_rule_version'=>'ALUMNE_PRISMA_WEB_LEGACY_V2','snapshot_json'=>'{}','status'=>'VALIDATED'];
}
function uc020Event(): array
{
    return ['operation_type'=>'COMMERCIAL_OFFER','source_type'=>'CURS','source_id'=>'200',
        'fiscal_impact'=>'NONE','economic_impact'=>'COMMERCIAL_PRICE_ONLY',
        'status'=>'INTENT_CREATED','reason_code'=>'ALUMNE_PRISMA_CHECKOUT_STAGED',
        'actor_type'=>'SYSTEM','source_channel'=>'WEB','correlation_id'=>'UC020|200',
        'occurred_at'=>'2026-10-18 20:00:00','before_snapshot'=>null,
        'after_snapshot'=>['net'=>'90.00','discount'=>'30.00']];
}

$pass=0; $fail=0;
foreach (['prepareFalse','executeFalse','prepareThrow','executeThrow'] as $mode) {
    $pdo = new Uc020CommercialPdo([[$mode=>true]]);
    uc020Check(uc020Fails(fn()=>CommercialPdoBoundary::run($pdo,'SELECT 1',[200]),503), 'PDO run '.$mode);
}
foreach (['00000','02000'] as $state) {
    $stmt = new Uc020CommercialStmt(['state'=>$state]);
    uc020Check(CommercialPdoBoundary::one($stmt)===null, 'PDO one legitimate empty '.$state);
}
foreach (['HY000','23000'] as $state) {
    uc020Check(uc020Fails(fn()=>CommercialPdoBoundary::one(new Uc020CommercialStmt(['state'=>$state])),503),
        'PDO one error '.$state);
}
uc020Check(uc020Fails(fn()=>CommercialPdoBoundary::one(new Uc020CommercialStmt(['fetchThrow'=>true])),503), 'PDO one exception');
uc020Check(CommercialPdoBoundary::one(new Uc020CommercialStmt(['row'=>['ID'=>1]]))===['ID'=>1], 'PDO one row');
uc020Check(uc020Fails(fn()=>CommercialPdoBoundary::all(new Uc020CommercialStmt(['allFalse'=>true])),503), 'PDO all false');
uc020Check(uc020Fails(fn()=>CommercialPdoBoundary::all(new Uc020CommercialStmt(['allThrow'=>true])),503), 'PDO all exception');
uc020Check(CommercialPdoBoundary::all(new Uc020CommercialStmt(['rows'=>[]]))===[], 'PDO all legitimate empty');
foreach ([false, 'abc','-1','18446744073709551616'] as $bad) {
    uc020Check(uc020Fails(fn()=>CommercialPdoBoundary::count(new Uc020CommercialStmt(['column'=>$bad])),503), 'PDO count invalid '.var_export($bad,true));
}
foreach (['0','1',5] as $ok) {
    uc020Check(CommercialPdoBoundary::count(new Uc020CommercialStmt(['column'=>$ok]))===(int)$ok, 'PDO count '.(string)$ok);
}
uc020Check(uc020Fails(fn()=>CommercialPdoBoundary::affected(new Uc020CommercialStmt(['countThrow'=>true])),503), 'PDO rowCount exception');
uc020Check(uc020Fails(fn()=>CommercialPdoBoundary::affected(new Uc020CommercialStmt(['affected'=>-1])),503), 'PDO rowCount negative');
uc020Check(CommercialPdoBoundary::affected(new Uc020CommercialStmt(['affected'=>0]))===0, 'PDO rowCount zero');

$party = new CommercialOperationPartyRepository();
$line = new CommercialOperationLineRepository();
$events = new OperationalEventRepository(new UuidGenerator());
foreach (['prepareFalse','executeFalse','prepareThrow','executeThrow'] as $mode) {
    uc020Check(uc020Fails(fn()=> $party->insert(new Uc020CommercialPdo([[$mode=>true]]), uc020Party()),503), 'party INSERT '.$mode);
    uc020Check(uc020Fails(fn()=> $line->insert(new Uc020CommercialPdo([[$mode=>true]]), uc020Line()),503), 'line INSERT '.$mode);
    uc020Check(uc020Fails(fn()=> $events->append(new Uc020CommercialPdo([[$mode=>true]]), uc020Event()),503), 'event INSERT '.$mode);
}
foreach (['prepareFalse','executeFalse','prepareThrow','executeThrow'] as $mode) {
    uc020Check(uc020Fails(fn()=> $party->find(new Uc020CommercialPdo([[$mode=>true]]),'op-1','student-1','PARTICIPANT'),503), 'party find '.$mode);
    uc020Check(uc020Fails(fn()=> $party->findByOperationAndRole(new Uc020CommercialPdo([[$mode=>true]]),'op-1','PARTICIPANT'),503), 'party by role '.$mode);
    uc020Check(uc020Fails(fn()=> $line->findByOperationAndOrder(new Uc020CommercialPdo([[$mode=>true]]),'op-1',1),503), 'line by order '.$mode);
}
uc020Check($party->find(new Uc020CommercialPdo([['row'=>false]]),'op-1','student-1','PARTICIPANT')===null, 'party no row');
uc020Check(uc020Fails(fn()=> $party->find(new Uc020CommercialPdo([['row'=>false,'state'=>'HY000']]),'op-1','student-1','PARTICIPANT'),503), 'party fetch error');
uc020Check(uc020Fails(fn()=> $party->findByOperationAndRole(new Uc020CommercialPdo([['allFalse'=>true]]),'op-1','PARTICIPANT'),503), 'party fetchAll false');
uc020Check(uc020Fails(fn()=> $line->findByOperationAndOrder(new Uc020CommercialPdo([['allFalse'=>true]]),'op-1',1),503), 'line fetchAll false');
uc020Check($party->findByOperationAndRole(new Uc020CommercialPdo([['rows'=>[]]]),'op-1','PARTICIPANT')===null, 'party by role empty');
uc020Check($line->findByOperationAndOrder(new Uc020CommercialPdo([['rows'=>[]]]),'op-1',1)===null, 'line by order empty');
$duplicate=[['PARTY_KEY'=>'p1'],['PARTY_KEY'=>'p2']];
try { $party->findByOperationAndRole(new Uc020CommercialPdo([['rows'=>$duplicate]]),'op-1','PARTICIPANT'); uc020Check(false,'party duplicate'); }
catch (RuntimeException $e) { uc020Check(str_contains($e->getMessage(),'multiple parties'),'party duplicate'); }
try { $line->findByOperationAndOrder(new Uc020CommercialPdo([['rows'=>$duplicate]]),'op-1',1); uc020Check(false,'line duplicate'); }
catch (RuntimeException $e) { uc020Check(str_contains($e->getMessage(),'duplicate line'),'line duplicate'); }
$pdb=new Uc020CommercialPdo([[]]); $res=$party->insert($pdb,uc020Party());
uc020Check(count($pdb->statements[0]->bindings)===11 && $res['party_key']==='student-1', 'party insert 11 bindings');
$ldb=new Uc020CommercialPdo([[]]); $line->insert($ldb,uc020Line());
uc020Check(count($ldb->statements[0]->bindings)===22 && $ldb->statements[0]->bindings[0]==='line-1', 'line insert 22 bindings');
$edb=new Uc020CommercialPdo([[]]); $uid=$events->append($edb,uc020Event());
uc020Check(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uid)===1, 'event UUID');
$values=$edb->statements[0]->bindings;
uc020Check(count($values)===20 && $values[13]===hash('sha256',$values[11]) && $values[10]===null,
    'event exact payload and SHA-256');
uc020Check(uc020Fails(fn()=> $events->append(new Uc020CommercialPdo([]),array_replace(uc020Event(),['status'=>''])),422), 'event empty status validation');

function uc020Operation(): array
{
    return ['uuid_operation'=>'op-1','idempotency_key'=>'UC020|200','operation_type'=>'ENROLLMENT',
        'source_channel'=>'WEB','source_type'=>'CURS','source_id'=>'200','product_type'=>'CURS',
        'product_code'=>'ABC','product_edition'=>'2026/10','classification'=>'BILLABLE',
        'classification_reason'=>'ALUMNE_PRISMA_VALIDATED','status'=>'INTENT_CREATED','currency'=>'EUR',
        'gross_amount'=>'120.00','discount_amount'=>'30.00','net_amount'=>'90.00',
        'price_snapshot_json'=>'{}','capacity_snapshot_json'=>null,'tax_snapshot_json'=>'{}',
        'expires_at'=>null,'created_by'=>'uc-020-test'];
}
$operations=new CommercialOperationRepository();
foreach (['prepareFalse','executeFalse','prepareThrow','executeThrow'] as $mode) {
    uc020Check(uc020Fails(fn()=> $operations->findByIdempotencyKey(new Uc020CommercialPdo([[$mode=>true]]),'UC020|200'),503), 'operation idempotency '.$mode);
    uc020Check(uc020Fails(fn()=> $operations->findByUuid(new Uc020CommercialPdo([[$mode=>true]]),'op-1'),503), 'operation by uuid '.$mode);
    uc020Check(uc020Fails(fn()=> $operations->findBySource(new Uc020CommercialPdo([[$mode=>true]]),'CURS','200'),503), 'operation by source '.$mode);
    uc020Check(uc020Fails(fn()=> $operations->findByIntentUuid(new Uc020CommercialPdo([[$mode=>true]]),'intent-1'),503), 'operation by intent '.$mode);
    uc020Check(uc020Fails(fn()=> $operations->insert(new Uc020CommercialPdo([[$mode=>true]]),uc020Operation()),503), 'operation insert '.$mode);
}
uc020Check($operations->findByIdempotencyKey(new Uc020CommercialPdo([[]]),'UC020|200')===null,'operation idempotency legitimate no row');
uc020Check(uc020Fails(fn()=> $operations->findByIdempotencyKey(new Uc020CommercialPdo([['state'=>'HY000']]),'UC020|200'),503), 'operation idempotency failed fetch');
uc020Check($operations->findBySource(new Uc020CommercialPdo([['rows'=>[]]]),'CURS','200')===[], 'operation source empty');
uc020Check(uc020Fails(fn()=> $operations->findBySource(new Uc020CommercialPdo([['allFalse'=>true]]),'CURS','200'),503), 'operation source false all');
uc020Check(uc020Fails(fn()=> $operations->findByIntentUuid(new Uc020CommercialPdo([['allFalse'=>true]]),'intent-1'),503), 'operation intent false all');
uc020Check($operations->findByIntentUuid(new Uc020CommercialPdo([['rows'=>[]]]),'intent-1')===null,'operation intent empty');
try {$operations->findByIntentUuid(new Uc020CommercialPdo([['rows'=>[['UUID_OPERATION'=>'1'],['UUID_OPERATION'=>'2']]]]),'intent-1');uc020Check(false,'operation intent duplicate');}
catch (SifException $e){uc020Check($e->getCode()===409,'operation intent duplicate');}
$db=new Uc020CommercialPdo([[]]);$out=$operations->insert($db,uc020Operation());
uc020Check($out['uuid_operation']==='op-1' && count($db->statements[0]->bindings)===21, 'operation insert 21 parameters');
uc020Check($operations->findByUuid(new Uc020CommercialPdo([['row'=>['UUID_OPERATION'=>'op-1']]]),'op-1')===['UUID_OPERATION'=>'op-1'],'operation UUID result');
$db=new Uc020CommercialPdo([['rows'=>[]]]);$operations->findBySource($db,'CURS','200',true);
uc020Check(str_ends_with($db->queries[0],' FOR UPDATE'),'operation source lock');
$db=new Uc020CommercialPdo([['row'=>['UUID_INTENT'=>null]],['affected'=>1]]);
$operations->linkIntent($db,'op-1','intent-1');
uc020Check(count($db->queries)===2 && $db->statements[1]->bindings===['intent-1','op-1'],'link intent successful CAS');
uc020Check(uc020Fails(fn()=> $operations->linkIntent(new Uc020CommercialPdo([['row'=>['UUID_INTENT'=>null]],['executeFalse'=>true]]),'op-1','intent-1'),503),'link intent update execute false');
try{$operations->linkIntent(new Uc020CommercialPdo([['row'=>['UUID_INTENT'=>'other']]]),'op-1','intent-1');uc020Check(false,'link intent conflicting pointer');}
catch(SifException $e){uc020Check($e->getCode()===409,'link intent conflicting pointer');}
$db=new Uc020CommercialPdo([['row'=>['UUID_INTENT'=>'intent-1']]]);$operations->linkIntent($db,'op-1','intent-1');
uc020Check(count($db->queries)===1,'link intent idempotent');
try{$operations->linkIntent(new Uc020CommercialPdo([['row'=>['UUID_INTENT'=>null]],['affected'=>0]]),'op-1','intent-1');uc020Check(false,'link intent CAS zero rows');}
catch(SifException $e){uc020Check($e->getCode()===409,'link intent CAS zero rows');}
$db=new Uc020CommercialPdo([['row'=>['UUID_FACTURA'=>null]],['affected'=>1]]);$operations->linkInvoice($db,'op-1','invoice-1');
uc020Check(count($db->queries)===2 && $db->statements[1]->bindings===['invoice-1','op-1'],'link invoice successful CAS');
uc020Check(uc020Fails(fn()=> $operations->linkInvoice(new Uc020CommercialPdo([['row'=>['UUID_FACTURA'=>null]],['executeFalse'=>true]]),'op-1','invoice-1'),503),'link invoice update execute false');
$db=new Uc020CommercialPdo([['row'=>['UUID_FACTURA'=>'invoice-1']]]);$operations->linkInvoice($db,'op-1','invoice-1');
uc020Check(count($db->queries)===1,'link invoice same UUID idempotent');
try {$operations->linkInvoice(new Uc020CommercialPdo([['row'=>['UUID_FACTURA'=>'other']]]),'op-1','invoice-1');uc020Check(false,'link invoice conflict');}
catch (SifException $e){uc020Check($e->getCode()===409,'link invoice conflict');}
try {$operations->linkOrVerifyFiscalInvoice(new Uc020CommercialPdo([],false),'op-1','invoice-1');uc020Check(false,'fiscal link no transaction');}
catch(SifException $e){uc020Check($e->getCode()===409,'fiscal link no transaction');}
uc020Check(uc020Fails(fn()=> $operations->linkOrVerifyFiscalInvoice(new Uc020CommercialPdo([['row'=>['UUID_FACTURA'=>null]],['column'=>false]],true),'op-1','invoice-1'),503),'fiscal link no count 503');
try {$operations->linkOrVerifyFiscalInvoice(new Uc020CommercialPdo([['row'=>['UUID_FACTURA'=>null]],['column'=>'0']],true),'op-1','invoice-1');uc020Check(false,'fiscal link genuine count zero');}
catch(SifException $e){uc020Check($e->getCode()===409,'fiscal link genuine count zero');}
$db=new Uc020CommercialPdo([['row'=>['UUID_FACTURA'=>'invoice-1']],['column'=>'1']],true);
$operations->linkOrVerifyFiscalInvoice($db,'op-1','invoice-1');
uc020Check(count($db->queries)===2,'fiscal link preexisting invoice');
$db=new Uc020CommercialPdo([['row'=>['UUID_FACTURA'=>null]],['column'=>'1'],['row'=>['UUID_FACTURA'=>null]],['affected'=>1]],true);
$operations->linkOrVerifyFiscalInvoice($db,'op-1','invoice-1');
uc020Check(count($db->queries)===4,'fiscal link first invoice CAS');
$db=new Uc020CommercialPdo([['affected'=>1]]);$operations->updateStatus($db,'op-1','INTENT_CREATED');
uc020Check($db->statements[0]->bindings===['INTENT_CREATED','op-1'],'status update affected one');
uc020Check(uc020Fails(fn()=> $operations->updateStatus(new Uc020CommercialPdo([['executeFalse'=>true]]),'op-1','INTENT_CREATED'),503),'status execute failed');
uc020Check(uc020Fails(fn()=> $operations->updateStatus(new Uc020CommercialPdo([['countThrow'=>true]]),'op-1','INTENT_CREATED'),503),'status rowCount throws');
$db=new Uc020CommercialPdo([['affected'=>0],['row'=>['STATUS'=>'INTENT_CREATED']]]);$operations->updateStatus($db,'op-1','INTENT_CREATED');
uc020Check(count($db->queries)===2,'status already applied without overwrite');
try{$operations->updateStatus(new Uc020CommercialPdo([['affected'=>0],['row'=>['STATUS'=>'OTHER']]]),'op-1','INTENT_CREATED');uc020Check(false,'status stale');}
catch(SifException $e){uc020Check($e->getCode()===409,'status stale');}
try{$operations->updateStatus(new Uc020CommercialPdo([['affected'=>2]]),'op-1','INTENT_CREATED');uc020Check(false,'status multiple rows');}
catch(RuntimeException $e){uc020Check(str_contains($e->getMessage(),'multiple rows'),'status multiple rows');}

printf("UC-020 commercial PDO repositories: %d PASS / %d FAIL\n",$pass,$fail);
exit($fail === 0 ? 0 : 1);
