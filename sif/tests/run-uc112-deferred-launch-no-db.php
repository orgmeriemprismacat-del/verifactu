<?php
declare(strict_types=1);
require __DIR__.'/../src/Service/ExpiredRedsysRecoveryProof.php';
require __DIR__.'/../src/Service/RedsysDeferredLaunchCustody.php';
use Prisma\Sif\Service\RedsysDeferredLaunchCustody as Launch;
$n=0;
function ok(bool $v,string $why):void {global $n;if(!$v)throw new RuntimeException('FAIL '.$why);++$n;}
function refused(callable $fn,string $why):void {try{$fn();}catch(Throwable){ok(true,$why);return;}throw new RuntimeException('FAIL accepted '.$why);}
$now=time();$cap=str_repeat('a',64);
function intent(string $source,int $expiry):array {return ['UUID_INTENT'=>'00000000-0000-4000-8000-000000000001','DS_ORDER'=>'0000Test0001','SOURCE_TYPE'=>$source,'SOURCE_ID'=>'1','IDPAG'=>$source==='REGAL'?null:1,'EXPECTED_AMOUNT'=>'60.00','CURRENCY'=>'EUR','TERMINAL'=>'1','EXPIRES_AT'=>gmdate('Y-m-d H:i:s',$expiry),'SNAPSHOT_JSON'=>'{"test":true}','STATUS'=>'PENDING'];}
function journal(array $i,string $cap):array{return ['UUID_INTENT'=>$i['UUID_INTENT'],'DS_ORDER'=>$i['DS_ORDER'],'PROTOCOL_VERSION'=>1,'STATE'=>'RESERVED','TERMS_SHA256'=>Launch::fingerprint($i),'CAPABILITY_SHA256'=>hash('sha256',$cap),'EXPOSED_AT'=>null,'RETIRED_AT'=>null];}
foreach(Launch::SOURCES as $source){
    $i=intent($source,$now+60);$j=journal($i,$cap);
    Launch::assertReserved($i,$j,false,$now);ok(true,$source.' release candidate');Launch::assertCapability($j,$cap);ok(true,'capability');
    refused(fn()=>Launch::assertReserved($i,null,false,$now),'historical unknown');
    refused(fn()=>Launch::assertReserved($i,$j,true,$now),'not expired');
    refused(fn()=>Launch::assertReserved($i,$j,false,$now+60),'expires exactly');
    Launch::assertReserved($i,$j,true,$now+60);ok(true,'expired reserved candidate');
    foreach(['STATE'=>'EXPOSED','EXPOSED_AT'=>gmdate('Y-m-d H:i:s'),'DS_ORDER'=>'0000test0001','PROTOCOL_VERSION'=>2,'TERMS_SHA256'=>str_repeat('f',64)] as $field=>$value){$bad=$j;$bad[$field]=$value;refused(fn()=>Launch::assertReserved($i,$bad,true,$now+60),'journal '.$field);}
    foreach(['STATUS'=>'CANCELLED','EXPECTED_AMOUNT'=>'61.00','TERMINAL'=>'001','SNAPSHOT_JSON'=>'{}','SOURCE_ID'=>'2'] as $field=>$value){$bad=$i;$bad[$field]=$value;refused(fn()=>Launch::assertReserved($bad,$j,true,$now+60),'intent '.$field);}
    refused(fn()=>Launch::assertCapability($j,str_repeat('b',64)),'wrong capability');
}
class StubStatement extends PDOStatement {
    function __construct(private array $rows,private int $count=1){}
    function execute(?array $params=null):bool{return true;}
    function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[0]??false;}
    function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    function errorCode():?string{return '00000';}
    function rowCount():int{return $this->count;}
}
class StubDb extends PDO {
    public array $sql=[];public bool $tx=true;public bool $lock=true;public ?string $conflict=null;public int $affected=1;
    function __construct(public array $intent,public ?array $journal){}
    function inTransaction():bool{return $this->tx;}
    function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->sql[]=$query;
        if(str_starts_with($query,'SELECT IS_USED_LOCK'))return new StubStatement([[$this->lock?5:null,5]]);
        if(str_starts_with($query,'SELECT * FROM redsys_payment_intent'))return new StubStatement([$this->intent]);
        if(str_starts_with($query,'SELECT * FROM redsys_deferred_launch_custody'))return new StubStatement($this->journal===null?[]:[$this->journal]);
        if(str_starts_with($query,'SELECT 1 FROM '))return new StubStatement($this->conflict!==null&&str_contains($query,'FROM '.$this->conflict.' ')?[[1]]:[]);
        if(str_starts_with($query,'UPDATE redsys_deferred_launch_custody'))return new StubStatement([],$this->affected);
        throw new RuntimeException('unexpected SQL');
    }
}
$svc=new Launch();$i=intent('CURS',$now+60);$j=journal($i,$cap);$db=new StubDb($i,$j);
$svc->markExposed($db,$i['UUID_INTENT'],$i['DS_ORDER'],$cap);ok(str_starts_with(end($db->sql),'UPDATE redsys_deferred_launch_custody'),'exposure journal before caller commit');
$db->tx=false;refused(fn()=>$svc->markExposed($db,$i['UUID_INTENT'],$i['DS_ORDER'],$cap),'no transaction');$db->tx=true;
$db->lock=false;refused(fn()=>$svc->markExposed($db,$i['UUID_INTENT'],$i['DS_ORDER'],$cap),'no order lock');$db->lock=true;
$db->affected=0;refused(fn()=>$svc->markExposed($db,$i['UUID_INTENT'],$i['DS_ORDER'],$cap),'lost transition');$db->affected=1;
$i=intent('CURS',$now-60);$j=journal($i,$cap);$db=new StubDb($i,$j);$svc->assertUnexposedCandidate($db,$i['UUID_INTENT'],$i['DS_ORDER']);
foreach($db->sql as $sql)ok(str_starts_with($sql,'SELECT'),'candidate read only');
foreach(['redsys_notifications','redsys_signed_callback_evidence','payment_transaction','redsys_callback_queue','payment_external_receipt_claim','course_payment_fiscal_link','redsys_verified_intent_retirement','redsys_payment_intent_revocation'] as $table){$db->conflict=$table;refused(fn()=>$svc->assertUnexposedCandidate($db,$i['UUID_INTENT'],$i['DS_ORDER']),'custody '.$table);}
$db->conflict=null;$db->journal=null;refused(fn()=>$svc->assertUnexposedCandidate($db,$i['UUID_INTENT'],$i['DS_ORDER']),'no backfill from absence');
ok(!(new ReflectionMethod(Launch::class,'recordInserted'))->isPublic(),'no historic adoption API');
$i=intent('REGAL',$now-60);$j=journal($i,$cap);$db=new StubDb($i,$j);
refused(fn()=>$svc->retireWithOwner($db,$i['UUID_INTENT'],$i['DS_ORDER'],static fn()=>null),'owner must cancel');
$svc->retireWithOwner($db,$i['UUID_INTENT'],$i['DS_ORDER'],function()use($db){$db->intent['STATUS']='CANCELLED';});
ok(str_contains(end($db->sql),"STATE='RETIRED_UNEXPOSED'"),'atomic owner marker');
$db->journal['STATE']='RETIRED_UNEXPOSED';$db->journal['RETIRED_AT']=gmdate('Y-m-d H:i:s');
$svc->assertRetiredUnexposed($db,$i['UUID_INTENT'],$i['DS_ORDER']);ok(true,'renewal recheck');
$db->conflict='redsys_notifications';refused(fn()=>$svc->assertRetiredUnexposed($db,$i['UUID_INTENT'],$i['DS_ORDER']),'late callback blocks renewal');
$db->conflict=null;$db->journal['EXPOSED_AT']=gmdate('Y-m-d H:i:s');refused(fn()=>$svc->assertRetiredUnexposed($db,$i['UUID_INTENT'],$i['DS_ORDER']),'exposed retirement impossible');
echo 'PASS '.$n.' offline checks'.PHP_EOL;
