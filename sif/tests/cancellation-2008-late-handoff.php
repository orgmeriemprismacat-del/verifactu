<?php
declare(strict_types=1);

use Prisma\Sif\Service\{CancellationLateReceiptHandoff as H,PendingRefundDirectRequest};

require_once dirname(__DIR__).'/src/Service/CancellationLateReceiptHandoff.php';
require_once dirname(__DIR__).'/src/Service/PendingRefundDirectRequest.php';

$checks=0;
function check(bool $valid):void {
    global $checks;
    if (!$valid) throw new RuntimeException('check failed #'.($checks+1));
    $checks++;
}
function rejects(callable $fn):void {
    try {$fn();} catch (DomainException) {check(true);return;}
    throw new RuntimeException('Expected REVIEW rejection');
}
$order='1234aBc';
$id=20;$idpag=60;$uuid='aaaaaaaa-1111-2222-3333-444444444444';
$intentId='bbbbbbbb-1111-2222-3333-444444444444';
$request='CANCEL-'.str_repeat('c',32);
$hash=hash('sha256','signedParameters');
$signed=['schema'=>'REDSYS_SIGNED_CALLBACK/1','ds_order'=>$order,'amount'=>'100.00',
    'response_code'=>'0000','currency'=>'EUR','terminal'=>'001','signature_version'=>'HMAC_SHA512_V2',
    'merchant_parameters'=>'signedParameters','signed_parameters_sha256'=>$hash,
    'merchant_code'=>'fixture','received_signature'=>'synthetic-test-signature'];
$source=['enrollment_id'=>$id,'idpag'=>$idpag,'state'=>'X'];
$journal=['request_id'=>$request,'phase'=>'COMPLETE'];
$case=['REQUEST_ID'=>$request,'ENROLLMENT_ID'=>$id,'STATE'=>'COMPLETED','CREATED_AT'=>'2026-12-19 10:00:00.000000'];
$intent=['DS_ORDER'=>$order,'IDPAG'=>$idpag,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>(string)$id,
    'UUID_INTENT'=>$intentId,'TERMINAL'=>'001','CURRENCY'=>'EUR','EXPECTED_AMOUNT'=>'100.00',
    'SNAPSHOT_JSON'=>json_encode(['inscription'=>['ID'=>$id],'payment'=>['idpag'=>$idpag]])];
$notification=['ID'=>90,'DS_ORDER'=>$order,'IDPAG'=>$idpag,'CURRENCY_CODE'=>'978','SIGNATURE_VALID'=>1,
    'RESPONSE_CODE'=>'0000','PAYLOAD_HASH'=>$hash,'TERMINAL'=>'001','SIGNATURE_VERSION'=>'HMAC_SHA512_V2',
    'IMPORT'=>'100.00','STATUS'=>'REVIEW'];
$evidence=['DS_ORDER'=>$order,'PAYLOAD_HASH'=>$hash,'RESPONSE_CODE'=>'0000','STATUS'=>'REVIEW_REQUIRED',
    'IMPORT'=>'100.00','SIGNATURE_VERSION'=>'HMAC_SHA512_V2','SIGNED_PAYLOAD_JSON'=>json_encode($signed),
    'CREATED_AT'=>'2026-12-19 10:00:01.000000'];
$incident=['TIPUS_INCIDENCIA'=>'REDSYS_CALLBACK_LATE_AUTHORIZED','SOURCE_TYPE'=>'CURS','SOURCE_ID'=>(string)$id,
    'DETAILS'=>json_encode(['ds_order'=>$order,'uuid_intent'=>$intentId,'source_type'=>'CURS','source_id'=>(string)$id])];
$payment=['UUID_PAYMENT'=>$uuid,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','METODE'=>'REDSYS',
    'DS_ORDER'=>$order,'IDPAG'=>$idpag,'IMPORT'=>'100.00'];
$base=[$id,$order,$source,$journal,$case,$intent,$notification,$evidence,$incident,$payment];
$proof=H::prove(...$base);
check($proof['status']==='RECONCILED_CHARGE_REQUIRES_DECISION' && $proof['uuid_payment']===$uuid
    && $proof['amount_cents']===10000 && $proof['idpag']===$idpag);
$a=$base;$a[9]=null;
$unsettled=H::prove(...$a);
check($unsettled['status']==='SIGNED_RECEIPT_NOT_RECONCILED' && $unsettled['uuid_payment']===null);
foreach ([
    [2,'state','1'],[2,'idpag',61],[3,'phase','REVIEW'],[4,'STATE','ECONOMIC_FISCAL_APPLIED'],
    [4,'REQUEST_ID','different'],[5,'SOURCE_TYPE','PACK'],[5,'SOURCE_TYPE','GRUP'],[5,'SOURCE_TYPE','USOC'],
    [5,'DS_ORDER','1234ABC'],[5,'SOURCE_ID','21'],[5,'CURRENCY','USD'],[5,'EXPECTED_AMOUNT','99.00'],
    [6,'IDPAG',61],[6,'SIGNATURE_VALID',0],[6,'CURRENCY_CODE','840'],[6,'STATUS','ERROR'],
    [6,'RESPONSE_CODE','0100'],[6,'PAYLOAD_HASH',str_repeat('d',64)],[6,'TERMINAL','2'],
    [7,'STATUS','UNKNOWN'],[7,'IMPORT','100.01'],[7,'SIGNED_PAYLOAD_JSON','{}'],
    [7,'CREATED_AT','2026-12-19 09:59:59.000000'],[8,'SOURCE_ID','21'],[8,'DETAILS','{}'],
    [9,'ESTAT','PENDING'],[9,'TIPUS_MOVIMENT','REFUND'],[9,'METODE','TRANSFERENCIA'],
    [9,'IDPAG',61],[9,'IMPORT','100.01'],[9,'DS_ORDER','1234ABC']
] as [$row,$field,$value]) {
    $a=$base;$a[$row][$field]=$value;rejects(static fn()=>H::prove(...$a));
}
$a=$base;$a[6]['STATUS']='VALIDATED';$a[7]['STATUS']='CAPTURED';
$a[8]=['NOTIFICATION_ID'=>90,'UUID_INTENT'=>$intentId,'STATUS'=>'INCIDENT',
    'LAST_ERROR'=>'REDSYS_CALLBACK_DURING_WITHDRAWAL: reconcile signed receipt before any settlement'];
check(H::prove(...$a)===$proof);
$a[8]['LAST_ERROR']='REDSYS_CALLBACK_AFTER_WITHDRAWAL: reconcile signed receipt before any settlement';
check(H::prove(...$a)===$proof);
$a[8]['LAST_ERROR']='Other unrelated issue';rejects(static fn()=>H::prove(...$a));
$a[8]['LAST_ERROR']='REDSYS_CALLBACK_AFTER_WITHDRAWAL: reconcile';$a[8]['NOTIFICATION_ID']=91;
rejects(static fn()=>H::prove(...$a));
$approval=['kind'=>'EXCESS','intent'=>'RETURN_REQUESTED','request_verified'=>true,
    'enrollment_id'=>$id,'uuid_payment'=>$uuid,'actor_id'=>'actor','case_id'=>'cccccccc-1111-2222-3333-444444444444',
    'request_id'=>'dddddddd-1111-2222-3333-444444444444','uuid_factura'=>'eeeeeeee-1111-2222-3333-444444444444',
    'line_id'=>12,'requested_cents'=>4000,'eligible_cents'=>10000,
    'display'=>['reason'=>'Independent request','charges'=>[[]]],
    'lots'=>['ffffffff-1111-2222-3333-444444444444'=>['enrollment_id'=>$id,'cents'=>4000]],
    'grants'=>[['actor_id'=>'actor','manage'=>true,'decide'=>false]],
    'cancellation_request_id'=>$request,'late_ds_order'=>$order,'late_payload_hash'=>$hash];
H::assertApprovedBinding($proof,$approval,$id,'actor');check(true);
rejects(static fn()=>H::assertApprovedBinding($unsettled,$approval,$id,'actor'));
foreach (['request_verified'=>false,'late_payload_hash'=>str_repeat('a',64),'late_ds_order'=>'1234ABC',
    'cancellation_request_id'=>'wrong','kind'=>'LATE','eligible_cents'=>10001,'actor_id'=>'different',
    'requested_cents'=>0,'grants'=>[]] as $field=>$value) {
    $b=$approval;$b[$field]=$value;
    rejects(static fn()=>H::assertApprovedBinding($proof,$b,$id,'actor'));
}
echo "PASS cancellation late handoff ($checks checks)\n";

// Exercise the actual locked reader with canonical repositories and
// deterministic session stubs (not a MySQL/concurrency certification).
require_once dirname(__DIR__).'/src/autoload.php';
final class LateReceiptStatement extends PDOStatement
{
    private mixed $value=null;
    public function __construct(private Closure $callback) {}
    public function execute(?array $params=null):bool {$this->value=($this->callback)($params??[]);return true;}
    public function fetchColumn(int $column=0):mixed {return $this->value;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->value;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,
        int $cursorOffset=0):mixed {return $this->value[0]??false;}
    public function closeCursor():bool {$this->value=null;return true;}
    public function errorCode():?string {return '00000';}
}
final class LateReceiptSession extends PDO
{
    public bool $tx=false,$held=false,$busy=false,$wrongDb=false,$failRelease=false;
    public int $commits=0,$rollbacks=0;
    public ?self $other=null;
    public function __construct(private string $schema,public array $fixture) {}
    public function getAttribute(int $attribute):mixed {
        return match($attribute) {PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_PERSISTENT=>false,
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,default=>throw new RuntimeException('unexpected attr')};
    }
    public function inTransaction():bool {return $this->tx;}
    public function beginTransaction():bool {$this->tx=true;return true;}
    public function rollBack():bool {$this->tx=false;$this->rollbacks++;return true;}
    public function commit():bool {$this->tx=false;$this->commits++;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return new LateReceiptStatement(function(array $args) use($query) {
            if ($query==='SELECT DATABASE()') return $this->wrongDb?'web_pre':$this->schema;
            if ($query==='SELECT CONNECTION_ID()') return $this->schema==='sif_dev'?10:20;
            if (str_contains($query,'GET_LOCK')) {
                if ($this->schema==='web_dev'&&!$this->other->held) throw new RuntimeException('wrong lock order');
                return $this->busy?0:(int)($this->held=true);
            }
            if (str_contains($query,'IS_USED_LOCK')) return (int)$this->held;
            if (str_contains($query,'RELEASE_LOCK')) {
                if ($this->failRelease) return 0;
                $this->held=false;return 1;
            }
            if (!$this->tx || !$this->other->tx || !$this->held || !$this->other->held) {
                throw new RuntimeException('read without both locks and both transactions');
            }
            if (str_contains($query,'enrollment_payment_flow_lock')) return str_starts_with($query,'INSERT')?true:'20';
            if (str_contains($query,'intra_course_cancellation_2008')) return [$this->fixture[3]];
            if (str_contains($query,'SELECT ID FROM inscripcions')) return ['20'];
            if (str_contains($query,'FROM inscripcions')) return [
                ['ID'=>20,'IDPAG'=>60,'TIPUS_INSC'=>'I','PAGAMENT'=>'100.00','A_PAGAR'=>'100.00','INSC CURS'=>'X']];
            if (str_contains($query,'enrollment_cancellation_case')) return [$this->fixture[4]];
            if (str_contains($query,"i.SOURCE_TYPE='INVOICE_COLLECTION'")) return [];
            if (str_contains($query,'redsys_payment_intent')) return [$this->fixture[5]];
            if (str_contains($query,'redsys_notifications')) return [$this->fixture[6]];
            if (str_contains($query,'redsys_signed_callback_evidence')) return [$this->fixture[7]];
            if (str_contains($query,'errors_verifactu')) return [$this->fixture[8]];
            if (str_contains($query,'payment_external_receipt_claim')) return [];
            if (str_contains($query,'payment_transaction')) return $this->fixture[9]===null?[]:[$this->fixture[9]];
            throw new RuntimeException('unexpected query');
        });
    }
}
$previous=getenv('SIF_ENV');$previousGate=getenv('SIF_CANCELLATION_2008_LATE_HANDOFF');
putenv('SIF_ENV=development');putenv('SIF_CANCELLATION_2008_LATE_HANDOFF=0');
try {
    $sif=new LateReceiptSession('sif_dev',$base);$web=new LateReceiptSession('web_dev',$base);
    $sif->other=$web;$web->other=$sif;$service=new H();
    $run=static fn()=>$service->inspect($sif,$web,20,$order);
    check($run()===$proof && !$sif->held && !$web->held && !$sif->tx && !$web->tx
        && $sif->commits===0 && $web->commits===0 && $sif->rollbacks===1 && $web->rollbacks===1);
    $sif->fixture[9]=null;
    check($run()===$unsettled && $sif->commits===0 && $sif->rollbacks===2);
    $sif->fixture[7]['IMPORT']='999.00';
    rejects($run);
    check(!$sif->held && !$web->held && !$sif->tx && !$web->tx && $sif->rollbacks===3);
    $web->busy=true;
    try {$run();throw new LogicException('Expected contention');}
    catch (RuntimeException $e) {check($e->getMessage()==='Cancellation WEB lock unavailable'&&!$sif->held&&!$web->held);}
    $web->busy=false;$sif->wrongDb=true;
    try {$run();throw new RuntimeException('Expected wrong physical DB');}
    catch (LogicException $e) {check($e->getMessage()==='Refund owner physical DEV context lost'&&!$sif->held);}
    $sif->wrongDb=false;
    $never=static fn()=>throw new RuntimeException('Disabled gate invoked provider');
    try {$service->reserve($sif,$web,20,$order,'actor','actor',$never,$never,$never);
        throw new RuntimeException('Expected disabled gate');}
    catch (LogicException $e) {check(!$sif->held&&!$web->held&&$sif->commits===0);}
} finally {
    putenv($previous===false?'SIF_ENV':'SIF_ENV='.$previous);
    putenv($previousGate===false?'SIF_CANCELLATION_2008_LATE_HANDOFF':'SIF_CANCELLATION_2008_LATE_HANDOFF='.$previousGate);
}
echo "PASS cancellation late handoff incl. locked reader ($checks checks)\n";
