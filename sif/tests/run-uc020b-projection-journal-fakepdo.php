<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountProjectionJournal;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require __DIR__ . '/../src/Exception/SifException.php';
require_once __DIR__ . '/../src/Service/SensitiveDiscountProjectionPayload.php';
require __DIR__ . '/../src/Domain/DecimalAmount.php';
require __DIR__ . '/../src/Service/SensitiveDiscountProjectionJournal.php';

const V = '22222222-2222-4222-8222-222222222222';
const O = '11111111-1111-4111-8111-111111111111';
const E = '33333333-3333-4333-8333-333333333333';
const DIGEST = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const REQUEST = 'projection:test:0001';

final class Uc020bJournalFakePdo extends PDO
{
    public array $operation;
    public array $case;
    public array $review;
    public array $evidence;
    public array $projection = [];
    public array $sqlLog = [];
    public bool $failedInsert = false;
    public bool $failedUpdate = false;
    public ?string $returnFalseForSql = null;
    public bool $multipleReviews = false;
    public bool $active = false;
    public bool $returnFalseBegin=false;
    public bool $returnFalseCommit=false;
    public ?string $commitFailure=null;
    public bool $rollbackThrows=false;
    public int $beginIndex=0;
    public int $commitIndex=0;
    public ?int $returnFalseOnBeginNumber=null;
    public ?int $returnFalseOnCommitNumber=null;
    public int $writeCount = 0;
    private array $snapshot = [];

    public function __construct()
    {
        $this->operation = [
            'UUID_OPERATION'=>O, 'SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>'712',
            'CURRENCY'=>'EUR', 'STATUS'=>'PENDING_VALIDATION',
            'GROSS_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00',
            'UUID_INTENT'=>null,'UUID_FACTURA'=>null,'UUID_PAYMENT'=>null,
        ];
        $this->case = [
            'UUID_VALIDATION'=>V, 'UUID_OPERATION'=>O, 'SUBJECT_PARTY_KEY'=>'BENEF:712',
            'DISCOUNT_TYPE'=>'8','STATUS'=>'APPROVED','RULE_VERSION'=>'r1',
            'VALIDATED_BY'=>'secretary','VALIDATED_AT'=>'2026-10-16 13:00:00',
            'RESULT_DISCOUNT_AMOUNT'=>'20.00',
            'RULE_SNAPSHOT_JSON'=>json_encode([
                'kind'=>'SENSITIVE_DOCUMENTARY_PENDING', 'discount_type'=>'8',
                'rule_version'=>'r1', 'price_applied'=>'NO',
                'public_text'=>'Descompte aplicat', 'request_actor_sha256'=>str_repeat('b',64),
            ], JSON_THROW_ON_ERROR),
        ];
        $payload = [
            'actor'=>'secretary', 'validation'=>V, 'operation'=>O,
            'subject'=>'BENEF:712', 'decision'=>'APPROVED', 'content_hash'=>DIGEST,
        ];
        $raw = json_encode($payload,JSON_THROW_ON_ERROR);
        $this->review = [
            'REQUEST_ID'=>'review:test:0001', 'UUID_EVIDENCE'=>E, 'UUID_VALIDATION'=>V,
            'STATUS'=>'PENDING_PROJECTION', 'PAYLOAD_HASH'=>hash('sha256',$raw),
            'PAYLOAD_JSON'=>$raw,
        ];
        $this->evidence = [
            'UUID_EVIDENCE'=>E, 'STORAGE_STATUS'=>'READY','ACCESS_CLASSIFICATION'=>'RESTRICTED',
            'CONTENT_HASH'=>DIGEST, 'DELETED_AT'=>null,
        ];
    }
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool
    {
        if ($this->active) throw new RuntimeException('Nested transaction');
        ++$this->beginIndex;
        if ($this->returnFalseBegin || $this->returnFalseOnBeginNumber===$this->beginIndex) return false;
        $this->snapshot=$this->projection;
        $this->active=true;
        return true;
    }
    public function commit(): bool {
        ++$this->commitIndex;
        if($this->commitFailure==='before')throw new PDOException('SYNTHETIC_COMMIT_BEFORE');
        if ($this->returnFalseCommit || $this->returnFalseOnCommitNumber===$this->commitIndex) return false;
        $this->active=false;
        if($this->commitFailure==='after')throw new PDOException('SYNTHETIC_COMMIT_AFTER');
        return true;
    }
    public function rollBack(): bool { if($this->rollbackThrows)throw new PDOException('SYNTHETIC_ROLLBACK'); $this->projection=$this->snapshot; $this->active=false; return true; }
    public function prepare(string $query, array $options=[]): PDOStatement|false
    {
        $this->sqlLog[] = $query;
        return new Uc020bJournalFakeStatement($this,$query);
    }
}
final class Uc020bJournalFakeStatement extends PDOStatement
{
    private mixed $single = false;
    private array $all = [];
    private int $affected = 0;
    public function __construct(private Uc020bJournalFakePdo $db,private string $sql) {}
    public function execute(?array $params=null): bool
    {
        if(str_contains($this->sql,'enrollment_payment_flow_lock')){
            $this->all=str_starts_with(trim($this->sql),'SELECT')?[['SOURCE_ID'=>($params??[])[1]]]:[];return true;
        }
        $p=$params??[];
        $this->single=false;$this->all=[];$this->affected=0;
        if (is_string($this->db->returnFalseForSql)
            && str_contains($this->sql, $this->db->returnFalseForSql)) {
            return false; // PDO ERRMODE_SILENT - no mutation occurred.
        }
        if (str_contains($this->sql,'FROM commercial_operation') && str_contains($this->sql,'WHERE UUID_OPERATION=?')) {
            $this->single = $p[0] === O ? $this->db->operation : false;
        } elseif (str_contains($this->sql,'FROM discount_validation') && str_contains($this->sql,'WHERE UUID_VALIDATION=?')) {
            $this->single = $p[0] === V ? $this->db->case : false;
        } elseif (str_contains($this->sql,'FROM discount_evidence_work') && str_contains($this->sql,'WHERE UUID_VALIDATION=?')) {
            $this->all=$p[0]===V?[$this->db->review]:[];
            if($this->db->multipleReviews)$this->all[]=$this->db->review;
        } elseif (str_contains($this->sql,'FROM discount_evidence') && str_contains($this->sql,'WHERE UUID_EVIDENCE=?')) {
            $this->single=$p[0]===E?$this->db->evidence:false;
        } elseif (str_contains($this->sql,'FROM discount_evidence_work') && str_contains($this->sql,'WHERE REQUEST_ID=?')) {
            foreach($this->db->projection as $row){
                if($row['REQUEST_ID']===$p[0]) { $this->single=$row; break; }
            }
        } elseif (str_contains($this->sql,"WHERE WORK_KIND='PRICE_PROJECTION'")) {
            $this->all=array_values(array_filter($this->db->projection,
                static fn(array $row):bool=>$row['UUID_EVIDENCE']===$p[0]));
        } elseif (str_contains($this->sql,'UPDATE discount_evidence_work')) {
            if($this->db->failedUpdate)throw new RuntimeException('FAKE_UPDATE_FAILURE');
            foreach($this->db->projection as &$row) {
                if($row['REQUEST_ID']===$p[2] && $row['STATUS']==='WAITING_RECONFIRMATION'
                    && $row['PAYLOAD_HASH']===$p[3]) {
                    $row['PAYLOAD_JSON']=$p[0];$row['PAYLOAD_HASH']=$p[1];
                    $row['STATUS']='READY_FOR_WEB';$this->affected=1;
                    $this->db->writeCount++;
                    break;
                }
            }
            unset($row);
        } elseif (str_contains($this->sql,'INSERT INTO discount_evidence_work')) {
            if($this->db->failedInsert) throw new RuntimeException('FAKE_INSERT_FAILURE');
            $this->db->writeCount++;
            $this->db->projection[]=[
                'REQUEST_ID'=>$p[0], 'WORK_KIND'=>'PRICE_PROJECTION',
                'UUID_VALIDATION'=>$p[1], 'UUID_EVIDENCE'=>$p[2],
                'ACTOR_ID'=>$p[3], 'PAYLOAD_HASH'=>$p[4],
                'PAYLOAD_JSON'=>$p[5], 'STATUS'=>'WAITING_RECONFIRMATION',
            ];
            $this->affected=1;
        } else throw new RuntimeException('Unsupported fake SQL: '.$this->sql);
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed
    { return $this->single; }
    public function fetchColumn(int $column=0):mixed{return $this->all[0]['SOURCE_ID']??false;}
    public function errorCode():?string{return '00000';}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
        if(str_contains($this->sql,'SELECT SOURCE_TYPE,SOURCE_ID FROM commercial_operation'))return is_array($this->single)?[$this->single]:[]; return $this->all; }
    public function rowCount():int { return $this->affected; }
}

function fixtures(): Uc020bJournalFakePdo { return new Uc020bJournalFakePdo(); }
function proposal(Uc020bJournalFakePdo $db):array
{
    $offer=$db->case['STATUS']==='APPROVED'?'SENSITIVE':'AP';
    $net=$db->case['STATUS']==='APPROVED'?'80.00':'90.00';
    $revision='r2026';
    $hash=hash('sha256',implode('|',[V,O,712,$db->case['STATUS'],$revision,$offer,$net,$db->review['PAYLOAD_HASH']]));
    return [
        'uuid_validation'=>V,'uuid_operation'=>O,'id_insc'=>712,
        'decision'=>$db->case['STATUS'],
        'expected_valid_desc'=>$db->case['STATUS']==='APPROVED'?1:2,
        'new_discount_type'=>$db->case['STATUS']==='APPROVED'?8:1,
        'proposed_net'=>$net, 'quote_revision'=>$revision,
        'proposal_fingerprint'=>$hash,'needs_reconfirmation'=>true,
        'price_applied'=>false,'payment_enabled'=>false,
    ];
}
function service(bool $authorized=true,bool $freshQuote=true):SensitiveDiscountProjectionJournal
{
    return new SensitiveDiscountProjectionJournal(['PENDING_VALIDATION'],
        static fn(string $actor,array $case,array $operation,array $projection):bool=>
            $authorized && $actor==='operator',
        static fn(PDO $db,array $case,array $operation,array $projection):bool=>$freshQuote
    );
}
function call(Uc020bJournalFakePdo $db,?array $p=null,string $key=REQUEST,
    string $actor='operator',?SensitiveDiscountProjectionJournal $s=null):array
{
    $s??=service();
    return $s->prepare($db,$actor,$key,$p??proposal($db));
}
$passes=0;$fails=0;
function verify(bool $condition,string $message):void
{
    global $passes,$fails;
    if($condition){++$passes;echo '[PASS] '.$message.PHP_EOL;}
    else{++$fails;fwrite(STDERR,'[FAIL] '.$message.PHP_EOL);}
}
function rejects(int $code,callable $fn,string $message):void
{
    try{$fn();verify(false,$message);}
    catch(SifException $e){verify($e->getCode()===$code,$message);}
    catch(Throwable $e){verify(false,$message.' unexpected '.$e::class.' '.$e->getMessage());}
}

$db=fixtures();$first=call($db);
verify($first['status']==='WAITING_RECONFIRMATION'&&!$first['web_applied']&&!$first['payment_enabled'],'durable work stays pending and unpayable');
verify(count($db->projection)===1 && $db->writeCount===1 && !$db->inTransaction(),'one projection row durably inserted');
// MySQL JSON storage may reorder keys; immutable digest is over canonical form.
$db->projection[0]['PAYLOAD_JSON']=json_encode(array_reverse(json_decode($db->projection[0]['PAYLOAD_JSON'],true),true),JSON_THROW_ON_ERROR);

verify($first['requires_reconfirmation']===true && $first['idempotency_reused']===false,'requires independent price reconfirmation');
$payload=(string)$db->projection[0]['PAYLOAD_JSON'];
verify(!str_contains($payload,'BENEF:712')&&!str_contains($payload,'secretary')&&!str_contains($payload,'20.00')&&!str_contains($payload,'discapacitat'), 'durable payload contains no identifiable proof/reason/amount');
verify(\Prisma\Sif\Service\SensitiveDiscountProjectionPayload::decodeVerified($payload,$db->projection[0]['PAYLOAD_HASH'],\Prisma\Sif\Service\SensitiveDiscountProjectionPayload::WAITING)['schema']===\Prisma\Sif\Service\SensitiveDiscountProjectionPayload::SCHEMA,'canonical projection hash survives MySQL JSON reordering');
verify(str_contains(implode(' ',$db->sqlLog),'FOR UPDATE'),'locks all SIF rows');
$replay=call($db);
verify($replay['idempotency_reused']===true && $db->writeCount===1,'same request idempotent replay');
rejects(409,fn()=>call($db,proposal($db),'projection:other:001'),'different request cannot claim same evidence');
$changed=proposal($db);$changed['quote_revision']='r2027';
rejects(409,fn()=>call($db,$changed),'same request with different quote rejected');
$changed=proposal($db);$changed['price_applied']=true;
rejects(422,fn()=>call($db,$changed),'browser pretended applied price rejected');
$changed=proposal($db);$changed['private_reason']='sensitive';
rejects(422,fn()=>call($db,$changed),'unknown private payload key rejected');
$changed=proposal($db);$changed['proposal_fingerprint']=str_repeat('0',64);
rejects(409,fn()=>call($db,$changed),'forged proposal fingerprint rejected');
$db=fixtures();rejects(403,fn()=>call($db,null,REQUEST,'operator',service(false)),'case authorization required');
$db=fixtures();rejects(503,fn()=>call($db,null,REQUEST,'operator',service(true,false)),'server quote must be reverified');
$db=fixtures();$original=proposal($db);$db->case['STATUS']='PENDING';
rejects(409,fn()=>call($db,$original),'case must already be manually resolved');
$db=fixtures();$db->operation['UUID_INTENT']='intent';
rejects(409,fn()=>call($db),'existing payment intent blocks');
$db=fixtures();$db->operation['UUID_PAYMENT']='payment';
rejects(409,fn()=>call($db),'existing payment blocks');
$db=fixtures();$db->operation['UUID_FACTURA']='invoice';
rejects(409,fn()=>call($db),'issued invoice blocks');
$db=fixtures();$db->operation['STATUS']='PAID';
rejects(409,fn()=>call($db),'nonpending operation blocks');
$db=fixtures();$db->operation['NET_AMOUNT']='80.01';
rejects(409,fn()=>call($db),'monetary mismatch blocks');
$db=fixtures();$db->review['STATUS']='DONE';
rejects(409,fn()=>call($db),'review already DONE cannot prepare');
$db=fixtures();$db->multipleReviews=true;
rejects(409,fn()=>call($db),'ambiguous review journal blocked');
$db=fixtures();$db->evidence['STORAGE_STATUS']='FAILED';
rejects(409,fn()=>call($db),'evidence not READY blocked');
$db=fixtures();$db->evidence['CONTENT_HASH']=str_repeat('b',64);
rejects(409,fn()=>call($db),'review proof hash mismatch blocked');
$db=fixtures();$db->review['PAYLOAD_HASH']=str_repeat('b',64);
rejects(409,fn()=>call($db),'review payload hash tamper blocked');
$db=fixtures();$db->failedInsert=true;
try {call($db);verify(false,'injected insert failure surfaced');}
catch(RuntimeException $e){verify($e->getMessage()==='FAKE_INSERT_FAILURE','injected insert failure surfaced');}
verify(!$db->inTransaction()&&$db->projection===[]&&$db->writeCount===0,'rollback leaves no projection on failure');
$db=fixtures();$db->returnFalseForSql='INSERT INTO discount_evidence_work';
rejects(503,fn()=>call($db),'silent PDO INSERT false is a technical 503');
verify(!$db->inTransaction()&&$db->projection===[]&&$db->writeCount===0,
    'silent PDO INSERT failure rolls back no durable work');
$db=fixtures();$db->returnFalseForSql='FROM commercial_operation';
rejects(503,fn()=>call($db),'silent PDO SELECT-one execute false is 503, not missing operation');
verify(!$db->inTransaction()&&$db->projection===[],
    'silent PDO SELECT-one failure leaves no work');
$db=fixtures();$db->returnFalseForSql="WORK_KIND='REVIEW'";
rejects(503,fn()=>call($db),'silent PDO SELECT-all execute false is 503, not missing review');
verify(!$db->inTransaction()&&$db->projection===[],
    'silent PDO SELECT-all failure leaves no work');
$db=fixtures();$db->case['STATUS']='REJECTED';$db->case['RESULT_DISCOUNT_AMOUNT']=null;
$rp=['actor'=>'secretary','validation'=>V,'operation'=>O,'subject'=>'BENEF:712','decision'=>'REJECTED','content_hash'=>DIGEST];
$db->review['PAYLOAD_JSON']=json_encode($rp,JSON_THROW_ON_ERROR);
$db->review['PAYLOAD_HASH']=hash('sha256',$db->review['PAYLOAD_JSON']);
$result=call($db);
verify($result['status']==='WAITING_RECONFIRMATION'&&count($db->projection)===1,'rejected AP offer can only be queued, not applied');
$db=fixtures();$db->case['STATUS']='REJECTED';$db->case['RESULT_DISCOUNT_AMOUNT']=null;
$db->review['PAYLOAD_JSON']=json_encode($rp,JSON_THROW_ON_ERROR);
$db->review['PAYLOAD_HASH']=hash('sha256',$db->review['PAYLOAD_JSON']);
$wrong=proposal($db);$wrong['new_discount_type']=8;
rejects(409,fn()=>call($db,$wrong),'rejection cannot authorize original sensitive type');
$db=fixtures();$p=proposal($db);$p['proposed_net']='80.001';
rejects(409,fn()=>call($db,$p),'subcent quote blocked');
try{new SensitiveDiscountProjectionJournal([],static fn()=>true,static fn()=>true);verify(false,'missing policy configuration');}
catch(SifException $e){verify($e->getCode()===503,'missing policy configuration');}
$db=fixtures();$db->active=true;
rejects(409,fn()=>call($db),'caller cannot borrow external transaction');

$db=fixtures();$db->returnFalseBegin=true;
rejects(503,fn()=>call($db),'projection journal rejects BEGIN false');
verify(!$db->inTransaction()&&$db->projection===[],'BEGIN false has no projection mutation');
$db=fixtures();$db->returnFalseCommit=true;
rejects(409,fn()=>call($db),'projection journal rejects COMMIT false');
verify(!$db->inTransaction()&&$db->projection===[],'COMMIT false does not claim pending projection');
$db=fixtures();call($db);$db->returnFalseCommit=true;
rejects(409,fn()=>call($db),'projection journal replay requires COMMIT true');

foreach(['before','after'] as $phase){
    $db=fixtures();$db->commitFailure=$phase;
    rejects(409,fn()=>call($db),'journal COMMIT exception requires same-request reconciliation');
    verify(!$db->active && count($db->projection)===($phase==='after'?1:0),'journal fake models actual durable outcome');
    $db->commitFailure=null;
    $recovered=call($db);
    verify($recovered['idempotency_reused']===($phase==='after')&&count($db->projection)===1,'journal same-request recovery never duplicates work');
}
$db=fixtures();$db->commitFailure='before';$db->rollbackThrows=true;
rejects(409,fn()=>call($db),'failed rollback cannot mask journal commit uncertainty');
echo "UC-020b projection journal: {$passes} PASS / {$fails} FAIL\n";
exit($fails>0?1:0);
