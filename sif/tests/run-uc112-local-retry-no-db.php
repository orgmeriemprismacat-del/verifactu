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
    public array $receipts=[];public array $additional=[];public string $unavailable='';
    function __construct(public array $intent,public array $owner){}
    function inTransaction():bool{return $this->txn;}
    function prepare(string $q,array $options=[]):PDOStatement|false{$this->sql[]=$q;return new RetryStatement($this,$q);}
    function queryStub(string $q,array $args):array{
        if(str_starts_with($q,'UPDATE ')){$this->writes[]=[$q,$args];return [[],1];}
        if(str_contains($q,'RETRY_RESPONSE'))return [$this->candidate,0];
        if(str_starts_with($q,'SELECT * FROM redsys_payment_intent'))return [array_merge([$this->intent],$this->additional),0];
        if(str_starts_with($q,'SELECT * FROM commercial_operation'))return [[$this->owner],0];
        if(str_starts_with($q,'SELECT i.* FROM redsys_payment_intent'))return [[],0];
        if($this->unavailable!==''&&str_contains($q,'FROM '.$this->unavailable.' '))throw SifException::unavailable('fixture read failure');
        foreach($this->receipts as $table=>$keys)if(str_contains($q,'FROM '.$table.' ')){
            $rows=$keys[(string)($args[0]??'')]??[];
            if(str_starts_with($q,'SELECT 1 '))$rows=array_map(static fn()=>['FOUND'=>1],$rows);
            return [$rows,0];
        }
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
    // A fresh user confirmation can replace an ACTIVE attempt immediately.
    $active=array_replace($i,['EXPIRES_AT'=>'2099-01-01 00:00:00']);
    $fresh=fn(RetryDb $db)=>Retry::scope($db,$type,in_array($type,['PACK','GRUP'],true)?42:21,42,$op,true);
    $db=new RetryDb($active,$o);ok(count($fresh($db))===1,$type.' fresh active checkout');ok(count($db->writes)===2,$type.' active owner and intent atomic transitions');
    ok($db->writes[1][1]===[$uid],$type.' old immutable intent retained');
    foreach(['payment_transaction','redsys_signed_callback_evidence','redsys_notifications','redsys_callback_queue','payment_external_receipt_claim'] as $e){
        $db=new RetryDb($active,$o);$db->evidence=$e;rejects(fn()=>$fresh($db),$type.' fresh blocks '.$e);ok(!$db->writes,'active evidence prevents mutation');
    }
    $db=new RetryDb($active,array_replace($o,['SOURCE_TYPE'=>'WRONG']));rejects(fn()=>$fresh($db),$type.' owner mismatch');
    $db=new RetryDb(array_replace($active,['STATUS'=>'SUPERSEDED']),$o);ok($fresh($db)===[]&&!$db->writes,$type.' old history not rewritten');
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
$activeDirect=array_replace($intent,['SOURCE_TYPE'=>'USOC_ALUMNE','EXPIRES_AT'=>'2099-01-01 00:00:00','SNAPSHOT_JSON'=>json_encode(['payment'=>['uc004_student_collection'=>'V7']])]);
$db=new RetryDb($activeDirect,$owner);ok(Retry::supersedeDirectStudent($db,21,42)===[]&&!$db->writes,'direct USOC replay');
$db=new RetryDb($activeDirect,$owner);ok(count(Retry::supersedeDirectStudent($db,21,42,true))===1&&count($db->writes)===1,'direct USOC fresh immediate');
$db=new RetryDb($activeDirect,$owner);$db->evidence='payment_transaction';rejects(fn()=>Retry::supersedeDirectStudent($db,21,42,true),'direct USOC evidence');
ok(!Retry::replaceable(array_replace($intent,['STATUS'=>'REVIEW']),true),'review never replaceable');
ok(!Retry::replaceable(array_replace($intent,['STATUS'=>'CONSUMED']),true),'consumed never replaceable');
// A previous successful receipt remains PENDING in the canonical intent lifecycle.
// The only exception to retirement is read-only, complete positive settlement proof.
$pay='01234567-0000-4000-8000-012345678903';$invoice='01234567-0000-4000-8000-012345678904';
$secondInvoice='01234567-0000-4000-8000-012345678905';$hash=str_repeat('a',64);$order=$intent['DS_ORDER'];
$result=['ok'=>true,'status'=>'PROCESSED','uuid_factura'=>$invoice,'uuid_payment'=>$pay];
$settled=[
    'redsys_notifications'=>[$order=>[['ID'=>9,'DS_ORDER'=>$order,'IDPAG'=>42,'IMPORT'=>'1.00','CURRENCY_CODE'=>'978','TERMINAL'=>'001','RESPONSE_CODE'=>'0000','STATUS'=>'VALIDATED','SIGNATURE_VALID'=>1,'PAYLOAD_HASH'=>$hash]]],
    'redsys_signed_callback_evidence'=>[$order=>[['DS_ORDER'=>$order,'PAYLOAD_HASH'=>$hash,'IMPORT'=>'1.00','RESPONSE_CODE'=>'0000','STATUS'=>'CAPTURED']]],
    'payment_transaction'=>[$order=>[['UUID_PAYMENT'=>$pay,'DS_ORDER'=>$order,'IDPAG'=>42,'IMPORT'=>'1.00','ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS']]],
    'payment_external_receipt_claim'=>['DS_ORDER|'.$order=>[['RECEIPT_KEY'=>'DS_ORDER|'.$order,'RECEIPT_TYPE'=>'DS_ORDER','RECEIPT_VALUE'=>$order,'UUID_PAYMENT'=>$pay]]],
    'redsys_callback_queue'=>[$uid=>[['UUID_INTENT'=>$uid,'NOTIFICATION_ID'=>9,'STATUS'=>'PROCESSED','UUID_FACTURA'=>$invoice,'UUID_PAYMENT'=>$pay,'PROCESSED_AT'=>'2027-01-01 22:36:01','LAST_ERROR'=>null,'RESULT_JSON'=>json_encode($result)]]],
    'payment_allocation'=>[$pay=>[['UUID_FACTURA'=>$invoice,'IMPORT_ASSIGNAT'=>'1.00']]],
];
$prior=array_replace($intent,['EXPECTED_AMOUNT'=>'1.00']);
$paidOwner=array_replace($owner,['STATUS'=>'COMPLETED','UUID_PAYMENT'=>$pay,'UUID_FACTURA'=>$invoice]);
$fixtures=static function(array $i,array $e)use($paidOwner):RetryDb{$db=new RetryDb($i,$paidOwner);$db->receipts=$e;return $db;};
foreach(['CURS','USOC_ALUMNE','PACK','GRUP'] as $type){
    foreach([false,true] as $fresh){
        $i=array_replace($prior,['SOURCE_TYPE'=>$type,'EXPIRES_AT'=>$fresh?'2099-01-01 00:00:00':'2026-01-01 02:00:00']);
        $db=$fixtures($i,$settled);
        $id=in_array($type,['PACK','GRUP'],true)?42:21;
        ok(Retry::scope($db,$type,$id,42,'different-current-operation',$fresh)===[],$type.' earlier confirmed receipt not replaced');
        ok($db->writes===[],$type.' no update of paid intent or owner');
        ok(!str_contains(join(' ',$db->sql),'FROM commercial_operation'),$type.' old owner is not reopened');
        foreach(array_keys($settled) as $table){
            $missing=$settled;$missing[$table]=[];$db=$fixtures($i,$missing);
            rejects(fn()=>Retry::scope($db,$type,$id,42,null,$fresh),$type.' refuses partial proof without '.$table);
            ok(!$db->writes,'partial proof leaves owner and intent untouched');
        }
    }
}
$direct=array_replace($prior,['SOURCE_TYPE'=>'USOC_ALUMNE','SNAPSHOT_JSON'=>json_encode(['payment'=>['uc004_student_collection'=>'V7']])]);
$db=$fixtures($direct,$settled);ok(Retry::supersedeDirectStudent($db,21,42,true)===[]&&!$db->writes,'direct USOC earlier consolidated receipt skipped');
$missing=$settled;$missing['payment_allocation']=[];$db=$fixtures($direct,$missing);rejects(fn()=>Retry::supersedeDirectStudent($db,21,42,true),'direct USOC incomplete proof');ok(!$db->writes,'direct USOC partial proof immutable');
$mutations=[
    ['redsys_notifications',$order,'IDPAG',43],['redsys_notifications',$order,'SIGNATURE_VALID',0],
    ['redsys_notifications',$order,'RESPONSE_CODE','9915'],['redsys_notifications',$order,'TERMINAL','2'],
    ['redsys_notifications',$order,'CURRENCY_CODE','840'],['redsys_notifications',$order,'IMPORT','2.00'],
    ['redsys_signed_callback_evidence',$order,'STATUS','REVIEW_REQUIRED'],['redsys_signed_callback_evidence',$order,'PAYLOAD_HASH',str_repeat('b',64)],
    ['redsys_signed_callback_evidence',$order,'IMPORT','0.99'],['redsys_signed_callback_evidence',$order,'RESPONSE_CODE','0001'],
    ['payment_transaction',$order,'ESTAT','PENDING'],['payment_transaction',$order,'TIPUS_MOVIMENT','REFUND'],
    ['payment_transaction',$order,'METODE','TRANSFERENCIA'],['payment_transaction',$order,'IDPAG',43],['payment_transaction',$order,'IMPORT','0.01'],
    ['payment_external_receipt_claim','DS_ORDER|'.$order,'UUID_PAYMENT',$secondInvoice],['payment_external_receipt_claim','DS_ORDER|'.$order,'RECEIPT_VALUE','999900000002'],
    ['redsys_callback_queue',$uid,'STATUS','RETRY'],['redsys_callback_queue',$uid,'NOTIFICATION_ID',10],
    ['redsys_callback_queue',$uid,'UUID_PAYMENT',$secondInvoice],['redsys_callback_queue',$uid,'UUID_FACTURA',$secondInvoice],
    ['redsys_callback_queue',$uid,'PROCESSED_AT',null],['redsys_callback_queue',$uid,'LAST_ERROR','failure'],
    ['redsys_callback_queue',$uid,'RESULT_JSON','zero'],['redsys_callback_queue',$uid,'RESULT_JSON',json_encode(array_replace($result,['ok'=>false]))],
    ['redsys_callback_queue',$uid,'RESULT_JSON',json_encode(array_replace($result,['status'=>'REVIEW']))],
    ['redsys_callback_queue',$uid,'RESULT_JSON',json_encode(array_replace($result,['uuid_payment'=>$secondInvoice]))],
    ['payment_allocation',$pay,'UUID_FACTURA',$secondInvoice],['payment_allocation',$pay,'IMPORT_ASSIGNAT','0.99'],['payment_allocation',$pay,'IMPORT_ASSIGNAT','1.01'],
];
foreach($mutations as [$table,$key,$field,$value]){
    $bad=$settled;$bad[$table][$key][0][$field]=$value;$db=$fixtures($prior,$bad);
    rejects(fn()=>Retry::scope($db,'CURS',21,42,null,true),'contradiction '.$table.' '.$field);ok(!$db->writes,'contradiction no mutation');
}
foreach(['redsys_notifications','redsys_signed_callback_evidence','payment_transaction','payment_external_receipt_claim','redsys_callback_queue'] as $table){
    $bad=$settled;$key=array_key_first($bad[$table]);$bad[$table][$key][]=$bad[$table][$key][0];$db=$fixtures($prior,$bad);
    rejects(fn()=>Retry::scope($db,'CURS',21,42,null,true),'ambiguous '.$table);ok(!$db->writes,'ambiguous proof no write');
}
foreach(array_keys($settled) as $table){$db=$fixtures($prior,$settled);$db->unavailable=$table;rejects(fn()=>Retry::scope($db,'CURS',21,42,null,true),'SQL unavailable '.$table);ok(!$db->writes,'SQL failure no writes');}
$mixed=$settled;$mixed['payment_allocation'][$pay]=[['UUID_FACTURA'=>$invoice,'IMPORT_ASSIGNAT'=>'0.25'],['UUID_FACTURA'=>$secondInvoice,'IMPORT_ASSIGNAT'=>'0.75']];
$db=$fixtures($prior,$mixed);ok(Retry::scope($db,'CURS',21,42,null,true)===[]&&!$db->writes,'mixed prior invoice and separate invoice split exact cents');
$legacy=$settled;$legacy['redsys_notifications'][$order][0]['IDPAG']=null;
$legacy['redsys_callback_queue'][$uid][0]['RESULT_JSON']=json_encode(array_replace($result,['status'=>['invoice'=>'ISSUED','payment'=>'PARTIALLY_PAID','document'=>null,'document_type'=>null,'fiscal_queue'=>null,'aeat'=>'PENDING','pdf'=>'PENDING']]));
$db=$fixtures($prior,$legacy);ok(Retry::scope($db,'CURS',21,42,null,true)===[]&&!$db->writes,'historical notification without IDPAG and fiscal result shape retains proven payment IDPAG');
// A different unconsumed order must still be retired, a proven paid order never is.
$next=array_replace($intent,['UUID_INTENT'=>'01234567-0000-4000-8000-012345678906','DS_ORDER'=>'999900000002']);
$db=new RetryDb($prior,array_replace($owner,['UUID_INTENT'=>$next['UUID_INTENT']]));$db->receipts=$settled;$db->additional=[$next];
$retired=Retry::scope($db,'CURS',21,42,$op,true);ok($retired===[$next]&&count($db->writes)===2&&$db->writes[1][1]===[$next['UUID_INTENT']],'only distinct unpaid checkout retired');
// Neither a paid prior fraction nor a signed final refusal should block another fraction.
$denied=array_replace($next,['STATUS'=>'SUPERSEDED']);$deniedOrder=$denied['DS_ORDER'];$deniedHash=str_repeat('d',64);
$combined=$settled;
$combined['redsys_notifications'][$deniedOrder]=[['ID'=>10,'DS_ORDER'=>$deniedOrder,'IDPAG'=>42,'IMPORT'=>'15.00','CURRENCY_CODE'=>'978','TERMINAL'=>'1','RESPONSE_CODE'=>'9915','STATUS'=>'ERROR','SIGNATURE_VALID'=>1,'PAYLOAD_HASH'=>$deniedHash]];
$combined['redsys_signed_callback_evidence'][$deniedOrder]=[['DS_ORDER'=>$deniedOrder,'PAYLOAD_HASH'=>$deniedHash,'IMPORT'=>'15.00','RESPONSE_CODE'=>'9915','STATUS'=>'CAPTURED']];
$db=$fixtures($prior,$combined);$db->additional=[$denied];ok(Retry::scope($db,'CURS',21,42,null,true)===[]&&!$db->writes,'settled prior receipt plus independently verified signed refusal');
// A quarantined refusal lacking its narrow immutable proof is NOT ignored just
// because an earlier order was successfully consolidated.
$combined['redsys_notifications'][$deniedOrder]=[];$combined['redsys_signed_callback_evidence'][$deniedOrder][0]['STATUS']='REVIEW_REQUIRED';
$db=$fixtures($prior,$combined);$db->additional=[$denied];rejects(fn()=>Retry::scope($db,'CURS',21,42,null,true),'earlier paid receipt does not suppress later quarantined refusal');ok(!$db->writes,'review remains untouched');
$db=$fixtures($prior,$settled);rejects(fn()=>Retry::assertNoLocalReceipt($db,$prior),'administrative absence proof still rejects settled receipt');ok(!$db->writes,'administrative guard unchanged');
$db=$fixtures(array_replace($prior,['STATUS'=>'SUPERSEDED']),$settled);rejects(fn()=>Retry::scope($db,'CURS',21,42,null,true),'late superseded positive receipt is not silently cleared');
$db=$fixtures(array_replace($prior,['STATUS'=>'SUPERSEDED']),$settled);rejects(fn()=>Retry::operationHistory($db,$op,'CURS',21,42),'settled superseded cannot prove unpaid renewal');
$db=$fixtures(array_replace($prior,['SOURCE_TYPE'=>'REGAL','IDPAG'=>null]),$settled);rejects(fn()=>Retry::scope($db,'REGAL',21,null,null,true),'one-shot gift is not a fractional exception');
putenv('SIF_ENV=production');$db=$fixtures($prior,$settled);ok(Retry::scope($db,'CURS',21,42,null,true)===[]&&!$db->writes,'PROD consolidated receipt read-only, same policy');
putenv('SIF_ENV=development');
putenv('SIF_ENV=production');$db=new RetryDb($intent,$owner);ok(count(Retry::scope($db,'CURS',21,42,$op))===1,'PROD same policy');
$active=array_replace($intent,['EXPIRES_AT'=>'2099-01-01 00:00:00']);$db=new RetryDb($active,$owner);ok(count(Retry::scope($db,'CURS',21,42,$op,true))===1,'PROD active fresh policy');
putenv('SIF_ENV=preproduction');$db=new RetryDb($intent,$owner);ok(Retry::scope($db,'CURS',21,42,$op)===[]&&!$db->writes,'PRE untouched');
$db=new RetryDb($active,$owner);ok(Retry::scope($db,'CURS',21,42,$op,true)===[]&&!$db->writes,'PRE fresh untouched');
// Wiring contract: only canonical signed creators opt in; direct calls default to replay.
$root=__DIR__.'/../';
foreach(['course-intent.php','group-intent.php','gift-intent.php','intents/create.php'] as $entry){
    $source=file_get_contents($root.'public/api/redsys/'.$entry);
    ok(strpos($source,'->authenticate(')<strpos($source,"'fresh_checkout'"),$entry.' authentication before marker');
    ok(str_contains($source,"'fresh_checkout'")&&str_contains($source,'PAYMENT_CHANNEL'),$entry.' signed channel opt-in');
}
foreach(['RedsysCoursePaymentIntentService.php','PrismaStudentCourseCheckoutService.php','RedsysPackPaymentIntentService.php','RedsysGroupPaymentIntentService.php','RedsysGiftPaymentIntentService.php'] as $entry){
    ok(str_contains(file_get_contents($root.'src/Service/'.$entry),"'fresh_checkout'"),$entry.' owner path wiring');
}
$recipient=file_get_contents($root.'src/Service/SharedRecipientPaymentIntentService.php');
ok(strpos($recipient,'->findByRequestKey(')<strpos($recipient,'RedsysLocalCheckoutRetry::scope('),'recipient stable key replay before fresh renewal');
$callback=file_get_contents($root.'src/Service/RedsysCallbackService.php');
ok(str_contains($callback,'RedsysRetryDuplicateReceipt::candidates')&&str_contains($callback,"'REDSYS_DUPLICATE_CHARGE'"),'common signed callback duplicate handling');
echo 'PASS '.$n.' offline retry checks'.PHP_EOL;
