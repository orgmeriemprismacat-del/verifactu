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
require __DIR__ . '/../src/Service/SensitiveDiscountProjectionReconfirmation.php';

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
    public function commit(): bool { ++$this->commitIndex; if ($this->returnFalseCommit || $this->returnFalseOnCommitNumber===$this->commitIndex) return false; $this->active=false; return true; }
    public function rollBack(): bool { $this->projection=$this->snapshot; $this->active=false; return true; }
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
            return false; // PDO with ERRMODE_SILENT: technical failure, not CAS conflict.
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
    public function errorCode():?string{return '00000';}
    public function fetchColumn(int $column=0):mixed{return $this->all[0]['SOURCE_ID']??false;}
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

$passed=0;$failed=0;
function check(bool $condition,string $message):void
{
    global $passed,$failed;
    if($condition){++$passed;echo '[PASS] '.$message.PHP_EOL;}
    else{++$failed;fwrite(STDERR,'[FAIL] '.$message.PHP_EOL);}
}
function rejection(int $code,callable $callback,string $name):void
{
    try{$callback();check(false,$name);}
    catch(SifException $error){check($error->getCode()===$code,$name);}
    catch(Throwable $error){check(false,$name.' unexpected '.$error::class.' '.$error->getMessage());}
}
function confirmation(bool $authorized=true,bool $fresh=true):\Prisma\Sif\Service\SensitiveDiscountProjectionReconfirmation
{
    return new \Prisma\Sif\Service\SensitiveDiscountProjectionReconfirmation(
        service(),
        static fn(string $actor,string $requestId,array $proposal,string $proof):bool=>
            $authorized && $actor==='operator' && $requestId===REQUEST
                && str_starts_with($proof,'signed-confirmation-'),
        static fn(PDO $db,array $case,array $operation,array $proposal):bool=>$fresh
    );
}
function ack(Uc020bJournalFakePdo $db,?array $proposal=null,
    string $proof='signed-confirmation-idempotent-20261016',
    ?\Prisma\Sif\Service\SensitiveDiscountProjectionReconfirmation $service=null,
    string $key=REQUEST):array
{
    $service??=confirmation();
    return $service->acknowledge($db,'operator',$key,$proposal??proposal($db),
        $proof,new DateTimeImmutable('2026-10-16T13:30:00+02:00'));
}

$db=fixtures();$p=proposal($db);
rejection(409,fn()=>ack($db,$p),'confirmation never creates the missing projection journal');
// Contract regression: an approved provider must receive the immutable
// business request ID, not only a mutable quote or the HMAC transport nonce.
$seenRequestId=null;
$boundConsent=new \Prisma\Sif\Service\SensitiveDiscountProjectionReconfirmation(
    service(),
    static function(string $actor,string $requestId,array $proposal,string $proof)
        use (&$seenRequestId):bool {
        $seenRequestId=$requestId;
        return $actor==='operator' && $requestId===REQUEST
            && $proposal['uuid_validation']===V
            && str_starts_with($proof,'signed-confirmation-');
    },
    static fn(PDO $db,array $case,array $operation,array $proposal):bool=>true
);
$db=fixtures();call($db);
$bound=ack($db,null,'signed-confirmation-bound-to-business-request',$boundConsent);
check($bound['status']==='READY_FOR_WEB' && $seenRequestId===REQUEST,
    'consent provider receives and verifies exact stable business request ID');
$db=fixtures();$p=proposal($db);
rejection(409,fn()=>ack($db,$p),'confirmation never creates the missing projection journal');
check($db->projection===[]&&!$db->inTransaction(),'missing work leaves no mutation');
call($db,$p);
$db->projection[0]['PAYLOAD_JSON']=json_encode(array_reverse(json_decode($db->projection[0]['PAYLOAD_JSON'],true),true),JSON_THROW_ON_ERROR);
$result=ack($db,$p);
check($result['status']==='READY_FOR_WEB' && $result['web_applied']===false,'signed confirmation stays staged for WEB');
check($result['payment_enabled']===false&&!$result['idempotency_reused'],'staged state cannot enable payment');
check($db->projection[0]['STATUS']==='READY_FOR_WEB' && !$db->inTransaction(),'atomic SIF state transition persisted');
$stored=json_decode($db->projection[0]['PAYLOAD_JSON'],true);
check($stored['confirmation_sha256']===hash('sha256','signed-confirmation-idempotent-20261016'),'confirmation hash persisted without bearer');
check($stored['confirmation_at_utc']==='2026-10-16 11:30:00','confirmation clock normalized to UTC');
check(!str_contains($db->projection[0]['PAYLOAD_JSON'],'signed-confirmation-idempotent'),'opaque consent token never stored');
$db->projection[0]['PAYLOAD_JSON']=json_encode(array_reverse(json_decode($db->projection[0]['PAYLOAD_JSON'],true),true),JSON_THROW_ON_ERROR);
$again=ack($db,$p);
check($again['idempotency_reused']===true && $db->writeCount===2,'replay does not duplicate SIF transition');
rejection(409,fn()=>ack($db,$p,'signed-confirmation-different-valid-token'),'changed signed consent is conflict');
rejection(403,fn()=>ack($db,$p,'malformed-or-unsigned'),'invalid proof denied before DB change');
$db=fixtures();call($db);$before=$db->projection;$bad=proposal($db);$bad['proposed_net']='90.00';
rejection(409,fn()=>ack($db,$bad),'drifting quoted amount not reconfirmed');
check($db->projection===$before,'changed quote does not mutate pending work');
$db=fixtures();call($db);$db->review['STATUS']='DONE';
rejection(409,fn()=>ack($db),'completed review without WEB state is not replayable');
$db=fixtures();call($db);$db->operation['UUID_PAYMENT']='already-paid';
rejection(409,fn()=>ack($db),'new payment blocks stale confirmation');
$db=fixtures();call($db);$db->failedUpdate=true;
try{ack($db);check(false,'injected update failure surfaces');}
catch(RuntimeException $e){check($e->getMessage()==='FAKE_UPDATE_FAILURE','injected update failure surfaces');}
check(!$db->inTransaction() && $db->projection[0]['STATUS']==='WAITING_RECONFIRMATION','SQL failure rolls back confirmation atomically');
$db=fixtures();call($db);$db->returnFalseForSql='UPDATE discount_evidence_work';
rejection(503,fn()=>ack($db),'PDO execute false on confirmation UPDATE is 503, not 409');
check(!$db->inTransaction() && $db->projection[0]['STATUS']==='WAITING_RECONFIRMATION',
    'PDO false on confirmation UPDATE rolls back without durable READY');
$db=fixtures();call($db);$db->case['RULE_VERSION']='r2';
rejection(409,fn()=>ack($db),'newly changed rule does not confirm stale quote');
$db=fixtures();call($db);$db->evidence['STORAGE_STATUS']='FAILED';
rejection(409,fn()=>ack($db),'lost protected evidence blocks confirmation');
$db=fixtures();call($db);$db->review['PAYLOAD_HASH']=str_repeat('c',64);
rejection(409,fn()=>ack($db),'tampered REVIEW prevents confirmation');
$db=fixtures();call($db);$db->failedUpdate=false;
rejection(503,fn()=>ack($db,null,'signed-confirmation-good',confirmation(true,false)),'latest pricing must still verify under lock');
$db=fixtures();call($db);
rejection(403,fn()=>ack($db,null,'signed-confirmation-good',confirmation(false)),'current consent proof is mandatory');
$db=fixtures();call($db);
rejection(422,fn()=>ack($db,null,'tiny'),'short proof rejected');
$db=fixtures();call($db);
rejection(409,fn()=>ack($db,null,'signed-confirmation-good',null,'different-projection-request'),'request id must be bound to existing journal');
$db=fixtures();call($db);$db->active=true;
rejection(409,fn()=>ack($db),'open foreign transaction refused');

$db=fixtures();call($db);$db->returnFalseOnBeginNumber=$db->beginIndex+2;
rejection(503,fn()=>ack($db),'reconfirmation refuses BEGIN false after journal replay');
check(!$db->inTransaction()&&$db->projection[0]['STATUS']==='WAITING_RECONFIRMATION','reconfirmation BEGIN false preserves staged state');
$db=fixtures();call($db);$db->returnFalseOnCommitNumber=$db->commitIndex+2;
rejection(409,fn()=>ack($db),'reconfirmation refuses COMMIT false after journal replay');
check(!$db->inTransaction()&&$db->projection[0]['STATUS']==='WAITING_RECONFIRMATION','reconfirmation COMMIT false rolls back READY transition');

echo "UC-020b projection reconfirmation: {$passed} PASS / {$failed} FAIL\n";
exit($failed>0?1:0);
