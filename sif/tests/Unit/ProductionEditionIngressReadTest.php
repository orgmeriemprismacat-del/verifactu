<?php
declare(strict_types=1);
// Synthetic PDO fixtures: no real DB, payment, mail, or flag changes.
require_once dirname(__DIR__,2).'/src/autoload.php';
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Repo;
use Prisma\Sif\Service\CourseCancellationIngressFence as Fence;
use Prisma\Sif\Service\CourseIntentDiagnosticReason as Reason;
$count=0;
function ck(bool $ok):void {global $count;if(!$ok)throw new RuntimeException('check '.($count+1));++$count;}
function deny(callable $fn,string $message):void {try{$fn();}catch(Throwable $e){ck($e->getMessage()===$message);return;}throw new RuntimeException('expected rejection');}
class IngressStmt extends PDOStatement {
    public function __construct(private mixed $value,private bool $ok=true){}
    public function execute(?array $params=null):bool{return $this->ok;}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->value;}
}
class IngressPDO extends PDO {
    public int $ledgerReads=0;public int $releases=0;
    public function __construct(public string $schema='factures',public bool $locked=true,public array $roots=[],public bool $active=false,public bool $readOk=true){}
    public function inTransaction():bool{return $this->active;}
    public function getAttribute(int $attr):mixed{return PDO::ERRMODE_EXCEPTION;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if($query!=='SELECT DATABASE()')throw new LogicException('unexpected query');
        return new IngressStmt($this->schema);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if(str_starts_with($query,'SELECT IS_USED_LOCK'))return new IngressStmt($this->locked?1:0);
        if(str_starts_with($query,'SELECT GET_LOCK'))return new IngressStmt($this->locked?1:0);
        if(str_starts_with($query,'SELECT RELEASE_LOCK')){++$this->releases;return new IngressStmt(1);}
        if(str_contains($query,'PRODUCT_EDITION=?')){++$this->ledgerReads;return new IngressStmt($this->roots,$this->readOk);}
        if(str_contains($query,'CORRELATION_ID=?'))return new IngressStmt([]);
        throw new LogicException('unexpected SQL');
    }
}
putenv('SIF_ENV=production');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED=1');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=1');
putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');
$repo=new Repo();$edition='2027:01:QA';
$valid=new IngressPDO();
$repo->assertIngressAvailable($valid,$edition);ck($valid->ledgerReads===1);
ck(Fence::withEditions($valid,[$edition],static fn()=>'native-owner')==='native-owner');
ck($valid->ledgerReads===2&&$valid->releases===1);
foreach ([new IngressPDO('sif_dev'), new IngressPDO('factures',true,[],true)] as $bad){
    deny(fn()=>$repo->assertIngressAvailable($bad,$edition),'CUR010 ingress authority unavailable');ck($bad->ledgerReads===0);
}
$bad=new IngressPDO('factures',false);
deny(fn()=>$repo->assertIngressAvailable($bad,$edition),'CUR010 ingress lock not owned');ck($bad->ledgerReads===0);
$bad=new IngressPDO('factures',true,[],false,false);
deny(fn()=>$repo->assertIngressAvailable($bad,$edition),'CUR010 ingress ledger lookup unavailable');
deny(fn()=>Fence::withEditions($bad,[$edition],static fn()=>throw new LogicException('unsafe owner call')),'CUR010 edition ledger cannot be verified');

$m=['operation_id'=>str_repeat('a',32),'event_uuid'=>'12345678-1234-1234-1234-123456789abc','actor'=>'qa','edition_id'=>$edition,'year'=>'2027','month'=>'01','course_code'=>'QA','previous_state'=>'ACTIU','target_state'=>'ANUL·LAT','reason'=>'CURS ANUL·LAT','children'=>[]];
$m['digest']=hash('sha256',json_encode($m,JSON_THROW_ON_ERROR));
$row=['ACTION'=>'CUR010_CANCEL_PREPARE','RESULT'=>'PREPARED','PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>'QA','PRODUCT_EDITION'=>$edition,'UUID_EDITION_EVENT'=>$m['event_uuid'],'CORRELATION_ID'=>$m['operation_id'],'ACTOR_ID'=>'qa','STATUS_BEFORE'=>'ACTIU','STATUS_AFTER'=>'ACTIU','SNAPSHOT_AFTER_HASH'=>$m['digest'],'SNAPSHOT_BEFORE_HASH'=>str_repeat('b',64),'AFFECTED_OPERATION_COUNT'=>0,'METADATA_JSON'=>Repo::metadata($m)];
$pending=new IngressPDO('factures',true,[$row]);
deny(fn()=>$repo->assertIngressAvailable($pending,$edition),'CUR010 edition cancellation pending');
deny(fn()=>Fence::withEditions($pending,[$edition],static fn()=>throw new LogicException('unsafe owner call')),'CUR010 edition cancellation pending; reconcile original request');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=0');
deny(fn()=>$repo->assertIngressAvailable($valid,$edition),'CUR010 ingress authority unavailable');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=1');
putenv('SIF_AEAT_ENABLED=1');deny(fn()=>$repo->assertIngressAvailable($valid,$edition),'CUR010 ingress authority unavailable');
putenv('SIF_AEAT_ENABLED=0');
putenv('SIF_ENV=development');$dev=new IngressPDO('sif_dev');$repo->assertIngressAvailable($dev,$edition);ck($dev->ledgerReads===1);
putenv('SIF_ENV=preproduction');deny(fn()=>$repo->assertIngressAvailable(new IngressPDO('sif_pre'),$edition),'CUR010 ingress authority unavailable');
ck(Reason::fromMessage('CUR010 edition ledger cannot be verified')==='EDITION_LEDGER_UNVERIFIABLE');
ck(Reason::fromMessage('arbitrary untrusted detail')==='SIF_BUSINESS_REJECTION');
echo "PASS $count production edition read assertions\n";
