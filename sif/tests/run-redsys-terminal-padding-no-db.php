<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\RedsysTerminalIdentity as Terminal;
use Prisma\Sif\Service\RedsysQuarantinedTerminalRefusal as Refusal;
use Prisma\Sif\Service\RedsysLocalCheckoutRetry as Retry;
use Prisma\Sif\Service\RedsysCallbackService;
use Prisma\Sif\Exception\SifException;
$count=0;
function check(bool $ok,string $label):void{global $count;if(!$ok)throw new RuntimeException('FAIL '.$label);++$count;}
foreach([['1','001'],['002','2'],['123','123']] as [$a,$b])check(Terminal::matches($a,$b),'equivalent');
foreach([['1','002'],['0','000'],['1','1e0'],['1','0001'],['1',' 1'],['1',null],['1',1],['1','+1']] as [$a,$b])check(!Terminal::matches($a,$b),'invalid terminal');
$rc=new ReflectionClass(RedsysCallbackService::class);$svc=$rc->newInstanceWithoutConstructor();$method=$rc->getMethod('assertMatchesIntent');
$key='TESTKEY012345678';$merchant='999999999';$order='999900000001';$uuid='01234567-0000-4000-8000-012345678901';$op='01234567-0000-4000-8000-012345678902';
$i=['DS_ORDER'=>$order,'UUID_INTENT'=>$uuid,'STATUS'=>'PENDING','EXPECTED_AMOUNT'=>'60.00','CURRENCY'=>'EUR','TERMINAL'=>'1','SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'21','IDPAG'=>42,'EXPIRES_AT'=>'2099-01-01 00:00:00','SNAPSHOT_JSON'=>json_encode(['operation'=>['uuid'=>$op]])];
$method->invoke($svc,$i,['ds_order'=>$order,'amount'=>'60.00','currency'=>'EUR','terminal'=>'001']);check(true,'callback accepts padding');
try{$method->invoke($svc,$i,['ds_order'=>$order,'amount'=>'60.00','currency'=>'EUR','terminal'=>'002']);throw new RuntimeException('accepted wrong terminal');}catch(SifException){check(true,'callback rejects different terminal');}
function evidence(string $code,string $terminal,string $amount='6000',string $merchant='999999999'):array{
 global $key,$order;
 $decoded=['Ds_Order'=>$order,'Ds_Amount'=>$amount,'Ds_Response'=>$code,'Ds_Currency'=>'978','Ds_Terminal'=>$terminal,'Ds_TransactionType'=>'0','Ds_MerchantCode'=>$merchant];
 $params=rtrim(strtr(base64_encode(json_encode($decoded)),'+/','-_'),'=');
 $derived=openssl_encrypt($order,'aes-128-cbc',str_pad($key,16,'0'),OPENSSL_RAW_DATA,str_repeat("\0",16));
 $sig=rtrim(strtr(base64_encode(hash_hmac('sha512',$params,base64_encode($derived),true)),'+/','-_'),'=');
 $hash=hash('sha256',$params);$money=number_format((int)$amount/100,2,'.','');
 $s=['schema'=>'REDSYS_SIGNED_CALLBACK/1','ds_order'=>$order,'amount'=>$money,'response_code'=>$code,'currency'=>'EUR','terminal'=>$terminal,'merchant_code'=>$merchant,'signature_version'=>'HMAC_SHA512_V2','merchant_parameters'=>$params,'received_signature'=>$sig,'signed_parameters_sha256'=>$hash];
 $e=['DS_ORDER'=>$order,'STATUS'=>'REVIEW_REQUIRED','PAYLOAD_HASH'=>$hash,'RESPONSE_CODE'=>$code,'IMPORT'=>$money,'SIGNATURE_VERSION'=>'HMAC_SHA512_V2','SIGNED_PAYLOAD_JSON'=>json_encode($s)];
 $incident=['SOURCE_TYPE'=>'REDSYS','SOURCE_ID'=>$order,'TIPUS_INCIDENCIA'=>'REDSYS_SIGNED_REVIEW','DETAILS'=>json_encode(['ds_order'=>$order,'reason_code'=>'SIGNED_INTENT_MISMATCH','evidence_hash'=>$hash,'action'=>'FINANCE_RECONCILIATION_NO_AUTO_SETTLEMENT'])];
 return [$e,$incident];
}
[$e,$inc]=evidence('9915','001');
check(Refusal::verifiedCode($i,$e,$inc,$key,$merchant)==='9915','historical signed denial verified');
foreach([['0000','001','6000'],['9915','002','6000'],['9915','1','6000'],['9915','001','6001']] as [$code,$terminal,$amount]){[$bad,$badInc]=evidence($code,$terminal,$amount);check(Refusal::verifiedCode($i,$bad,$badInc,$key,$merchant)===null,'unsafe evidence rejected');}
check(Refusal::verifiedCode($i,$e,$inc,'wrong key',$merchant)===null,'wrong key');
check(Refusal::verifiedCode($i,$e,$inc,$key,'123456789')===null,'wrong merchant');
check(Refusal::verifiedCode($i,$e,array_replace($inc,['DETAILS'=>str_replace('SIGNED_INTENT_MISMATCH','LEGACY_SIGNING_KEY',$inc['DETAILS'])]),$key,$merchant)===null,'legacy key reason refused');
check(Refusal::verifiedCode($i,array_replace($e,['SIGNED_PAYLOAD_JSON'=>str_replace('"terminal":"001"','"terminal":"002"',$e['SIGNED_PAYLOAD_JSON'])]),$inc,$key,$merchant)===null,'journal projection altered');
final class PadStmt extends PDOStatement{
 private array $rows=[];function __construct(private PadDb $db,private string $sql){}
 function execute(?array $args=null):bool{$this->rows=$this->db->queryStub($this->sql,$args??[]);return true;}
 function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
 function fetchColumn(int $column=0):mixed{return $this->rows===[]?false:array_values($this->rows[0])[$column];}
 function errorCode():?string{return '00000';}function rowCount():int{return 1;}
}
final class PadDb extends PDO{
 public array $writes=[];public string $block=''; public array $notices=[];public bool $multiple=false;
 function __construct(public array $i,public array $e,public array $inc,public array $owner){}
 function inTransaction():bool{return true;}
 function prepare(string $query,array $options=[]):PDOStatement|false{return new PadStmt($this,$query);}
 function queryStub(string $sql,array $args):array{if(str_starts_with($sql,'UPDATE ')){$this->writes[]=$sql;return [];}
 if(str_contains($sql,'FROM redsys_notifications'))return $this->notices;
 if(str_contains($sql,'FROM redsys_signed_callback_evidence'))return str_starts_with($sql,'SELECT 1')?[[1]]:($this->multiple?[$this->e,$this->e]:[$this->e]);
 if(str_contains($sql,'FROM errors_verifactu'))return [$this->inc];
 if(str_contains($sql,'FROM redsys_payment_intent'))return [$this->i];
 if(str_contains($sql,'FROM commercial_operation'))return [$this->owner];
 if($this->block!==''&&str_contains($sql,$this->block))return [[1]];
 return [];}
}
putenv('SIF_ENV=production');putenv('SIF_REDSYS_MERCHANT_KEY='.$key);putenv('SIF_REDSYS_MERCHANT_CODE='.$merchant);
foreach(['CURS'=>'CURS_PAYMENT','USOC_ALUMNE'=>'USOC_ALUMNE','PACK'=>'PACK_PAYMENT','GRUP'=>'GRUP_INVOICE','REGAL'=>'REGAL'] as $type=>$ownerType){
 $row=array_replace($i,['SOURCE_TYPE'=>$type,'IDPAG'=>$type==='REGAL'?null:42]);
 $owner=['UUID_OPERATION'=>$op,'UUID_INTENT'=>$uuid,'STATUS'=>'INTENT_CREATED','UUID_FACTURA'=>null,'UUID_PAYMENT'=>null,'SOURCE_TYPE'=>$ownerType];
 $db=new PadDb($row,$e,$inc,$owner);
 check(Retry::signedRefusalCode($db,$row)==='9915'&&!$db->writes,$type.' read-only recognition');
 $retry=fn(PadDb $d)=>Retry::scope($d,$type,in_array($type,['PACK','GRUP'],true)?42:21,42,$op,true);
 check(count($retry($db))===1&&count($db->writes)===2,$type.' new attempt eligible (double only)');
 foreach(['payment_transaction','payment_external_receipt_claim','redsys_callback_queue','course_payment_fiscal_link'] as $block){$db=new PadDb($row,$e,$inc,$owner);$db->block=$block;check(Retry::signedRefusalCode($db,$row)===null&&!$db->writes,$type.' blocks '.$block);}
 $db=new PadDb($row,$e,$inc,$owner);$db->multiple=true;check(Retry::signedRefusalCode($db,$row)===null,'contradictory journal blocked');
}
echo "PASS terminal padding and archived refusal: ".$count." checks; synthetic PDO, no DB/bank/SMTP\n";
