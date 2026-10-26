<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountApprovedAmountBinder;

if (PHP_SAPI !== 'cli') {http_response_code(404);exit(1);}
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Domain/DecimalAmount.php';
require __DIR__.'/../src/Service/SensitiveDiscountApprovedAmountBinder.php';

final class Uc020bAmountPdo extends PDO
{
    public array $op; public array $case; public array $works; public array $evidence;
    public bool $active=false;public bool $failUpdate=false;public bool $duplicateWork=false;
    public bool $returnFalseBegin=false;public bool $returnFalseCommit=false;
    public ?string $returnFalseSql=null;
    public ?string $returnFalsePrepare=null;
    public bool $throwFetch=false,$throwFetchAll=false;
    private array $backup=[];
    public function __construct(){
        $uuid='11111111-1111-4111-8111-111111111111';
        $this->op=['UUID_OPERATION'=>$uuid,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'712','UUID_FACTURA'=>null,'UUID_PAYMENT'=>null,'UUID_INTENT'=>null,
            'GROSS_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00',
            'CURRENCY'=>'EUR','STATUS'=>'PENDING_VALIDATION'];
        $validation='22222222-2222-4222-8222-222222222222';
        $this->case=['UUID_VALIDATION'=>$validation,'UUID_OPERATION'=>$uuid,'SUBJECT_PARTY_KEY'=>'BENEF:712',
            'STATUS'=>'APPROVED','DISCOUNT_TYPE'=>'8','VALIDATED_BY'=>'secretary','VALIDATED_AT'=>'2026-10-16 13:00:00',
            'RULE_VERSION'=>'v1','RESULT_DISCOUNT_AMOUNT'=>null,
            'RULE_SNAPSHOT_JSON'=>json_encode(['kind'=>'SENSITIVE_DOCUMENTARY_PENDING',
                'discount_type'=>'8','rule_version'=>'v1','public_text'=>'Descompte aplicat',
                'request_actor_sha256'=>str_repeat('a',64),'price_applied'=>'NO'],JSON_THROW_ON_ERROR)];
        $review=['actor'=>'secretary','validation'=>$validation,'operation'=>$uuid,
            'subject'=>'BENEF:712','decision'=>'APPROVED',
            'content_hash'=>str_repeat('c',64)];
        $json=json_encode($review,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $evidenceId='33333333-3333-4333-8333-333333333333';
        $this->works=[['WORK_KIND'=>'REVIEW','UUID_VALIDATION'=>$validation,
            'UUID_EVIDENCE'=>$evidenceId,'STATUS'=>'PENDING_PROJECTION',
            'PAYLOAD_JSON'=>$json,'PAYLOAD_HASH'=>hash('sha256',$json)]];
        $this->evidence=['UUID_EVIDENCE'=>$evidenceId,'STORAGE_STATUS'=>'READY',
            'ACCESS_CLASSIFICATION'=>'RESTRICTED','CONTENT_HASH'=>str_repeat('c',64),
            'DELETED_AT'=>null];
    }
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{if($this->returnFalseBegin)return false;$this->backup=[$this->case,$this->works];$this->active=true;return true;}
    public function commit():bool{if($this->returnFalseCommit)return false;$this->active=false;return true;}
    public function rollBack():bool{[$this->case,$this->works]=$this->backup;$this->active=false;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        if (is_string($this->returnFalsePrepare) && str_contains($query,$this->returnFalsePrepare)) return false;
        return new Uc020bAmountStatement($this,$query);
    }
}
final class Uc020bAmountStatement extends PDOStatement
{
    private mixed $row=false;private array $rows=[];private int $affected=0;
    public function __construct(private Uc020bAmountPdo $db, private string $sql){}
    public function execute(?array $params=null):bool{
        if(str_contains($this->sql,'enrollment_payment_flow_lock')){
            $this->rows=str_starts_with(trim($this->sql),'SELECT')?[['SOURCE_ID'=>($params??[])[1]]]:[];return true;
        }
        $params??=[];$this->affected=0;$this->row=false;$this->rows=[];
        if (is_string($this->db->returnFalseSql) && str_contains($this->sql,$this->db->returnFalseSql)) return false;
        if(str_contains($this->sql,'SELECT UUID_OPERATION FROM discount_validation')){
            $this->row=$params[0]===$this->db->case['UUID_VALIDATION']?['UUID_OPERATION'=>$this->db->case['UUID_OPERATION']]:false;
        }elseif(str_contains($this->sql,'FROM commercial_operation WHERE')){
            $this->row=$params[0]===$this->db->op['UUID_OPERATION']?$this->db->op:false;
        }elseif(str_contains($this->sql,'SELECT * FROM discount_validation')){
            $this->row=$params[0]===$this->db->case['UUID_VALIDATION']?$this->db->case:false;
        }elseif(str_contains($this->sql,'FROM discount_evidence_work')){
            $this->rows=$params[0]===$this->db->case['UUID_VALIDATION']?$this->db->works:[];
            if($this->db->duplicateWork)$this->rows[]=$this->rows[0];
        }elseif(str_contains($this->sql,'FROM discount_evidence WHERE')){
            $this->row=$params[0]===$this->db->evidence['UUID_EVIDENCE']?$this->db->evidence:false;
        }elseif(str_contains($this->sql,'UPDATE discount_validation')){
            if($this->db->failUpdate)throw new RuntimeException('FAKE_UPDATE_FAILED');
            if($params[1]===$this->db->case['UUID_VALIDATION'] && $this->db->case['STATUS']==='APPROVED' && $this->db->case['RESULT_DISCOUNT_AMOUNT']===null){
                $this->db->case['RESULT_DISCOUNT_AMOUNT']=$params[0];$this->affected=1;
            }
        }else throw new RuntimeException('Unexpected test SQL '.$this->sql);
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
        if ($this->db->throwFetch) throw new PDOException('UC020B_BINDER_FETCH_FAILED');
        return $this->row;
    }
    public function fetchColumn(int $column=0):mixed{return $this->rows[0]['SOURCE_ID']??false;}
    public function errorCode():?string{return '00000';}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        if(str_contains($this->sql,'SELECT SOURCE_TYPE,SOURCE_ID FROM commercial_operation'))return is_array($this->row)?[$this->row]:[];
        if ($this->db->throwFetchAll) throw new PDOException('UC020B_BINDER_FETCH_ALL_FAILED');
        return $this->rows;
    }
    public function rowCount():int{return $this->affected;}
}
const VALIDATION='22222222-2222-4222-8222-222222222222';
$passed=0;$failed=0;
function ok(bool $check,string $label):void{global $passed,$failed;if($check){++$passed;echo '[PASS] '.$label.PHP_EOL;}else{++$failed;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}}
function code(int $n,callable $fn,string $label):void{try{$fn();ok(false,$label);}catch(SifException $ex){ok($ex->getCode()===$n,$label);}catch(Throwable $e){ok(false,$label.' unexpected '.$e::class);}}
function binder(bool $authorized=true,array $quote=['confirmed'=>true,'gross'=>'100.00','discount'=>'20.00','net'=>'80.00','rule_version'=>'v1']):SensitiveDiscountApprovedAmountBinder{
    return new SensitiveDiscountApprovedAmountBinder(['PENDING_VALIDATION'],static fn($actor,$case,$operation):bool=>$authorized&&$actor==='secretary',
        static fn(PDO $db,array $case,array $operation):array=>$quote);
}
$db=new Uc020bAmountPdo();$service=binder();$result=$service->bind($db,'secretary',VALIDATION);
ok($result['amount']==='20.00'&&$result['idempotency_reused']===false,'authoritative frozen amount stored');
ok($db->case['RESULT_DISCOUNT_AMOUNT']==='20.00'&&!$db->inTransaction(),'transaction committed exact amount');
ok($result['commercial_applied']===false&&$result['payment_enabled']===false,'does not authorize payment or WEB mutation');
$again=$service->bind($db,'secretary',VALIDATION);
ok($again['idempotency_reused']===true&&$db->case['RESULT_DISCOUNT_AMOUNT']==='20.00','identical replay safe');
code(403,fn()=>binder(false)->bind(new Uc020bAmountPdo(),'secretary',VALIDATION),'case authorization required');
$db=new Uc020bAmountPdo();$db->case['STATUS']='PENDING';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'pending evidence resolution blocked');
$db=new Uc020bAmountPdo();$db->case['STATUS']='REJECTED';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'rejected blocked');
$db=new Uc020bAmountPdo();$db->case['VALIDATED_BY']=null;
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'no reviewer blocked');
$db=new Uc020bAmountPdo();$db->op['UUID_FACTURA']='issued';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'invoice already issued blocked');
$db=new Uc020bAmountPdo();$db->op['UUID_INTENT']='pending-payment';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'payment intent blocked');
$db=new Uc020bAmountPdo();$db->op['STATUS']='PAID';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'nonpending operation blocked');
$db=new Uc020bAmountPdo();$db->op['CURRENCY']='USD';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'wrong currency blocked');
$db=new Uc020bAmountPdo();$db->case['RULE_SNAPSHOT_JSON']='{}';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'unbound case rule blocked');
$db=new Uc020bAmountPdo();$rule=json_decode($db->case['RULE_SNAPSHOT_JSON'],true);$rule['public_text']='Personal condition';
$db->case['RULE_SNAPSHOT_JSON']=json_encode($rule);
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'non-generic rule snapshot blocked');

$db=new Uc020bAmountPdo();$db->works=[];
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'no durable review work blocked');
$db=new Uc020bAmountPdo();$db->duplicateWork=true;
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'multiple review versions blocked');
$db=new Uc020bAmountPdo();$db->works[0]['STATUS']='SENDING';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'ambiguous work status blocked');
$db=new Uc020bAmountPdo();$db->works[0]['PAYLOAD_JSON']='{}';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'wrong review binding blocked');
$db=new Uc020bAmountPdo();$db->evidence['CONTENT_HASH']=str_repeat('0',64);
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'changed sealed evidence content blocks amount binding');
ok($db->case['RESULT_DISCOUNT_AMOUNT']===null,'changed evidence has no approved amount');
$db=new Uc020bAmountPdo();$db->evidence['STORAGE_STATUS']='FAILED';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'failed evidence storage blocks amount binding');
$db=new Uc020bAmountPdo();$db->evidence['ACCESS_CLASSIFICATION']='PUBLIC';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'unrestricted evidence blocks documentary binding');
$db=new Uc020bAmountPdo();$db->evidence['DELETED_AT']='2026-10-24 10:00:00';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'deleted evidence cannot back approved amount');
$db=new Uc020bAmountPdo();$db->works[0]['UUID_EVIDENCE']='44444444-4444-4444-8444-444444444444';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'REVIEW linked to another evidence id cannot bind amount');
$db=new Uc020bAmountPdo();$db->returnFalseSql='FROM discount_evidence WHERE';
code(503,fn()=>binder()->bind($db,'secretary',VALIDATION),'unavailable evidence SELECT is technical 503');
$db=new Uc020bAmountPdo();$db->works[0]['UUID_VALIDATION']='11111111-1111-4111-8111-111111111111';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'REVIEW validation id mismatch blocks binding');
$db=new Uc020bAmountPdo();$db->works[0]['PAYLOAD_HASH']=str_repeat('0',64);
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'tampered REVIEW hash never binds commercial amount');
ok($db->case['RESULT_DISCOUNT_AMOUNT']===null,'tampered REVIEW does not mutate amount');
$db=new Uc020bAmountPdo();$db->works[0]['PAYLOAD_HASH']='invalid';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'noncanonical REVIEW hash rejected');
$db=new Uc020bAmountPdo();$review=json_decode($db->works[0]['PAYLOAD_JSON'],true);
$review['actor']='another-reviewer';
$db->works[0]['PAYLOAD_JSON']=json_encode($review,JSON_THROW_ON_ERROR);
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'different REVIEW actor cannot inherit approval');
$db=new Uc020bAmountPdo();$review=json_decode($db->works[0]['PAYLOAD_JSON'],true);
$review['content_hash']=str_repeat('d',64);
$db->works[0]['PAYLOAD_JSON']=json_encode($review,JSON_THROW_ON_ERROR);
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'replaced documentary evidence hash cannot inherit approval');
$db=new Uc020bAmountPdo();$review=json_decode($db->works[0]['PAYLOAD_JSON'],true);
$review['content_hash']='not-a-digest';
$db->works[0]['PAYLOAD_JSON']=json_encode($review,JSON_THROW_ON_ERROR);
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'invalid evidence digest rejected even with review row');
$db=new Uc020bAmountPdo();$review=json_decode($db->works[0]['PAYLOAD_JSON'],true);
$review['content_hash']=str_repeat('d',64);
$json=json_encode($review,JSON_THROW_ON_ERROR);
$db->works[0]['PAYLOAD_JSON']=$json;$db->works[0]['PAYLOAD_HASH']=hash('sha256',$json);
$db->case['VALIDATED_BY']='other-secretary';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'re-signed REVIEW from different actor cannot bind prior approval');
code(503,fn()=>binder(true,['confirmed'=>false,'gross'=>'100.00','discount'=>'20.00','net'=>'80.00','rule_version'=>'v1'])->bind(new Uc020bAmountPdo(),'secretary',VALIDATION),'unconfirmed quote blocked');
code(503,fn()=>binder(true,['confirmed'=>true,'gross'=>'100.00','discount'=>'20.00','net'=>'80.00','rule_version'=>'other'])->bind(new Uc020bAmountPdo(),'secretary',VALIDATION),'version drift blocked');
code(409,fn()=>binder(true,['confirmed'=>true,'gross'=>'100.00','discount'=>'19.00','net'=>'81.00','rule_version'=>'v1'])->bind(new Uc020bAmountPdo(),'secretary',VALIDATION),'changed price blocked');
code(409,fn()=>binder(true,['confirmed'=>true,'gross'=>'100.00','discount'=>'20.001','net'=>'79.999','rule_version'=>'v1'])->bind(new Uc020bAmountPdo(),'secretary',VALIDATION),'fractional cents blocked');
$db=new Uc020bAmountPdo();$db->case['RESULT_DISCOUNT_AMOUNT']='15.00';
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'previous different amount blocked');
$db=new Uc020bAmountPdo();$db->returnFalsePrepare='SELECT UUID_OPERATION';
code(503,fn()=>binder()->bind($db,'secretary',VALIDATION),'binder SELECT prepare false is technical outage');
$db=new Uc020bAmountPdo();$db->returnFalseSql='SELECT UUID_OPERATION';
code(503,fn()=>binder()->bind($db,'secretary',VALIDATION),'binder parent SELECT execute false is 503');
$db=new Uc020bAmountPdo();$db->returnFalseSql='FROM commercial_operation';
code(503,fn()=>binder()->bind($db,'secretary',VALIDATION),'binder locked operation SELECT false is 503');
ok($db->case['RESULT_DISCOUNT_AMOUNT']===null&&!$db->inTransaction(),'binder locked SELECT failure leaves no amount');
$db=new Uc020bAmountPdo();$db->returnFalseSql='FROM discount_evidence_work';
code(503,fn()=>binder()->bind($db,'secretary',VALIDATION),'binder REVIEW SELECT execute false is 503');
$db=new Uc020bAmountPdo();$db->returnFalseSql='UPDATE discount_validation';
code(503,fn()=>binder()->bind($db,'secretary',VALIDATION),'binder UPDATE execute false is 503 not concurrent conflict');
ok(!$db->inTransaction()&&$db->case['RESULT_DISCOUNT_AMOUNT']===null,'binder false UPDATE rolls back and never stores amount');
$db=new Uc020bAmountPdo();$db->throwFetch=true;
code(503,fn()=>binder()->bind($db,'secretary',VALIDATION),'binder FETCH exception is technical 503');
$db=new Uc020bAmountPdo();$db->throwFetchAll=true;
code(503,fn()=>binder()->bind($db,'secretary',VALIDATION),'binder fetchAll exception is technical 503');
$db=new Uc020bAmountPdo();$db->failUpdate=true;
try{binder()->bind($db,'secretary',VALIDATION);ok(false,'injected failure surfaces');}catch(RuntimeException $e){ok($e->getMessage()==='FAKE_UPDATE_FAILED','injected failure surfaces');}
ok(!$db->inTransaction()&&$db->case['RESULT_DISCOUNT_AMOUNT']===null,'update failure rolls back');
code(422,fn()=>binder()->bind(new Uc020bAmountPdo(),'secretary','bad-id'),'malformed ID blocked');
try { new SensitiveDiscountApprovedAmountBinder([],static fn()=>true,static fn()=>[]);ok(false,'missing status policy'); }
catch(SifException $e) {ok($e->getCode()===503,'missing status policy');}


$db=new Uc020bAmountPdo();$db->returnFalseBegin=true;
code(503,fn()=>binder()->bind($db,'secretary',VALIDATION),'approved binder refuses BEGIN false');
ok(!$db->inTransaction()&&$db->case['RESULT_DISCOUNT_AMOUNT']===null,'BEGIN false never records amount');
$db=new Uc020bAmountPdo();$db->returnFalseCommit=true;
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'approved binder refuses COMMIT false');
ok(!$db->inTransaction()&&$db->case['RESULT_DISCOUNT_AMOUNT']===null,'COMMIT false rolls back tentative amount');
$db=new Uc020bAmountPdo();binder()->bind($db,'secretary',VALIDATION);$db->returnFalseCommit=true;
code(409,fn()=>binder()->bind($db,'secretary',VALIDATION),'approved binder replay requires COMMIT true');

echo 'UC020b approved amount: '.$passed.' PASS / '.$failed.' FAIL'.PHP_EOL;
exit($failed?1:0);
