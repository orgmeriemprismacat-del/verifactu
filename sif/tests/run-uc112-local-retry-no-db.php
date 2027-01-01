<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
putenv('SIF_ENV=development');
use Prisma\Sif\Service\RedsysLocalCheckoutRetry as Retry;
use Prisma\Sif\Service\RedsysRetryDuplicateReceipt as Duplicate;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Exception\SifException;
$n=0;function ok(bool $yes,string $why):void{global $n;if(!$yes)throw new RuntimeException('FAIL '.$why);++$n;}function rejects(callable $f,string $why):void{try{$f();}catch(SifException $e){ok(true,$why);return;}throw new RuntimeException('accepted '.$why);}
final class RetryStatement extends PDOStatement {
    private array $rows=[];private int $count=0;
    function __construct(private RetryDb $db,private string $sql){}
    function execute(?array $params=null):bool{[$this->rows,$this->count]=$this->db->queryStub($this->sql,$params??[]);return true;}
    function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    function fetchColumn(int $column=0):mixed{return $this->rows===[]?false:array_values($this->rows[0])[$column];}
    function errorCode():?string{return '00000';}function rowCount():int{return $this->count;}
}
final class RetryDb extends PDO {
    public array $sql=[];public array $writes=[];public array $candidate=[];public string $evidence='';public bool $txn=true;
    function __construct(public array $intent,public array $owner){}
    function inTransaction():bool{return $this->txn;}
    function prepare(string $q,array $options=[]):PDOStatement|false{$this->sql[]=$q;return new RetryStatement($this,$q);}
    function queryStub(string $q,array $args):array{
        if(str_starts_with($q,'UPDATE ')){$this->writes[]=[$q,$args];return [[],1];}
        if(str_contains($q,'RETRY_RESPONSE'))return [$this->candidate,0];
        if(str_starts_with($q,'SELECT * FROM redsys_payment_intent'))return [[$this->intent],0];
        if(str_starts_with($q,'SELECT * FROM commercial_operation'))return [[$this->owner],0];
        if(str_starts_with($q,'SELECT i.* FROM redsys_payment_intent'))return [[],0];
        if($this->evidence!==''&&str_contains($q,$this->evidence))return [[['FOUND'=>1]],0];
        return [[],0];
    }
}
$uid='01234567-0000-4000-8000-012345678901';$op='01234567-0000-4000-8000-012345678902';
$intent=['UUID_INTENT'=>$uid,'DS_ORDER'=>'999900000001','IDPAG'=>42,'SOURCE_ID'=>'21','SOURCE_TYPE'=>'CURS','STATUS'=>'PENDING','EXPIRES_AT'=>'2026-01-01 02:00:00','EXPECTED_AMOUNT'=>'15.00','CURRENCY'=>'EUR','TERMINAL'=>'1','SNAPSHOT_JSON'=>json_encode(['operation'=>['uuid'=>$op],'payment'=>['paid_before'=>'0.00']])];
$owner=['UUID_OPERATION'=>$op,'UUID_INTENT'=>$uid,'STATUS'=>'INTENT_CREATED','UUID_FACTURA'=>null,'UUID_PAYMENT'=>null,'SOURCE_TYPE'=>'CURS_PAYMENT'];
foreach(['CURS'=>'CURS_PAYMENT','USOC_ALUMNE'=>'USOC_ALUMNE','PACK'=>'PACK_PAYMENT','GRUP'=>'GRUP_INVOICE','REGAL'=>'REGAL'] as $type=>$ownerType){
    $i=array_replace($intent,['SOURCE_TYPE'=>$type,'IDPAG'=>$type==='REGAL'?null:42]);$o=array_replace($owner,['SOURCE_TYPE'=>$ownerType]);
    $call=fn(RetryDb $db)=>Retry::scope($db,$type,in_array($type,['PACK','GRUP'],true)?42:21,42,$op);
    $db=new RetryDb($i,$o);ok(count($call($db))===1,$type.' eligible');ok(count($db->writes)===2,$type.' two atomic transitions');ok(str_contains($db->writes[1][0],"STATUS='SUPERSEDED'"),$type.' local state');
    ok(!str_contains(join(' ',$db->sql),'INSERT INTO redsys_verified_intent_retirement'),$type.' no fake bank proof');
    foreach(['payment_transaction','redsys_signed_callback_evidence','redsys_callback_queue','payment_external_receipt_claim'] as $e){$db=new RetryDb($i,$o);$db->evidence=$e;rejects(fn()=>$call($db),$type.' '.$e);ok(!$db->writes,'no mutation on existing receipt');}
    $db=new RetryDb(array_replace($i,['EXPIRES_AT'=>'2099-01-01 00:00:00']),$o);ok($call($db)===[]&&!$db->writes,'active replay not retired');
    $db=new RetryDb($i,$o);$db->txn=false;rejects(fn()=>$call($db),'transaction required');
    $a=array_replace($i,['STATUS'=>'SUPERSEDED']);$b=array_replace($i,['DS_ORDER'=>'999900000002']);ok(Duplicate::overlaps($a,$b),$type.' overlap');ok(!Duplicate::overlaps($a,$a),'same order not duplicate');
    $db=new RetryDb($b,$o);$db->candidate=[$a+['RETRY_RESPONSE'=>'0000','RETRY_AMOUNT'=>'15.00','RETRY_SIGNATURE'=>1]];ok(Duplicate::candidates($db,$b)===[$a['DS_ORDER']],$type.' signed second order');
    $db->candidate=[$a+['RETRY_RESPONSE'=>'0101','RETRY_AMOUNT'=>'15.00','RETRY_SIGNATURE'=>1]];ok(Duplicate::candidates($db,$b)===[],$type.' declined not duplicate');
}
$now=strtotime('2027-01-01T04:30:00Z');ok(Retry::expired(array_replace($intent,['EXPIRES_AT'=>null,'CREATED_AT'=>'2027-01-01 03:00:00']),$now),'bounded legacy NULL');ok(!Retry::expired(array_replace($intent,['EXPIRES_AT'=>'2027-02-31 00:00:00']),$now),'invalid calendar not expiry');
$other=array_replace($intent,['DS_ORDER'=>'999900000002','SNAPSHOT_JSON'=>json_encode(['payment'=>['paid_before'=>'15.00']])]);ok(!Duplicate::overlaps($intent,$other),'legitimate next installment');
$other['SNAPSHOT_JSON']=json_encode(['payment'=>['paid_before'=>'10.00']]);ok(Duplicate::overlaps($intent,$other),'overlapping installments');
$one=array_replace($intent,['SOURCE_TYPE'=>'PACK','SNAPSHOT_JSON'=>json_encode(['scoped_receipt'=>['selected_inscription_ids'=>[1,2]]])]);$two=array_replace($one,['DS_ORDER'=>'999900000002','SNAPSHOT_JSON'=>json_encode(['scoped_receipt'=>['selected_inscription_ids'=>[3]]])]);ok(!Duplicate::overlaps($one,$two),'disjoint recipients');
$db=new RetryDb($intent,$owner);$repo=new RedsysPaymentIntentRepository();$repo->findUnnotifiedBySource($db,'CURS','21',false,null,true,true);ok(str_contains(end($db->sql),"i.STATUS <> 'SUPERSEDED'"),'checkout excludes superseded');$repo->findUnnotifiedBySource($db,'CURS','21');ok(!str_contains(end($db->sql),'SUPERSEDED'),'administrative history unchanged');
putenv('SIF_ENV=production');$db=new RetryDb($intent,$owner);ok(count(Retry::scope($db,'CURS',21,42,$op))===1,'PROD same policy');
putenv('SIF_ENV=preproduction');$db=new RetryDb($intent,$owner);ok(Retry::scope($db,'CURS',21,42,$op)===[]&&!$db->writes,'PRE untouched');
echo 'PASS '.$n.' offline retry checks'.PHP_EOL;
