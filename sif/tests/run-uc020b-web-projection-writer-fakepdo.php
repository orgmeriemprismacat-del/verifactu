<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountProjectionPayload;
use Prisma\Sif\Service\SensitiveDiscountWebProjectionWriter;
use Prisma\Sif\Service\SensitiveDiscountWebReceipt;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Domain/DecimalAmount.php';
require __DIR__ . '/../src/Service/SensitiveDiscountProjectionPayload.php';
require __DIR__ . '/../src/Service/SensitiveDiscountWebReceipt.php';
require __DIR__ . '/../src/Service/SensitiveDiscountWebProjectionWriter.php';

const UC_OP='11111111-1111-4111-8111-111111111111';
const UC_CASE='22222222-2222-4222-8222-222222222222';
const UC_EVIDENCE='33333333-3333-4333-8333-333333333333';
const UC_REQUEST='uc020b:request:20261016:abcd';
const UC_ACTOR='secretaria';
const UC_PROPOSAL_HASH='cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc';
const UC_CONFIRM='bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
const UC_PROOF='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

final class Uc020bWriterFakePdo extends PDO
{
    public array $effects=[];
    public bool $active=false;
    public array $data=[];
    public array $queries=[];
    public int $writes=0;
    public int $commits=0;
    public int $rollbacks=0;
    public bool $failUpdate=false;
    public bool $failReceiptInsert=false;
    public bool $returnFalseUpdate=false;
    public bool $returnFalseReceiptInsert=false;
    public bool $returnFalseMetadata=false;
    public bool $returnFalseRead=false;
    public bool $throwFetch=false;
    public bool $throwFetchAll=false;
    public bool $failCommit=false;
    public bool $failCommitSif=false;
    public bool $returnFalseBegin=false;
    public bool $returnFalseCommit=false;
    private array $backup=[];
    public function __construct(public string $side) {}
    public function inTransaction():bool { return $this->active; }
    public function beginTransaction():bool {if($this->active)throw new RuntimeException('Nested fake TX');if($this->returnFalseBegin)return false;$this->backup=unserialize(serialize($this->data));$this->active=true;return true;}
    public function commit():bool {
        if(!$this->active)throw new RuntimeException('Commit without transaction');
        if($this->failCommit){$this->active=false;throw new RuntimeException('WEB_COMMIT_AMBIGUOUS');}
        if($this->failCommitSif){$this->active=false;throw new RuntimeException('SIF_COMMIT_FAILED');}
        if($this->returnFalseCommit){return false;}
        ++$this->commits;$this->active=false;return true;
    }
    public function rollBack():bool {if(!$this->active)throw new RuntimeException('Rollback without TX');$this->data=$this->backup;++$this->rollbacks;$this->active=false;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;
        return new Uc020bWriterFakeStatement($this,$query);
    }
}
final class Uc020bWriterFakeStatement extends PDOStatement
{
    private mixed $one=false;
    private array $rows=[];
    private int $affected=0;
    public function __construct(private Uc020bWriterFakePdo $db,private string $sql){}
    public function execute(?array $params=null):bool
    {
        if(str_contains($this->sql,'enrollment_payment_flow_lock')){
            $this->rows=str_starts_with(trim($this->sql),'SELECT')?[['SOURCE_ID'=>($params??[])[1]]]:[];return true;
        }
        $p=$params??[];$s=$this->sql;$d=&$this->db->data;
        $this->rows=[];$this->one=false;$this->affected=0;
        if(str_starts_with($s,'SELECT 1 FROM ')){
            return true;
        } elseif(str_contains($s,'FROM information_schema.TABLES')){
            if($this->db->returnFalseMetadata)return false;
            $this->rows=$d['engines'];
        } elseif(str_contains($s,'FROM commercial_operation')) {
            if($this->db->returnFalseRead)return false;
            $this->one=($p[0]??null)===UC_OP?$d['operation']:false;
        } elseif(str_contains($s,'FROM discount_validation')) {
            $this->one=($p[0]??null)===UC_CASE?$d['case']:false;
        } elseif(str_contains($s,"WORK_KIND='REVIEW'")) {
            $this->rows=($p[0]??null)===UC_CASE?[$d['review']]:[];
        } elseif(str_contains($s,"WORK_KIND='PRICE_PROJECTION'")) {
            $this->one=($p[0]??null)===UC_REQUEST?$d['projection']:false;
        } elseif(str_contains($s,'FROM discount_evidence WHERE')) {
            $this->rows=($p[0]??null)===UC_CASE?$d['evidence']:[];
        } elseif(str_contains($s,'FROM inscripcions')) {
            $this->rows=($p[0]??null)===712?[$d['web']]:[];
        } elseif(str_contains($s,'FROM uc020b_web_projection_receipt')) {
            $this->rows=($p[0]??null)===712&&$d['receipt']!==null?[$d['receipt']]:[];
        } elseif(str_contains($s,'SELECT UTC_TIMESTAMP() AS utc_now')) {
            $this->one=['utc_now'=>'2026-10-16 14:42:00'];
        } elseif(str_contains($s,'UPDATE inscripcions SET')) {
            ++$this->db->writes;
            if($this->db->failUpdate)throw new RuntimeException('FAKE_WEB_CAS_FAILURE');
            if($this->db->returnFalseUpdate){$this->affected=1;return false;}
            if(!$this->db->active)throw new RuntimeException('WEB_UPDATE_OUTSIDE_TRANSACTION');
            if((int)$d['web']['ID']===$p[3]&&(int)$d['web']['TIPUS_DESC']===(int)$p[4]
                &&(int)$d['web']['VALID_DESC']===0
                &&(string)$d['web']['A_PAGAR']===$p[5]
                &&$d['web']['CURS']===$p[6]&&$d['web']['MES']===$p[7]) {
                $d['web']['TIPUS_DESC']=$p[0];$d['web']['VALID_DESC']=$p[1];$d['web']['A_PAGAR']=$p[2];
                $this->affected=1;
            }
        } elseif(str_contains($s,'INSERT INTO uc020b_web_projection_receipt')) {
            ++$this->db->writes;
            if($this->db->failReceiptInsert)throw new RuntimeException('FAKE_WEB_RECEIPT_FAILURE');
            if($this->db->returnFalseReceiptInsert){$this->affected=1;return false;}
            if(!$this->db->active||$d['receipt']!==null)throw new RuntimeException('INVALID_WEB_RECEIPT_INSERT');
            $keys=['ID_INSC','UUID_VALIDATION','UUID_OPERATION','REQUEST_ID','DECISION_CODE',
                'PROPOSAL_SHA256','CONFIRMATION_SHA256','QUOTE_REVISION','OLD_NET','NEW_NET',
                'VALID_DESC','TIPUS_DESC','RECORDED_AT_UTC','RECEIPT_SHA256'];
            $d['receipt']=array_combine($keys,$p);
            $this->affected=1;
        } else throw new RuntimeException('UNEXPECTED_SQL: '.$s);
        return true;
    }
    public function errorCode():?string{return '00000';}
    public function fetchColumn(int $column=0):mixed{
        if(str_contains($this->sql,'enrollment_payment_flow_lock'))return $this->rows[0]['SOURCE_ID']??false;
        foreach($this->db->effects as $table=>$value)if(str_contains($this->sql,'FROM '.$table.' '))return $value;
        return false;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
        if ($this->db->throwFetch) throw new PDOException('UC020B_WRITER_FETCH_FAILED');
        return $this->one;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        if(str_contains($this->sql,'SELECT SOURCE_TYPE,SOURCE_ID FROM commercial_operation'))return is_array($this->one)?[$this->one]:[];
        if ($this->db->throwFetchAll) throw new PDOException('UC020B_WRITER_FETCH_ALL_FAILED');
        return $this->rows;
    }
    public function rowCount():int{return $this->affected;}
}
function specimen(string $decision='APPROVED'):array
{
    $sif=new Uc020bWriterFakePdo('SIF');$web=new Uc020bWriterFakePdo('WEB');
    $review=[
        'actor'=>'reviewer','validation'=>UC_CASE,'operation'=>UC_OP,'subject'=>'BENEF:712',
        'decision'=>$decision,'content_hash'=>UC_PROOF,
    ];
    $reviewJson=json_encode($review,JSON_THROW_ON_ERROR);
    $reviewHash=hash('sha256',$reviewJson);
    $pending=SensitiveDiscountProjectionPayload::pending(UC_PROPOSAL_HASH,$reviewHash,UC_ACTOR);
    $ready=SensitiveDiscountProjectionPayload::confirmed($pending,UC_CONFIRM,new DateTimeImmutable('2026-10-16T14:30:00+00:00'));
    $packed=SensitiveDiscountProjectionPayload::encode($ready,SensitiveDiscountProjectionPayload::READY);
    $sif->data=[
        'operation'=>['UUID_OPERATION'=>UC_OP,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'712',
            'PRODUCT_CODE'=>'CF01','PRODUCT_EDITION'=>'OCT2026',
            'STATUS'=>'PENDING_VALIDATION','CURRENCY'=>'EUR',
            'GROSS_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00',
            'UUID_INTENT'=>null,'UUID_PAYMENT'=>null,'UUID_FACTURA'=>null],
        'case'=>['UUID_VALIDATION'=>UC_CASE,'UUID_OPERATION'=>UC_OP,'SUBJECT_PARTY_KEY'=>'BENEF:712',
            'STATUS'=>$decision,'DISCOUNT_TYPE'=>'8','VALIDATED_BY'=>'reviewer',
            'RESULT_DISCOUNT_AMOUNT'=>$decision==='APPROVED'?'20.00':null],
        'review'=>['UUID_VALIDATION'=>UC_CASE,'UUID_EVIDENCE'=>UC_EVIDENCE,
            'STATUS'=>'PENDING_PROJECTION','PAYLOAD_JSON'=>$reviewJson,'PAYLOAD_HASH'=>$reviewHash],
        'projection'=>['REQUEST_ID'=>UC_REQUEST,'UUID_VALIDATION'=>UC_CASE,'UUID_EVIDENCE'=>UC_EVIDENCE,
            'ACTOR_ID'=>UC_ACTOR,'STATUS'=>SensitiveDiscountProjectionPayload::READY,
            'PAYLOAD_JSON'=>$packed['json'],'PAYLOAD_HASH'=>$packed['hash']],
        'evidence'=>[['UUID_EVIDENCE'=>UC_EVIDENCE,'CONTENT_HASH'=>UC_PROOF,
            'STORAGE_STATUS'=>'READY','ACCESS_CLASSIFICATION'=>'RESTRICTED','DELETED_AT'=>null]],
    ];
    $web->data=[
        'engines'=>[['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB'],['TABLE_NAME'=>'uc020b_web_projection_receipt','ENGINE'=>'InnoDB']],
        'web'=>['IDPAG'=>0,'PAGAMENT'=>'0.00','ID'=>712,'TIPUS_DESC'=>8,'VALID_DESC'=>0,'A_PAGAR'=>'80.00','CURS'=>'CF01','MES'=>'OCT2026'],
        'receipt'=>null,
    ];
    $proposal=[
        'uuid_validation'=>UC_CASE,'uuid_operation'=>UC_OP,'id_insc'=>712,'decision'=>$decision,
        'expected_valid_desc'=>$decision==='APPROVED'?1:2,
        'new_discount_type'=>$decision==='APPROVED'?8:1,
        'proposed_net'=>$decision==='APPROVED'?'80.00':'90.00',
        'quote_revision'=>'r2026','proposal_fingerprint'=>UC_PROPOSAL_HASH,
        'needs_reconfirmation'=>true,'price_applied'=>false,'payment_enabled'=>false,
    ];
    return [$sif,$web,$proposal];
}
function sut(bool $authorized=true,bool $fence=true,bool $fresh=true):SensitiveDiscountWebProjectionWriter
{
    return new SensitiveDiscountWebProjectionWriter(['PENDING_VALIDATION'],
        static fn(string $actor,array $case,array $op,array $proposal):bool=>$authorized&&$actor===UC_ACTOR,
        static fn(PDO $db,array $case,array $op,array $proposal):bool=>$fresh,
        static fn(PDO $sif,PDO $web,array $case,array $op):bool=>$fence
    );
}
$pass=0;$fail=0;
function check(bool $yes,string $name):void{global $pass,$fail;if($yes){++$pass;echo "[PASS] $name\n";}else{++$fail;fwrite(STDERR,"[FAIL] $name\n");}}
function fails(int $status,callable $callback,string $name):void{
    try{$callback();check(false,$name);}catch(SifException $error){check($error->getCode()===$status,$name);}
    catch(Throwable $error){check(false,$name.' got '.get_class($error).': '.$error->getMessage());}
}

[$sif,$web,$proposal]=specimen();$result=sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal);
check($result['status']==='WEB_APPLIED_AWAITING_SIF'&&!$result['idempotency_reused'],'WEB CAS completed but NOT SIF final');
check($result['payment_enabled']===false&&$result['web_applied']===true,'payment always gated');
check(($result['request_id']??null)===UC_REQUEST,'WEB result bound to exact durable request');
check($web->data['web']['VALID_DESC']===1&&$web->data['web']['TIPUS_DESC']===8&&$web->data['web']['A_PAGAR']==='80.00','WEB approved changes only validation');
check($web->commits===1&&$sif->commits===1&&$web->writes===2,'CAS and receipt in one WEB transaction');
check($result['receipt']['committed']===true&&$result['receipt']['proposal_sha256']===UC_PROPOSAL_HASH,'receipt returned from verified durable WEB row');
check(!str_contains(json_encode($web->data['receipt'],JSON_THROW_ON_ERROR),'BENEF:712'),'WEB receipt does not contain sensitive subject');
$again=sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal);
check($again['idempotency_reused']===true&&$again['receipt']['receipt_sha256']===$result['receipt']['receipt_sha256'],'exact replay returns same receipt');
check(($again['request_id']??null)===UC_REQUEST,'WEB replay preserves original request binding');
check($web->writes===2,'replay does not write WEB');
$changed=$proposal;$changed['proposed_net']='79.00';
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$changed),'mismatched replay price denied');
$web->data['receipt']['RECEIPT_SHA256']=str_repeat('f',64);
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'tampered receipt hash rejected');
[$sif,$web,$proposal]=specimen('REJECTED');
$r=sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal);
check($r['receipt']['valid_desc']===2&&$r['receipt']['discount_type']===1&&$r['receipt']['net']==='90.00','rejected case gets AP offer only after confirmed writer');
check($web->data['web']['VALID_DESC']===2&&$web->data['web']['A_PAGAR']==='90.00','WEB rejected outcome explicit');
[$sif,$web,$proposal]=specimen();
fails(403,fn()=>sut(false)->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'case permission absent');
check($web->writes===0,'permission denial no WEB update');
[$sif,$web,$proposal]=specimen();
fails(503,fn()=>sut(true,false)->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'unproven payment fence denied');
check($web->writes===0,'unproven fence never opens WEB writer');
[$sif,$web,$proposal]=specimen();
fails(503,fn()=>sut(true,true,false)->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'stale quote denied');
[$sif,$web,$proposal]=specimen();$web->data['engines'][1]['ENGINE']='MyISAM';
fails(503,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'nontransactional receipt table denied');
[$sif,$web,$proposal]=specimen();$sif->data['operation']['UUID_PAYMENT']='payment';
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'existing payment blocked');
[$sif,$web,$proposal]=specimen();$sif->data['case']['STATUS']='PENDING';
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'unresolved case blocked');
[$sif,$web,$proposal]=specimen();$sif->data['review']['STATUS']='DONE';
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'premature review DONE blocks first projection');
[$sif,$web,$proposal]=specimen();$sif->data['evidence'][0]['STORAGE_STATUS']='FAILED';
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'evidence not READY cannot project');
[$sif,$web,$proposal]=specimen();$sif->data['evidence'][0]['CONTENT_HASH']=str_repeat('f',64);
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'evidence hash differs from review');
[$sif,$web,$proposal]=specimen();$sif->data['evidence'][]=$sif->data['evidence'][0];
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'evidence version ambiguous');
[$sif,$web,$proposal]=specimen();$web->data['web']['VALID_DESC']=1;
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'WEB already updated without receipt blocked');
[$sif,$web,$proposal]=specimen();$web->data['web']['A_PAGAR']='79.99';
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'WEB current amount drift blocked');
[$sif,$web,$proposal]=specimen();$web->failUpdate=true;
try{sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal);check(false,'update failure surfaces');}catch(RuntimeException $e){check($e->getMessage()==='FAKE_WEB_CAS_FAILURE','update failure surfaces');}
check(!$web->inTransaction()&&$web->data['receipt']===null&&$web->data['web']['VALID_DESC']===0,'WEB update failure rolls back');
[$sif,$web,$proposal]=specimen();$web->failReceiptInsert=true;
try{sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal);check(false,'receipt failure surfaces');}catch(RuntimeException $e){check($e->getMessage()==='FAKE_WEB_RECEIPT_FAILURE','receipt failure surfaces');}
check($web->data['receipt']===null&&$web->data['web']['VALID_DESC']===0&&$web->rollbacks===1,'failed receipt insert also rolls back WEB CAS');
[$sif,$web,$proposal]=specimen();$sif->throwFetch=true;
fails(503,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'SIF projection row fetch error denied before WEB mutation');
check($web->writes===0,'SIF row fetch error has no WEB CAS');
[$sif,$web,$proposal]=specimen();$web->throwFetchAll=true;
fails(503,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'WEB metadata fetchAll error denied before WEB mutation');
check($web->writes===0,'WEB metadata error has no CAS');
[$sif,$web,$proposal]=specimen();$web->returnFalseMetadata=true;
fails(503,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'metadata SELECT execute(false) fails closed');
check($web->writes===0,'metadata execute(false) cannot mutate WEB');
[$sif,$web,$proposal]=specimen();$sif->returnFalseRead=true;
fails(503,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'SIF operation SELECT execute(false) fails closed');
check($web->writes===0,'SIF read execute(false) blocks WEB mutation');
[$sif,$web,$proposal]=specimen();$web->returnFalseUpdate=true;
fails(503,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'WEB CAS execute(false) fails even with fake stale rowCount 1');
check($web->rollbacks===1 && $web->data['web']['VALID_DESC']===0 && $web->data['receipt']===null,'failed CAS never commits');
[$sif,$web,$proposal]=specimen();$web->returnFalseReceiptInsert=true;
fails(503,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'receipt INSERT execute(false) fails even with fake stale rowCount 1');
check($web->rollbacks===1 && $web->data['web']['VALID_DESC']===0 && $web->data['receipt']===null,'failed receipt SQL rolls back WEB CAS');
[$sif,$web,$proposal]=specimen();$web->failCommit=true;
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'ambiguous WEB commit requires reconciliation');
[$sif,$web,$proposal]=specimen();$sif->returnFalseBegin=true;
fails(503,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'SIF BEGIN false blocks before any WEB write');
check($web->writes===0,'failed SIF BEGIN has no WEB mutation');
[$sif,$web,$proposal]=specimen();$web->returnFalseBegin=true;
fails(503,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'WEB BEGIN false blocks CAS and receipt');
check($web->writes===0&&!$sif->inTransaction(),'failed WEB BEGIN leaves no open SIF transaction');
[$sif,$web,$proposal]=specimen();$web->returnFalseCommit=true;
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'WEB COMMIT false requires durable receipt reconciliation');
check(!$sif->inTransaction()&&!$web->inTransaction(),'WEB COMMIT false never returns success');
[$sif,$web,$proposal]=specimen();$sif->returnFalseCommit=true;
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'SIF COMMIT false after WEB requires reconciliation');
check($web->data['receipt']!==null,'SIF COMMIT false preserves committed WEB receipt');

[$sif,$web,$proposal]=specimen();$sif->failCommitSif=true;
fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'SIF commit failure after WEB commit requires review');
check($web->data['receipt']!==null,'SIF failure does not falsely delete committed WEB receipt');
[$sif,$web,$proposal]=specimen();$proposal['payment_enabled']=true;
fails(422,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'proposal claims payment enabled rejected');
[$sif,$web,$proposal]=specimen();$proposal['subject_diagnosis']='private';
fails(422,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'private data in proposal rejected');
try{new SensitiveDiscountWebProjectionWriter([],static fn()=>true,static fn()=>true,static fn()=>true);check(false,'empty status policy');}
catch(SifException $e){check($e->getCode()===503,'empty status policy');}

// Receipt canonicalization: MySQL DECIMAL text vs formatted values.
[$sif,$web,$proposal]=specimen();$r=sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal);
$raw=$web->data['receipt'];$raw['OLD_NET']='80.0';$raw['NEW_NET']='80';
check(SensitiveDiscountWebReceipt::fromPersisted($raw)['receipt_sha256']===$r['receipt']['receipt_sha256'],'receipt normalizes MySQL numeric decimal values');
$raw['TIPUS_DESC']=1;
fails(422,fn()=>SensitiveDiscountWebReceipt::fromPersisted($raw),'approved receipt cannot become generic AP');
$raw=$web->data['receipt'];$raw['REQUEST_ID']='wrong';
fails(422,fn()=>SensitiveDiscountWebReceipt::fromPersisted($raw),'receipt malformed request rejected');
$raw=$web->data['receipt'];$raw['RECORDED_AT_UTC']='2026-02-31 03:14:15';
fails(422,fn()=>SensitiveDiscountWebReceipt::fromPersisted($raw),'impossible timestamp rejected');
$raw=$web->data['receipt'];$raw['PROPOSAL_SHA256']=str_repeat('f',64);
fails(409,fn()=>SensitiveDiscountWebReceipt::fromPersisted($raw),'receipt checksum tampering denied');


foreach(['redsys_payment_intent','enrollment_fund_movement','fact_rels'] as $table){
    [$sif,$web,$proposal]=specimen();$sif->effects[$table]=1;
    fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'ledger effect blocks WEB CAS despite permissive hooks');
    check($web->writes===0,'economic conflict attempts no WEB update or receipt');
}
foreach(['1.00','-1.00',null] as $paid){
    [$sif,$web,$proposal]=specimen();$web->data['web']['PAGAMENT']=$paid;
    fails(409,fn()=>sut()->apply($sif,$web,UC_ACTOR,UC_REQUEST,$proposal),'paid or unknown WEB row blocks CAS');
    check($web->writes===0,'invalid payment state never mutates WEB');
}

printf("UC020b WEB projection: %d PASS / %d FAIL\n",$pass,$fail);
exit($fail===0?0:1);
