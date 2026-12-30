<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Repository\SharedRecipientScopeRepository as Repo;
use Prisma\Sif\Service\RecipientScopedReceiptContract as Contract;
use Prisma\Sif\Exception\SifException;

// A deterministic read-only PDO fixture exercises the actual frozen UC088
// contract and bank proof, not just the final boolean in the publish path.
final class ScopeDb extends PDO {
    public array $reads=[];
    public function __construct(public array $fixtures,public bool $locked=true) {}
    public function inTransaction():bool{return $this->locked;}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if(!str_starts_with($query,'SELECT ')||!str_ends_with($query,' FOR UPDATE'))throw new LogicException('Unexpected nonlocked or mutating query');
        foreach($this->fixtures as $key=>$rows){
            if(preg_match('/FROM '.preg_quote($key,'/').'\s/',$query)===1){
                $this->reads[]=$key;
                return new ScopeStatement($rows);
            }
        }
        throw new LogicException('Unhandled query: '.$query);
    }
}
final class ScopeStatement extends PDOStatement {
    public function __construct(private array $rows){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function errorCode():?string{return '00000';}
    public function closeCursor():bool{return true;}
}
function verify(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function blocked(callable $run):bool{try{return $run()===false;}catch(SifException $e){return in_array($e->getCode(),[409,422,503],true);}}
putenv('SIF_ENV=development');
$op='bbbbbbbb-cccc-dddd-eeee-ffffffffffff';$uuid='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';$line='11111111-2222-3333-4444-555555555555';
$order='123456789012';$hash=str_repeat('a',64);$quote=str_repeat('b',64);$idpag=701;
$recipient='NIF:12345678Z';$scope=['source_type'=>'GRUP','idpag'=>$idpag,'recipient_key'=>$recipient,'receipt_amount'=>'15.00','inscription_ids'=>[11],'snapshot_sha256'=>$quote];
$snapshot=['recipient_scoped_protocol'=>'UC088_V1','operation'=>['uuid'=>$op],'payment'=>['idpag'=>$idpag,'amount'=>'15.00'],
 'confirmed_billing'=>['name'=>'Test Recipient','nif'=>'12345678Z','address'=>'Test Street 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'test@example.invalid'],
 'declared_payer'=>['source'=>'PAY_CHECKOUT_DECLARED','name'=>'Test Payer','document'=>'12345678Z'],'billing_confirmed_at'=>'2026-12-01T10:00:00Z',
 'recipient_payment_scope'=>$scope,'scoped_receipt'=>['version'=>1,'request_key'=>'test-request','recipient_key'=>$recipient,'selected_inscription_ids'=>[11],
 'allocations'=>[['id_insc'=>11,'uuid_line'=>$line,'amount'=>'15.00']],'scope_sha256'=>$quote,'expires_at'=>'2026-12-01 10:30:00','requested_expires_at'=>null],
 'items'=>[['inscription'=>['ID'=>11,'IDPAG'=>$idpag],'operation_line_uuid'=>$line],['inscription'=>['ID'=>12,'IDPAG'=>$idpag],'operation_line_uuid'=>'22222222-3333-4444-5555-666666666666']]];
$intent=['UUID_INTENT'=>$uuid,'DS_ORDER'=>$order,'SOURCE_TYPE'=>'GRUP','SOURCE_ID'=>(string)$idpag,'IDPAG'=>$idpag,'TERMINAL'=>'1','CURRENCY'=>'EUR','EXPECTED_AMOUNT'=>'15.00','STATUS'=>'PENDING','EXPIRES_AT'=>'2026-12-01 10:30:00','SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR)];
$contract=Contract::fromIntent($intent);
$request=['UUID_INTENT'=>$uuid,'DS_ORDER'=>$order,'UUID_OPERATION'=>$op,'REQUEST_KEY'=>'test-request','REQUEST_SHA256'=>$contract['request_sha256'],'SOURCE_TYPE'=>'GRUP','IDPAG'=>$idpag,'RECIPIENT_KEY'=>$recipient,'AMOUNT'=>'15.00','SNAPSHOT_SHA256'=>$contract['snapshot_sha256'],'STATUS'=>'PENDING','UUID_PAYMENT'=>null,'RESULT_JSON'=>null];
$notice=['ID'=>4,'DS_ORDER'=>$order,'IDPAG'=>$idpag,'STATUS'=>'ERROR','SIGNATURE_VALID'=>1,'RESPONSE_CODE'=>'0190','IMPORT'=>'15.00','PAYLOAD_HASH'=>$hash,'TERMINAL'=>'1','CURRENCY_CODE'=>'978'];
$journal=['PAYLOAD_HASH'=>$hash,'IMPORT'=>'15.00','RESPONSE_CODE'=>'0190','STATUS'=>'CAPTURED'];
$fixtures=['redsys_notifications'=>[$notice],'redsys_callback_queue'=>[],'redsys_signed_callback_evidence'=>[$journal],'shared_recipient_payment_request'=>[$request],'redsys_payment_intent'=>[$intent],'payment_transaction'=>[],'payment_external_receipt_claim'=>[],'course_payment_fiscal_link'=>[]];
$read=static fn(array $f,?array $i=null,bool $locked=true)=>(new Repo())->isFinalScopedDeclineForInvoice(new ScopeDb($f,$locked),$op,$idpag,$i??$intent);
verify($read($fixtures),'exact signed refusal allows normal revalidation');
$f=$fixtures;$f['redsys_callback_queue']=[['UUID_INTENT'=>$uuid,'NOTIFICATION_ID'=>4,'STATUS'=>'REJECTED','UUID_PAYMENT'=>null,'UUID_FACTURA'=>null]];verify($read($f),'matching rejected queue is not an allocation');
foreach(['redsys_notifications','redsys_signed_callback_evidence','shared_recipient_payment_request'] as $table){$f=$fixtures;$f[$table]=[];verify(blocked(fn()=>$read($f)),"missing $table blocks");}
foreach(['payment_transaction','payment_external_receipt_claim','course_payment_fiscal_link'] as $table){$f=$fixtures;$f[$table]=[['EXISTS'=>1]];verify(blocked(fn()=>$read($f)),"existing $table blocks");}
$f=$fixtures;$f['redsys_signed_callback_evidence'][]=$journal+['ID'=>2];verify(blocked(fn()=>$read($f)),'contradictory or duplicate signed journal blocks');
foreach(['RESPONSE_CODE'=>'9999','STATUS'=>'VALIDATED','SIGNATURE_VALID'=>0,'TERMINAL'=>'2','CURRENCY_CODE'=>'840','IMPORT'=>'14.00','IDPAG'=>702,'DS_ORDER'=>'123456789013'] as $key=>$value){$f=$fixtures;$f['redsys_notifications'][0][$key]=$value;verify(blocked(fn()=>$read($f)),"wrong $key blocks");}
$f=$fixtures;$f['redsys_callback_queue']=[['UUID_INTENT'=>$uuid,'NOTIFICATION_ID'=>4,'STATUS'=>'PROCESSED','UUID_PAYMENT'=>$uuid]];verify(blocked(fn()=>$read($f)),'processed callback blocks');
$f=$fixtures;$f['shared_recipient_payment_request'][0]['REQUEST_SHA256']=str_repeat('c',64);verify(blocked(fn()=>$read($f)),'changed request hash blocks');
$i=$intent;$i['STATUS']='REVIEW';verify(blocked(fn()=>$read($fixtures,$i)),'REVIEW is not refusal');
$i=$intent;$i['STATUS']='CANCELLED';verify(blocked(fn()=>$read($fixtures,$i)),'CANCELLED alone is not refusal');
verify(blocked(fn()=>$read($fixtures,$intent,false)),'unlocked read blocks');
putenv('SIF_ENV=production');verify(blocked(fn()=>$read($fixtures)),'production remains excluded');
