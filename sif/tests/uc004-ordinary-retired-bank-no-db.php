<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc004OriginalCourseBankHistory as History;
use Prisma\Sif\Service\Uc004MultilineWebProjection as Projection;

final class BankHistoryDb extends PDO {
    public function __construct(public array $fixtures,public bool $locked=true){}
    public function inTransaction():bool{return $this->locked;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        if(!str_starts_with($query,'SELECT ')||!str_ends_with($query,' FOR UPDATE'))throw new LogicException('Nonlocked or mutating query');
        if(str_contains($query,'WHERE UUID_INTENT=')&&str_contains($query,'FROM commercial_operation'))return new BankHistoryStatement($this->fixtures['commercial_owners']);
        if(str_contains($query,'WHERE NOTIFICATION_ID=')&&str_contains($query,'FROM redsys_callback_queue'))return new BankHistoryStatement($this->fixtures['notice_queue']);
        foreach($this->fixtures as $table=>$rows)if(preg_match('/FROM '.preg_quote($table,'/').'\s/',$query)===1)return new BankHistoryStatement($rows);
        throw new LogicException('Unexpected query '.$query);
    }
}
final class BankHistoryStatement extends PDOStatement {
    public function __construct(private array $rows){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[0]??false;}
    public function fetchColumn(int $column=0):mixed{return isset($this->rows[0])?array_values($this->rows[0])[$column]??false:false;}
    public function errorCode():?string{return '00000';}
    public function closeCursor():bool{return true;}
}
function check(bool $pass,string $label):void{if(!$pass)throw new RuntimeException($label);echo "PASS $label\n";}
function rejects(callable $run):bool{try{return $run()===false;}catch(SifException $e){return in_array($e->getCode(),[409,422,503],true);}}
putenv('SIF_ENV=development');
$id=11;$idpag=701;$order='123456789012';$uid='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';$op='bbbbbbbb-cccc-dddd-eeee-ffffffffffff';$hash=str_repeat('a',64);
$snapshot=['operation'=>['uuid'=>$op],'inscription'=>['ID'=>$id,'IDPAG'=>$idpag,'CURS'=>'TEST'],'payment'=>['idpag'=>$idpag,'amount'=>'15.00']];
$intent=['UUID_INTENT'=>$uid,'DS_ORDER'=>$order,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>(string)$id,'IDPAG'=>$idpag,'STATUS'=>'PENDING','CURRENCY'=>'EUR','TERMINAL'=>'1','EXPECTED_AMOUNT'=>'15.00','SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'EXPIRES_AT'=>'2025-12-01 10:30:00'];
$owner=['UUID_OPERATION'=>$op,'UUID_INTENT'=>$uid,'SOURCE_TYPE'=>'CURS_PAYMENT','SOURCE_ID'=>'ID_INSC:11|IDPAG:701|RECEIPT:1','IDEMPOTENCY_KEY'=>'UC014|CURS_PAYMENT|ID_INSC:11|IDPAG:701|RECEIPT:1','SOURCE_CHANNEL'=>'WEB','STATUS'=>'INTENT_CREATED','PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>'TEST','CLASSIFICATION'=>'BILLABLE','CURRENCY'=>'EUR','NET_AMOUNT'=>'15.00','UUID_FACTURA'=>null,'UUID_PAYMENT'=>null];
$notice=['ID'=>4,'DS_ORDER'=>$order,'IDPAG'=>$idpag,'STATUS'=>'ERROR','SIGNATURE_VALID'=>1,'RESPONSE_CODE'=>'0190','IMPORT'=>'15.00','PAYLOAD_HASH'=>$hash,'TERMINAL'=>'1','CURRENCY_CODE'=>'978'];
$journal=['DS_ORDER'=>$order,'PAYLOAD_HASH'=>$hash,'STATUS'=>'CAPTURED','RESPONSE_CODE'=>'0190','IMPORT'=>'15.00'];
$f=['redsys_verified_intent_retirement'=>[],'commercial_operation'=>[$owner],'commercial_owners'=>[['UUID_OPERATION'=>$op]],'redsys_notifications'=>[$notice],'redsys_signed_callback_evidence'=>[$journal],'payment_transaction'=>[],'payment_external_receipt_claim'=>[],'redsys_callback_queue'=>[],'notice_queue'=>[],'course_payment_fiscal_link'=>[],'redsys_payment_intent'=>[$intent]];
$read=static fn(array $rows,?array $i=null,bool $locked=true)=>History::isProvenUnpaid(new BankHistoryDb($rows,$locked),$i??$intent,$id,$idpag);
check($read($f),'native terminal refusal is proven unpaid');
foreach(['redsys_notifications','redsys_signed_callback_evidence','commercial_operation','commercial_owners'] as $table){$bad=$f;$bad[$table]=[];check(rejects(fn()=>$read($bad)),'missing '.$table.' blocks');}
foreach(['payment_transaction','payment_external_receipt_claim','redsys_callback_queue','notice_queue','course_payment_fiscal_link','redsys_verified_intent_retirement'] as $table){$bad=$f;$bad[$table]=[['EXISTS'=>1]];check(rejects(fn()=>$read($bad)),'existing '.$table.' blocks');}
foreach(['STATUS'=>'VALIDATED','SIGNATURE_VALID'=>0,'RESPONSE_CODE'=>'9999','TERMINAL'=>'2','CURRENCY_CODE'=>'840','IMPORT'=>'14.00','IDPAG'=>702] as $key=>$v){$bad=$f;$bad['redsys_notifications'][0][$key]=$v;check(rejects(fn()=>$read($bad)),'wrong bank '.$key.' blocks');}
$bad=$f;$bad['redsys_signed_callback_evidence'][]=$journal;check(rejects(fn()=>$read($bad)),'duplicate signed envelope blocks');
$bad=$f;$bad['redsys_signed_callback_evidence'][0]['PAYLOAD_HASH']=str_repeat('b',64);check(rejects(fn()=>$read($bad)),'changed envelope blocks');
$bad=$f;$bad['commercial_owners'][]=['UUID_OPERATION'=>'cccccccc-dddd-eeee-ffff-aaaaaaaaaaaa'];check(rejects(fn()=>$read($bad)),'ambiguous commercial owner blocks');
$bad=$f;$bad['commercial_operation'][0]['UUID_PAYMENT']=$uid;check(rejects(fn()=>$read($bad)),'commercial receipt blocks');
$bad=$f;$bad['commercial_operation'][0]['UUID_FACTURA']=$uid;check(rejects(fn()=>$read($bad)),'commercial invoice blocks');
foreach(['SOURCE_ID'=>'12','SOURCE_TYPE'=>'USOC_ALUMNE','IDPAG'=>702,'CURRENCY'=>'USD','STATUS'=>'CANCELLED'] as $key=>$v){$i=$intent;$i[$key]=$v;check(rejects(fn()=>$read($f,$i)),'changed intent '.$key.' '.$v.' blocks');}
$i=$intent;$i['STATUS']='REVIEW';check(rejects(fn()=>$read($f,$i)),'REVIEW is not refusal');
$i=$intent;$i['SNAPSHOT_JSON']='{invalid';check(rejects(fn()=>$read($f,$i)),'invalid JSON blocks');
$i=$intent;$s=$snapshot;$s['payment']['amount']='14.00';$i['SNAPSHOT_JSON']=json_encode($s);check(rejects(fn()=>$read($f,$i)),'changed frozen amount blocks');
check(rejects(fn()=>$read($f,$intent,false)),'unlocked read blocks');

$i=$intent;$i['STATUS']='CANCELLED';
$retired=['UUID_INTENT'=>$uid,'UUID_OPERATION'=>$op,'DS_ORDER'=>$order,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>(string)$id,'IDPAG'=>$idpag,'SNAPSHOT_SHA256'=>hash('sha256',$i['SNAPSHOT_JSON']),'BANK_REFERENCE'=>'SIGNED_REDSYS_DENIAL:'.$order,'BANK_EVIDENCE_SHA256'=>$hash,'BANK_VERIFIED_AT'=>'2025-01-01 10:00:00','VERIFIED_BY'=>'REDSYS_SIGNED_DENIAL'];
$rf=$f;$rf['redsys_payment_intent']=[$i];$rf['redsys_verified_intent_retirement']=[$retired];
check($read($rf,$i),'verified signed retirement remains admissible');
$bad=$rf;$bad['redsys_verified_intent_retirement'][0]['SNAPSHOT_SHA256']=str_repeat('c',64);check(rejects(fn()=>$read($bad,$i)),'retirement snapshot change blocks');
$bad=$rf;$bad['redsys_notifications'][0]['STATUS']='VALIDATED';check(rejects(fn()=>$read($bad,$i)),'late approval after retirement blocks');
$bad=$rf;$bad['redsys_notifications'][0]['IDPAG']=702;check(rejects(fn()=>$read($bad,$i)),'retired notice identity mismatch blocks');

$ext=$rf;$ext['redsys_notifications']=[];$ext['redsys_signed_callback_evidence']=[];
$ext['redsys_verified_intent_retirement'][0]['VERIFIED_BY']='test-operator';
$ext['redsys_verified_intent_retirement'][0]['BANK_REFERENCE']='TEST-EXTERNAL-REF';
$ext['redsys_verified_intent_retirement'][0]['BANK_VERIFIED_AT']='2025-12-01 11:00:00';
$exi=$ext['redsys_payment_intent'][0];
check($read($ext,$exi),'verified external retirement with empty bank custody is admissible');
$bad=$ext;$bad['course_payment_fiscal_link']=[['DS_ORDER'=>$order]];check(rejects(fn()=>$read($bad,$exi)),'fiscal link blocks external retirement');
$bad=$ext;$bad['redsys_notifications']=[$notice];check(rejects(fn()=>$read($bad,$exi)),'late notification blocks external retirement');
$bad=$ext;$bad['redsys_verified_intent_retirement'][0]['BANK_VERIFIED_AT']='2025-12-01 09:00:00';check(rejects(fn()=>$read($bad,$exi)),'external retirement before expiration blocks');


$bad=$f;$bad['redsys_notifications'][0]['IDPAG']=null;check($read($bad),'legacy CURS null bank IDPAG retains exact signed order identity');
$method=new ReflectionMethod(Projection::class,'assertReceiptHistory');
$account=['events'=>[],'targets'=>[]];
$method->invoke(null,new BankHistoryDb($f),$account,$id,$idpag,null,true);check(true,'actual projection admits exact signed refusal');
check(rejects(fn()=>$method->invoke(null,new BankHistoryDb($f),$account,$id,$idpag,null,false)),'specialist projection is not widened');
$bad=$f;$bad['redsys_notifications']=[];check(rejects(fn()=>$method->invoke(null,new BankHistoryDb($bad),$account,$id,$idpag,null,true)),'actual projection keeps unresolved intent blocked');
putenv('SIF_ENV=production');check(rejects(fn()=>$read($f)),'production stays excluded');
