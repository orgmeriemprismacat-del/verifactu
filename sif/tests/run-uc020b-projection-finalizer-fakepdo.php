<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountProjectionFinalizer;
use Prisma\Sif\Service\SensitiveDiscountProjectionPayload as P;
use Prisma\Sif\Service\SensitiveDiscountPublicLineFactory;

if (PHP_SAPI !== 'cli') {http_response_code(404);exit(1);}
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Domain/DecimalAmount.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionPayload.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionFinalizer.php';
require __DIR__.'/../src/Service/SensitiveDiscountPublicLineFactory.php';

const V = '22222222-2222-4222-8222-222222222222';
const O = '11111111-1111-4111-8111-111111111111';
const E = '33333333-3333-4333-8333-333333333333';
const REVIEW_HASH = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const CONSENT_HASH = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
const WEB_RECEIPT_HASH = 'cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc';
const PROPOSAL_HASH = 'dddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddd';
const REQUEST = 'projection:test:0001';

final class FinalizerSifPdo extends PDO
{
    public array $effects=[];
    public array $operation;
    public array $case;
    public array $review;
    public array $projection;
    public bool $active=false;
    public bool $failWork=false;
    public bool $failReview=false;
    public bool $extraReview=false;
    public bool $returnFalseBegin=false;
    public bool $returnFalseCommit=false;
    public ?string $commitFailure=null;
    public bool $returnFalseRead=false;
    public bool $throwOnFetch=false;
    public bool $throwOnFetchAll=false;
    public bool $returnFalseWorkExecute=false;
    public bool $returnFalseReviewExecute=false;
    public int $updates=0;
    private array $snap=[];
    public function __construct()
    {
        $this->operation=[
            'UUID_OPERATION'=>O,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'712','STATUS'=>'PENDING_VALIDATION',
            'CURRENCY'=>'EUR','PRODUCT_CODE'=>'CF01','PRODUCT_EDITION'=>'OCT2026',
            'GROSS_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00',
            'UUID_INTENT'=>null,'UUID_PAYMENT'=>null,'UUID_FACTURA'=>null,
        ];
        $this->case=[
            'UUID_VALIDATION'=>V,'UUID_OPERATION'=>O,'SUBJECT_PARTY_KEY'=>'BENEF:712',
            'DISCOUNT_TYPE'=>'8','STATUS'=>'APPROVED','VALIDATED_BY'=>'secretary',
            'VALIDATED_AT'=>'2026-10-16 13:00:00','RULE_VERSION'=>'v1',
            'RESULT_DISCOUNT_AMOUNT'=>'20.00',
            'RULE_SNAPSHOT_JSON'=>json_encode([
                'kind'=>'SENSITIVE_DOCUMENTARY_PENDING','discount_type'=>'8',
                'rule_version'=>'v1','public_text'=>'Descompte aplicat','price_applied'=>'NO',
            ],JSON_THROW_ON_ERROR),
        ];
        $proof=['actor'=>'secretary','validation'=>V,'operation'=>O,'subject'=>'BENEF:712',
            'decision'=>'APPROVED','content_hash'=>str_repeat('a',64)];
        $raw=json_encode($proof,JSON_THROW_ON_ERROR);
        $this->review=['REQUEST_ID'=>'review:test:1','WORK_KIND'=>'REVIEW','UUID_EVIDENCE'=>E,
            'UUID_VALIDATION'=>V,'STATUS'=>'PENDING_PROJECTION','PAYLOAD_JSON'=>$raw,
            'PAYLOAD_HASH'=>hash('sha256',$raw)];
        $payload=P::pending(PROPOSAL_HASH,$this->review['PAYLOAD_HASH'],'operator');
        $ready=P::confirmed($payload,CONSENT_HASH,new DateTimeImmutable('2026-10-16T12:00:00Z'));
        $encoded=P::encode($ready,P::READY);
        $this->projection=['REQUEST_ID'=>REQUEST,'WORK_KIND'=>'PRICE_PROJECTION',
            'UUID_VALIDATION'=>V,'UUID_EVIDENCE'=>E,'ACTOR_ID'=>'operator',
            'STATUS'=>P::READY,'PAYLOAD_HASH'=>$encoded['hash'],'PAYLOAD_JSON'=>$encoded['json']];
    }
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{
        if($this->active)throw new RuntimeException('Nested SIF transaction');
        if($this->returnFalseBegin)return false;
        $this->snap=[$this->case,$this->review,$this->projection];$this->active=true;return true;
    }
    public function commit():bool{
        if($this->commitFailure==='before')throw new PDOException('SYNTHETIC_COMMIT_BEFORE');
        if($this->returnFalseCommit)return false;
        $this->active=false;
        if($this->commitFailure==='after')throw new PDOException('SYNTHETIC_COMMIT_AFTER');
        return true;
    }
    public function rollBack():bool{[$this->case,$this->review,$this->projection]=$this->snap;$this->active=false;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new FinalizerSifStmt($this,$query);}
}
final class FinalizerSifStmt extends PDOStatement
{
    private mixed $row=false;private array $rows=[];private int $affected=0;
    public function __construct(private FinalizerSifPdo $db,private string $sql){}
    public function execute(?array $params=null):bool
    {
        if(str_contains($this->sql,'enrollment_payment_flow_lock')){
            $this->rows=str_starts_with(trim($this->sql),'SELECT')?[['SOURCE_ID'=>($params??[])[1]]]:[];return true;
        }
        $p=$params??[];
        if(str_starts_with($this->sql,'SELECT 1 FROM '))return true;$this->row=false;$this->rows=[];$this->affected=0;
        if($this->db->returnFalseRead && str_contains($this->sql,'FROM '))return false;
        if(str_contains($this->sql,'UPDATE discount_evidence_work')&&str_contains($this->sql,"WORK_KIND='PRICE_PROJECTION'")) {
            if($this->db->failWork)throw new RuntimeException('FAKE_PROJECTION_UPDATE_FAILURE');
            if($this->db->returnFalseWorkExecute){$this->affected=1;return false;}
            if($p[2]===$this->db->projection['REQUEST_ID'] && $this->db->projection['STATUS']===P::READY && $p[3]===$this->db->projection['PAYLOAD_HASH']){
                $this->db->projection['STATUS']=P::DONE;
                $this->db->projection['PAYLOAD_JSON']=$p[0];$this->db->projection['PAYLOAD_HASH']=$p[1];
                $this->db->updates++;$this->affected=1;
            }
        }elseif(str_contains($this->sql,'UPDATE discount_evidence_work')&&str_contains($this->sql,"WORK_KIND='REVIEW'")) {
            if($this->db->failReview)throw new RuntimeException('FAKE_REVIEW_UPDATE_FAILURE');
            if($this->db->returnFalseReviewExecute){$this->affected=1;return false;}
            if($p[0]===V && $this->db->review['STATUS']==='PENDING_PROJECTION' && $p[1]===$this->db->review['PAYLOAD_HASH']){
                $this->db->review['STATUS']='DONE';$this->db->updates++;$this->affected=1;
            }
        }elseif(str_contains($this->sql,'FROM discount_evidence_work')&&str_contains($this->sql,"WORK_KIND='REVIEW'")) {
            $this->rows=$p[0]===V?[$this->db->review]:[];
            if($this->db->extraReview)$this->rows[]=$this->db->review;
        }elseif(str_contains($this->sql,'FROM discount_evidence_work')&&str_contains($this->sql,'WHERE REQUEST_ID=?')) {
            $this->row=$p[0]===REQUEST?$this->db->projection:false;
        }elseif(str_contains($this->sql,'FROM discount_validation')&&str_contains($this->sql,'WHERE UUID_VALIDATION=?')) {
            $this->row=$p[0]===V?$this->db->case:false;
        }elseif(str_contains($this->sql,'FROM commercial_operation')&&str_contains($this->sql,'WHERE UUID_OPERATION=?')) {
            $this->row=$p[0]===O?$this->db->operation:false;
        }else throw new RuntimeException('Unsupported test SQL '.$this->sql);
        return true;
    }
    public function errorCode():?string{return '00000';}
    public function fetchColumn(int $column=0):mixed{
        if(str_contains($this->sql,'enrollment_payment_flow_lock'))return $this->rows[0]['SOURCE_ID']??false;
        foreach($this->db->effects as $table=>$value)if(str_contains($this->sql,'FROM '.$table.' '))return $value;
        return false;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
        if ($this->db->throwOnFetch) throw new PDOException('SYNTHETIC_PDO_FETCH');
        return $this->row;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        if(str_contains($this->sql,'SELECT SOURCE_TYPE,SOURCE_ID FROM commercial_operation'))return is_array($this->row)?[$this->row]:[];
        if ($this->db->throwOnFetchAll) throw new PDOException('SYNTHETIC_PDO_FETCH_ALL');
        return $this->rows;
    }
    public function rowCount():int{return $this->affected;}
}
final class FinalizerWebPdo extends PDO
{
    public array $receipt;
    public bool $active=false;
    public int $writes=0;
    public function __construct(){
        $this->receipt=[
            'committed'=>true,'discount_type'=>8,'id_insc'=>712,'net'=>'80.00',
            'proposal_sha256'=>PROPOSAL_HASH,'receipt_sha256'=>WEB_RECEIPT_HASH,
            'recorded_at_utc'=>'2026-10-16 13:00:00','uuid_operation'=>O,
            'uuid_validation'=>V,'valid_desc'=>1,
        ];
    }
    public function inTransaction():bool{return $this->active;}
}

function finalizer(bool $auth=true,bool $fence=true,bool $quote=true,bool $receipt=true):SensitiveDiscountProjectionFinalizer
{
    return new SensitiveDiscountProjectionFinalizer(
        ['PENDING_VALIDATION'],
        static fn($actor,$case,$op):bool=>$auth&&$actor==='operator',
        static fn(PDO $sif,PDO $web,$case,$op):bool=>$fence,
        static function(PDO $web,array $case,array $op,array $stored)use($receipt):array{
            if(!$receipt)throw SifException::conflict('WEB receipt unavailable');
            return $web->receipt;
        },
        static fn(PDO $db,array $case,array $op):array=>$quote ? [
            'uuid_validation'=>V,'uuid_operation'=>O,'decision'=>'APPROVED',
            'proposal_fingerprint'=>PROPOSAL_HASH,'new_discount_type'=>8,
            'expected_valid_desc'=>1,'proposed_net'=>'80.00',
            'payment_enabled'=>false,'price_applied'=>false,
        ] : []
    );
}
$passed=0;$failed=0;
function check(bool $value,string $name):void{global $passed,$failed;if($value){++$passed;echo '[PASS] '.$name.PHP_EOL;}else{++$failed;fwrite(STDERR,'[FAIL] '.$name.PHP_EOL);}}
function rejects(int $code,callable $fn,string $name):void{try{$fn();check(false,$name);}catch(SifException $e){check($e->getCode()===$code,$name);}catch(Throwable $e){check(false,$name.' unexpected '.$e::class.' '.$e->getMessage());}}
function finalize(FinalizerSifPdo $sif,FinalizerWebPdo $web,?SensitiveDiscountProjectionFinalizer $service=null):array{
    return ($service??finalizer())->finalize($sif,$web,'operator',REQUEST);
}
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();
$done=finalize($sif,$web);
check($done['status']==='DONE'&&$done['web_applied']===true&&!$done['payment_enabled'],'SIF finalization returns no payment grant');
check(($done['request_id']??null)===REQUEST,'DONE result identifies the exact committed request');
check($sif->review['STATUS']==='DONE'&&$sif->projection['STATUS']==='DONE','both SIF journal entries complete atomically');
check($sif->updates===2&&!$sif->inTransaction()&&$web->writes===0,'two SIF updates; zero WEB writes');
$payload=P::decodeVerified($sif->projection['PAYLOAD_JSON'],$sif->projection['PAYLOAD_HASH'],P::DONE);
check($payload['web_receipt_sha256']===WEB_RECEIPT_HASH,'only verified receipt digest persisted');
check($payload['web_receipt_at_utc']==='2026-10-16 13:00:00','receipt timestamp retained in UTC');
$component=(new SensitiveDiscountPublicLineFactory())->fromApprovedSnapshot($sif->case,$sif->operation,$sif->review,$sif->projection);
check($component['text']==='Descompte aplicat'&&$component['amount']==='20.00','finalized receipt can release neutral line');
$replay=finalize($sif,$web);
check($replay['idempotency_reused']===true&&$sif->updates===2,'identical replay without duplicate SIF update');
check(($replay['request_id']??null)===REQUEST,'DONE replay preserves request binding');
$web->receipt['receipt_sha256']=str_repeat('f',64);
rejects(409,fn()=>finalize($sif,$web),'different WEB receipt after DONE requires review');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();
rejects(503,fn()=>finalize($sif,$web,finalizer(true,false)),'fence must cover all payment writers');
check($sif->updates===0,'missing payment fence has no writes');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();
rejects(403,fn()=>finalize($sif,$web,finalizer(false)),'case-specific actor authority required');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();
rejects(409,fn()=>finalize($sif,$web,finalizer(true,true,false)),'fresh quote must match original project');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();
rejects(409,fn()=>finalize($sif,$web,finalizer(true,true,true,false)),'absent durable WEB receipt blocks');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$web->receipt['net']='80.01';
rejects(409,fn()=>finalize($sif,$web),'WEB price mismatch blocks');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$web->receipt['committed']=false;
rejects(409,fn()=>finalize($sif,$web),'uncommitted WEB status not accepted');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$web->receipt['valid_desc']=0;
rejects(409,fn()=>finalize($sif,$web),'missing WEB validation does not finalize');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$web->receipt['discount_type']=7;
rejects(409,fn()=>finalize($sif,$web),'wrong discount category invalid');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->operation['UUID_FACTURA']='already';
rejects(409,fn()=>finalize($sif,$web),'issued invoice cannot finalize new price');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->operation['STATUS']='PAID';
rejects(409,fn()=>finalize($sif,$web),'nonpending commercial operation blocked');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->projection['STATUS']='WAITING_RECONFIRMATION';
rejects(409,fn()=>finalize($sif,$web),'unsigned offer cannot bypass reconfirmation');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->review['STATUS']='DONE';
rejects(409,fn()=>finalize($sif,$web),'review DONE before ready projection is inconsistent');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->extraReview=true;
rejects(409,fn()=>finalize($sif,$web),'two review versions cannot finalize');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->projection['PAYLOAD_HASH']=str_repeat('f',64);
rejects(409,fn()=>finalize($sif,$web),'tampered prepared projection rejected');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->failWork=true;
try{finalize($sif,$web);check(false,'work update failure surfaces');}catch(RuntimeException $e){check($e->getMessage()==='FAKE_PROJECTION_UPDATE_FAILURE','work update failure surfaces');}
check(!$sif->inTransaction()&&$sif->review['STATUS']==='PENDING_PROJECTION'&&$sif->projection['STATUS']==='READY_FOR_WEB','first SIF write failure rolled back');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->failReview=true;
try{finalize($sif,$web);check(false,'review update failure surfaces');}catch(RuntimeException $e){check($e->getMessage()==='FAKE_REVIEW_UPDATE_FAILURE','review update failure surfaces');}
check(!$sif->inTransaction()&&$sif->review['STATUS']==='PENDING_PROJECTION'&&$sif->projection['STATUS']==='READY_FOR_WEB','second SIF write failure rolls back both');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->returnFalseRead=true;
rejects(503,fn()=>finalize($sif,$web),'SIF SELECT execute(false) fails closed');
check($sif->updates===0&&!$sif->inTransaction(),'failed SIF read cannot mutate journals');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->throwOnFetch=true;
rejects(503,fn()=>finalize($sif,$web),'SIF fetch PDOException is normalized to technical 503');
check($sif->updates===0&&!$sif->inTransaction(),'fetch PDOException has no durable effect');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->throwOnFetchAll=true;
rejects(503,fn()=>finalize($sif,$web),'SIF fetchAll PDOException is normalized to technical 503');
check($sif->updates===0&&!$sif->inTransaction(),'fetchAll PDOException has no durable effect');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->returnFalseWorkExecute=true;
rejects(503,fn()=>finalize($sif,$web),'projection UPDATE execute(false) denied despite stale rowCount');
check($sif->review['STATUS']==='PENDING_PROJECTION'&&$sif->projection['STATUS']==='READY_FOR_WEB','false projection UPDATE rolls back SIF transaction');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->returnFalseReviewExecute=true;
rejects(503,fn()=>finalize($sif,$web),'review UPDATE execute(false) denied despite stale rowCount');
check($sif->review['STATUS']==='PENDING_PROJECTION'&&$sif->projection['STATUS']==='READY_FOR_WEB','false review UPDATE rolls back both SIF transitions');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$web->active=true;
rejects(409,fn()=>finalize($sif,$web),'external WEB transaction is never borrowed');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->returnFalseBegin=true;
rejects(503,fn()=>finalize($sif,$web),'SIF finalization BEGIN false cannot run without lock');
check($sif->updates===0,'false BEGIN cannot update either SIF journal');
$sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->returnFalseCommit=true;
rejects(409,fn()=>finalize($sif,$web),'SIF finalization COMMIT false cannot report DONE');
check($sif->review['STATUS']==='PENDING_PROJECTION'&&$sif->projection['STATUS']==='READY_FOR_WEB','false COMMIT rolls back both SIF updates');

try{new SensitiveDiscountProjectionFinalizer([],static fn()=>true,static fn()=>true,static fn()=>[],static fn()=>[]);check(false,'empty policy denied');}catch(SifException $e){check($e->getCode()===503,'empty policy denied');}

foreach(['before','after'] as $phase){
    $sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->commitFailure=$phase;
    rejects(409,fn()=>finalize($sif,$web),'finalizer COMMIT exception cannot claim DONE');
    check(!$sif->active&&$sif->projection['STATUS']===($phase==='after'?'DONE':'READY_FOR_WEB'),'finalizer durable outcome retained or rolled back');
    $sif->commitFailure=null;
    $again=finalize($sif,$web);
    check($again['idempotency_reused']===($phase==='after')&&$sif->review['STATUS']==='DONE','finalizer recovery reuses exact committed outcome');
}


foreach(['redsys_payment_intent','enrollment_fund_movement','fact_rels'] as $table){
    $sif=new FinalizerSifPdo();$web=new FinalizerWebPdo();$sif->effects[$table]=1;
    rejects(409,fn()=>finalize($sif,$web),'ledger effect blocks DONE despite permissive fence hook');
    check($sif->updates===0&&$sif->review['STATUS']==='PENDING_PROJECTION','economic conflict never marks either work DONE');
}
echo "UC020b projection finalizer: {$passed} PASS / {$failed} FAIL\n";
exit($failed?1:0);
