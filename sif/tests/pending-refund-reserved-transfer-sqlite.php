<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
use Prisma\Sif\Service\PendingRefundReservedTransferProof as Proof;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
require dirname(__DIR__).'/src/autoload.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) exit(77);

// Real FAC044 proof/closure SQL; synthetic movements and projection
// audit rows, SQLite lock grammar only. Not a real transfer or MySQL QA.
final class ReservedTransferFixture extends PDO {
    private bool $mysqlMetadata=false;
    private array $locks=[];
    // Synthetic session metadata and named locks only; SQL and commits use actual PDO SQLite.
    public function emulateMysql(string $database,int $session):void {
        $this->mysqlMetadata=true;
        @$this->sqliteCreateFunction('DATABASE',static fn()=>$database,0);
        @$this->sqliteCreateFunction('CONNECTION_ID',static fn()=>$session,0);
        @$this->sqliteCreateFunction('JSON_UNQUOTE',static fn($value)=>$value,1);
        @$this->sqliteCreateFunction('IS_USED_LOCK',fn($key)=>isset($this->locks[$key])?$session:null,1);
        @$this->sqliteCreateFunction('GET_LOCK',function($key,$seconds){
            if (isset($this->locks[$key])) return 0;
            $this->locks[$key]=true;return 1;
        },2);
        @$this->sqliteCreateFunction('RELEASE_LOCK',function($key){
            if (!isset($this->locks[$key])) return 0;
            unset($this->locks[$key]);return 1;
        },1);
    }
    public function locksEmpty():bool {return $this->locks===[];}
    public function getAttribute(int $attribute):mixed {
        if ($this->mysqlMetadata && $attribute===PDO::ATTR_DRIVER_NAME) return 'mysql';
        if ($this->mysqlMetadata && $attribute===PDO::ATTR_PERSISTENT) return false;
        return parent::getAttribute($attribute);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        // This fixture deliberately omits optional historical fiscal views.
        if (str_starts_with($query,'SELECT TABLE_NAME FROM information_schema.')) $query='SELECT NULL WHERE 0';
        return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        if ($this->mysqlMetadata && str_contains($sql,'information_schema.TABLES'))
            $sql="SELECT 'InnoDB' AS ENGINE";
        return parent::prepare(str_replace(['INSERT IGNORE',' FOR UPDATE NOWAIT',' FOR UPDATE'],['INSERT OR IGNORE','',''],$sql),$options);
    }
}
function check(bool $valid):void {if (!$valid) throw new RuntimeException('Unexpected FAC044 transfer result');}
function reject(Closure $work):void {
    try {$work();} catch (DomainException) {return;}
    throw new RuntimeException('Invalid reserved transfer accepted');
}
foreach (['SIF_ENV=development','SIF_PENDING_REFUNDS_DEV=1','SIF_PENDING_REFUNDS_WRITE_DEV=1'] as $entry) putenv($entry);
$db=new ReservedTransferFixture('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
@$db->sqliteCreateFunction('DATEDIFF',static fn($a,$b)=>1,2);
$db->exec('CREATE TABLE enrollment_payment_flow_lock(SOURCE_TYPE TEXT,SOURCE_ID INTEGER,PRIMARY KEY(SOURCE_TYPE,SOURCE_ID))');
$db->exec('CREATE TABLE pending_refund_case(case_id TEXT PRIMARY KEY,version INTEGER,display_json TEXT,state TEXT,
    requested_cents INTEGER,authorized_cents INTEGER,confirmed_cents INTEGER,reserved_cents INTEGER,created_at TEXT)');
$db->exec('CREATE TABLE pending_refund_access(case_id TEXT,actor_id TEXT,can_manage INTEGER,can_decide INTEGER)');
$db->exec('CREATE TABLE pending_refund_lot(case_id TEXT,enrollment_id INTEGER,lot_uuid TEXT,reserved_cents INTEGER)');
$db->exec('CREATE TABLE notification_outbox(UUID_NOTIFICATION TEXT PRIMARY KEY,IDEMPOTENCY_KEY TEXT UNIQUE,
    TEMPLATE_CODE TEXT,TEMPLATE_VERSION TEXT,RECIPIENT_TYPE TEXT,RECIPIENT_HASH TEXT,PAYLOAD_JSON TEXT,
    UUID_FACTURA TEXT,UUID_PAYMENT TEXT,STATUS TEXT,CORRELATION_ID TEXT,CANCEL_REASON TEXT)');
$db->exec('CREATE TABLE pending_refund_event(case_id TEXT,version INTEGER,actor_id TEXT,actor_name TEXT,
    action_name TEXT,reason TEXT,allocation_json TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(case_id,version))');
$db->exec('CREATE TABLE enrollment_fund_movement(UUID_MOVEMENT TEXT PRIMARY KEY,MOVEMENT_TYPE TEXT,UUID_OPERATION TEXT,
    CURRENCY TEXT,ID_INSC_ORIGEN INTEGER,ID_INSC_DESTI INTEGER,IMPORT TEXT,SOURCE_UUID_FACTURA TEXT,
    DESTINATION_UUID_FACTURA TEXT,REVERSES_UUID_MOVEMENT TEXT)');
$db->exec('CREATE TABLE enrollment_fund_movement_provenance(ID INTEGER PRIMARY KEY,UUID_MOVEMENT TEXT,
    UUID_SOURCE_MOVEMENT TEXT,IMPORT TEXT,RELATION_TYPE TEXT)');
$db->exec('CREATE TABLE sif_audit_event(ID INTEGER PRIMARY KEY,UUID_EVENT TEXT,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,
    CORRELATION_ID TEXT,ACTION TEXT,RESULT TEXT,CAUSATION_ID TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT)');
$id='11111111-1111-4111-8111-111111111111';$operation='22222222-2222-4222-8222-222222222222';
$lotA='33333333-3333-4333-8333-333333333333';$lotB='44444444-4444-4444-8444-444444444444';
$moveA='55555555-5555-4555-8555-555555555555';$moveB='66666666-6666-4666-8666-666666666666';
$parts=[$lotA=>4000,$lotB=>2500];$roots=[$lotA=>$lotA,$lotB=>$lotB];
$baseline=[42=>['idpag'=>73,'before_cents'=>10000],44=>['idpag'=>74,'before_cents'=>0]];
$effects=[['movement_uuid'=>$moveA,'origin'=>42,'destination'=>44,'cents'=>4000],
    ['movement_uuid'=>$moveB,'origin'=>42,'destination'=>44,'cents'=>2500]];
$plan=Projection::plan('TRANSFER',$effects,$baseline);
$proof=Proof::allocation($id,2,42,44,$operation,$parts,$roots,$baseline,$plan);
check($proof['transferred_cents']===6500 && Proof::decode(array_reverse($proof,true))===$proof);
reject(fn()=>Proof::decode($proof+['event'=>'extra']));
check($proof['schema']==='FAC044_COURSE_CANCELLATION_TRANSFER_V1');
// #2210 owns a different selected/remaining allocation protocol. Never
// silently interpret that schema as this full-residual/ACK contract.
reject(fn()=>Proof::decode(array_replace($proof,['schema'=>'FAC044_RESERVED_TRANSFER_V1'])));
reject(fn()=>Proof::allocation($id,2,42,44,$operation,[$lotA=>4000],[$lotA=>$lotA],$baseline,$plan));
reject(fn()=>Proof::allocation($id,2,42,44,$operation,$parts,$roots,[42=>['idpag'=>71,'before_cents'=>10000],44=>$baseline[44]],$plan));
$scope=['case_id'=>$id,'case_version'=>2,'parts'=>$parts,'change_discount_percent'=>25];
$approved=['schema'=>'FAC044_RESERVED_TRANSFER_EXECUTION_V1','approved'=>true,'scope'=>$scope,
    'fiscal_resolved'=>true,'requires_invoice_scope'=>false,'approval_ref'=>'actual-owner-proof','executable'=>true];
Cases::assertReservedTransferApproval($scope,$approved);
reject(fn()=>Cases::assertReservedTransferApproval($scope,array_diff_key($approved,['executable'=>true])));
foreach (['approved'=>false,'fiscal_resolved'=>false,'requires_invoice_scope'=>true,'executable'=>false,
    'ownership_review_only'=>true,'scope'=>$scope+['event'=>'extra']] as $field=>$bad)
    reject(fn()=>Cases::assertReservedTransferApproval($scope,array_replace($approved,[$field=>$bad])));
$movement=$db->prepare("INSERT INTO enrollment_fund_movement VALUES (?,'INTERNAL_TRANSFER',?,'EUR',42,44,?,NULL,NULL,NULL)");
$edge=$db->prepare("INSERT INTO enrollment_fund_movement_provenance(UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,IMPORT,RELATION_TYPE)
    VALUES(?,?,?,'CONSUMES')");
foreach ([[$moveA,$lotA,'40.00'],[$moveB,$lotB,'25.00']] as [$m,$l,$n]) {
    $movement->execute([$m,$operation,$n]);$edge->execute([$m,$l,$n]);
}
$display=['reference'=>'R1','student'=>'Fixture','dni'=>'TEST','course'=>'Curs','course_code'=>'TEST',
    'origin'=>'Anul·lació de curs','enrollment_ids'=>[42],'resolution'=>'TRANSFER_PROJECTION_PENDING',
    'destination_enrollment_id'=>44,'transferred_cents'=>6500,'invoices'=>[],'charges'=>[]];
$db->prepare("INSERT INTO pending_refund_case VALUES(?,3,?,'REVIEW',6500,0,0,0,CURRENT_DATE)")
    ->execute([$id,json_encode($display,JSON_THROW_ON_ERROR)]);
$db->prepare('INSERT INTO pending_refund_access VALUES (?,\'editor\',1,1),(?,\'readonly\',0,0)')->execute([$id,$id]);
$lots=$db->prepare('INSERT INTO pending_refund_lot VALUES (?,42,?,0)');
foreach (array_keys($parts) as $lot) $lots->execute([$id,$lot]);
$journal=$db->prepare("INSERT INTO sif_audit_event(UUID_EVENT,RESOURCE_TYPE,RESOURCE_ID,CORRELATION_ID,ACTION,RESULT,
    CAUSATION_ID,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON) VALUES(?,'TRANSITIONAL_FUND_PROJECTION',?,?,?,?,?,NULL,?,?)");
$prepared=[];$acks=[];
foreach ([42,44] as $i) {
    $prepared[$i]=sprintf('77777777-7777-4777-8777-%012d',$i);
    $acks[$i]=sprintf('88888888-8888-4888-8888-%012d',$i);
}
$add=static function(int $id,bool $ack)use($journal,$prepared,$acks,$plan):void {
    $journal->execute([$ack?$acks[$id]:$prepared[$id],(string)$id,$plan['operation'],
        $ack?'FUND_PROJECTION_ACK':'FUND_PROJECTION_PREPARED',$ack?'APPLIED':'PENDING',
        $ack?$prepared[$id]:null,$plan['sha256'],json_encode($plan,JSON_THROW_ON_ERROR)]);
};
$service=new Cases($db);
$db->beginTransaction();
// Exercise the real event/outbox write with synthetic already-recorded effect.
(new ReflectionMethod(Cases::class,'event'))->invoke($service,$id,3,'editor','Gestió',
    'transfer_pending','Traspàs registrat',$proof);

$finish=fn(string $who='editor',int $version=3,string $reason='ACK verificat')=>
    $service->finalizeReservedTransfer($who,'Gestió',$id,$version,$reason);
reject(fn()=>Proof::verify($db,$proof)); // No PREPARE.
reject($finish);
$discover=fn(string $who='editor',int $version=3,bool $locked=true)=>
    $service->transferRecoveryContext($who,$id,$version,$locked);
reject($discover);
$add(42,false);$add(44,false);
check(Proof::verify($db,$proof)==='PENDING');
check($discover()===['proof'=>$proof,'status'=>'PENDING']);
check($discover('editor',3,false)===$discover());
foreach (['readonly','absent'] as $who) reject(fn()=>$discover($who));
foreach ([1,2,4,5] as $v) reject(fn()=>$discover('editor',$v));

check($service->page('editor','')['cases'][0]['transfer_projection_status']==='PENDING');
$contextual=$service->page('editor','',true)['cases'][0];
check($contextual['transfer_resolution']==='TRANSFER_PROJECTION_PENDING'
    && $contextual['transferred_cents']===6500 && $contextual['transfer_projection_status']==='PENDING'
    && !isset($contextual['history']) && !isset($contextual['destination_enrollment_id']));
check($service->page('editor','')['cases'][0]['history'][0]['transfer_projection_status']==='PENDING');
reject($finish);
$add(42,true);reject(fn()=>Proof::verify($db,$proof));reject($finish);reject($discover);
$add(44,true);check(Proof::verify($db,$proof)==='ACKNOWLEDGED');
check($discover()===['proof'=>$proof,'status'=>'ACKNOWLEDGED']);
reject(fn()=>$finish('readonly'));reject(fn()=>$finish('absent'));
reject(fn()=>$finish('editor',2));
foreach ([
    "UPDATE enrollment_fund_movement SET IMPORT='41.00' WHERE UUID_MOVEMENT='$moveA'",
    "UPDATE enrollment_fund_movement SET ID_INSC_DESTI=45 WHERE UUID_MOVEMENT='$moveA'",
    "UPDATE enrollment_fund_movement SET UUID_OPERATION='$id' WHERE UUID_MOVEMENT='$moveA'",
    "UPDATE enrollment_fund_movement_provenance SET UUID_SOURCE_MOVEMENT='$lotB' WHERE UUID_MOVEMENT='$moveA'",
    "INSERT INTO enrollment_fund_movement VALUES('$id','REVERSAL',NULL,'EUR',44,42,'40.00',NULL,NULL,'$moveA')",
    "UPDATE sif_audit_event SET CAUSATION_ID='$id' WHERE UUID_EVENT='{$acks[42]}'",
] as $change) {
    $db->exec('SAVEPOINT mutation');$db->exec($change);reject($finish);reject($discover);
    $db->exec('ROLLBACK TO mutation');$db->exec('RELEASE mutation');
}
foreach ([
    "UPDATE pending_refund_case SET reserved_cents=1 WHERE case_id='$id'",
    "UPDATE pending_refund_lot SET reserved_cents=1 WHERE case_id='$id'",
    "UPDATE pending_refund_case SET state='CANCELLED' WHERE case_id='$id'",
    "UPDATE pending_refund_access SET can_manage=0 WHERE case_id='$id' AND actor_id='editor'",
] as $change) {
    $db->exec('SAVEPOINT mutation');$db->exec($change);reject($discover);
    $db->exec('ROLLBACK TO mutation');$db->exec('RELEASE mutation');
}
$finish();$finish();reject(fn()=>$finish('editor',3,'Changed reason'));
check($discover()===['proof'=>$proof,'status'=>'ACKNOWLEDGED']);
reject(fn()=>$discover('editor',4));
$notices=$db->query('SELECT * FROM notification_outbox ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC);
check(count($notices)===2);
foreach (['transfer_pending','transfer_confirmed'] as $i=>$action) {
    check($notices[$i]['TEMPLATE_CODE']==='REFUND_TRANSFER_INTRA' && $notices[$i]['STATUS']==='PENDING');
    [$notice,$target]=\Prisma\Sif\Service\PendingRefundIncidentNotice::source($db,$notices[$i],true);
    check($target==='intranet' && $notice['action_name']===$action && $notice['version']===$i+3);
}

$closed=$service->page('editor','')['cases'][0];
check($closed['state']==='CANCELLED' && $closed['resolution']==='TRANSFERRED'
    && $closed['confirmed_cents']===0 && $closed['reserved_cents']===0 && $closed['transfer_projection_status']==='ACKNOWLEDGED'
    && count($closed['history'])===2 && $closed['version']===4);
$contextual=$service->page('editor','',true)['cases'][0];
check($contextual['state']==='CANCELLED' && $contextual['transfer_resolution']==='TRANSFERRED'
    && $contextual['transferred_cents']===6500 && $contextual['transfer_projection_status']==='ACKNOWLEDGED');
check($service->page('absent','')['cases']===[] && $service->page('absent','',true)['cases']===[]);
check(!str_contains(json_encode($closed,JSON_THROW_ON_ERROR),$plan['operation']));
$db->rollBack();
// Execute the actual shared projector's two-transaction WEB CAS and causal ACK
// through the new FAC044 recovery entry point. The starting transfers and
// receipts are synthetic persisted effects; no money writer is invoked.
$db->emulateMysql('sif_dev',101);
$web=new ReservedTransferFixture('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$web->emulateMysql('web_dev',202);
$web->exec('CREATE TABLE inscripcions(ID INTEGER PRIMARY KEY,IDPAG INTEGER,TIPUS_INSC TEXT,PAGAMENT TEXT,
    A_PAGAR TEXT,`INSC CURS` TEXT,`DATA PAG` TEXT)');
$web->exec("INSERT INTO inscripcions VALUES(42,73,'I','100.00','100.00','X','2026-12-01'),(44,74,'I','0.00','65.00','0',NULL)");
$db->exec('CREATE TABLE commercial_operation(UUID_OPERATION TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,PRICE_SNAPSHOT_JSON TEXT)');
$db->exec('CREATE TABLE discount_validation(UUID_OPERATION TEXT,DISCOUNT_TYPE TEXT)');
$db->exec('ALTER TABLE enrollment_fund_movement ADD COLUMN ID INTEGER');
$db->exec('UPDATE enrollment_fund_movement SET ID=rowid');
$charge=$db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,CURRENCY,ID_INSC_DESTI,IMPORT,ID)
    VALUES(?,'EXTERNAL_ALLOCATION','EUR',42,?,?)");
$charge->execute([$lotA,'40.00',3]);$charge->execute([$lotB,'60.00',4]);
foreach (['REQUEST_ID','SOURCE_ENVIRONMENT','SOURCE_CHANNEL','ACTOR_TYPE','ACTOR_ID','ACTOR_ROLE','REASON_CODE','ERROR_CODE','OCCURRED_AT'] as $col)
    $db->exec("ALTER TABLE sif_audit_event ADD COLUMN $col TEXT");
$db->beginTransaction();
(new ReflectionMethod(Cases::class,'event'))->invoke($service,$id,3,'editor','Gestió','transfer_pending','Traspàs registrat',$proof);
$add(42,false);$add(44,false);$db->commit();
putenv('SIF_PENDING_REFUNDS_RECONCILE_DEV=1');putenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV=1');
$identity=['actor_id'=>'editor','roles'=>['FAC044_READ','FAC044_WRITE'],'request_id'=>'test-recover-transfer'];
$gateCalls=0;
$gate=static function(PDO $s,PDO $w,array $scope)use(&$gateCalls,$db,$web,$plan):bool {
    ++$gateCalls;
    check($s===$db && $w===$web && $s->inTransaction() && $w->inTransaction() && $scope===$plan);
    return true; // Fixture only; no real cross-channel guarantee.
};
$recover=static fn(array $actor,Closure $fence,int $v=3,?Closure $held=null)=>Cases::recoverReservedTransfer($db,$web,$id,$v,$actor,[], $fence,$held);
$balances=static fn()=>array_column($web->query('SELECT PAGAMENT FROM inscripcions ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC),'PAGAMENT');
$ackCount=static fn()=>(int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FUND_PROJECTION_ACK'")->fetchColumn();
reject(fn()=>$recover(array_replace($identity,['actor_id'=>'readonly']),$gate));
reject(fn()=>$recover($identity,static fn()=>false));
check($gateCalls===0 && $balances()===['100.00','0.00'] && $ackCount()===0 && $db->locksEmpty());
reject(fn()=>$recover($identity,static function()use($db):bool {
    $db->exec("UPDATE pending_refund_access SET can_manage=0 WHERE actor_id='editor'");return true;
}));
check($balances()===['100.00','0.00'] && $ackCount()===0 && $db->locksEmpty());
$web->exec("UPDATE inscripcions SET PAGAMENT='35.00' WHERE ID=42");
reject(fn()=>$recover($identity,$gate));
check($balances()===['35.00','0.00'] && $ackCount()===0 && $db->locksEmpty());
$web->exec("UPDATE inscripcions SET PAGAMENT='100.00' WHERE ID=42");
// Gate ON refuses a one-shot owner on the original pending operation.
putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=1');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
putenv('SIF_AEAT_ENABLED=0');
putenv('SIF_FISCAL_QR_ENABLED=0');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
$ordinaryCalls=0;
$ordinary=static function(Closure $checkpoint)use(&$ordinaryCalls):array {
    ++$ordinaryCalls;$checkpoint();return ['ok'=>true];
};
$ordinaryAttempt=static fn()=>Prisma\Sif\Service\TransitionalProjectionIngress::runOrdinary($db,$web,42,$ordinary);
reject($ordinaryAttempt); // pending journal stops ordinary WEB writers before callback
check($ordinaryCalls===0 && $db->locksEmpty() && !$db->inTransaction());
// PACK/GRUP and recipient-scoped shared receipts must reject before any WEB
// write or legacy fiscal read when any member of their family is pending.
$family=[['source_type'=>'INSCRIPCIO','source_id'=>'44'],['source_type'=>'INSCRIPCIO','source_id'=>'42']];
$legacy=new \Prisma\Sif\Service\LegacySyncService(new \Prisma\Sif\Repository\LegacySyncRepository());
reject(fn()=>$legacy->syncGroupPaymentProjection($db,$web,$family,'100.00','2026-12-21',73,$id));
reject(fn()=>$legacy->syncPackFullPayment($db,$web,$family,'2026-12-21',$id,$lotA));
$db->exec('ALTER TABLE commercial_operation ADD COLUMN NET_AMOUNT TEXT');
$db->exec('CREATE TABLE commercial_operation_line(UUID_OPERATION TEXT,ORDRE INTEGER,SNAPSHOT_JSON TEXT,NET_AMOUNT TEXT)');
$db->exec('CREATE TABLE payment_transaction(UUID_PAYMENT TEXT,IDEMPOTENCY_KEY TEXT,ESTAT TEXT,TIPUS_MOVIMENT TEXT,DS_ORDER TEXT,IDPAG INTEGER)');
$db->prepare("INSERT INTO commercial_operation VALUES(?,'GRUP_INVOICE','IDPAG:73','{}','100.00')")->execute([$operation]);
$line=$db->prepare('INSERT INTO commercial_operation_line VALUES(?,?,?,?)');
foreach ([44=>['1','65.00'],42=>['2','35.00']] as $member=>[$ord,$amount]) {
    $line->execute([$operation,$ord,json_encode(['source_id'=>(string)$member,'source_type'=>'INSCRIPCIO']),$amount]);
}
$db->prepare("INSERT INTO payment_transaction VALUES(?,'fixture','CONFIRMED','CHARGE','order',73)")->execute([$lotA]);
$shared=new \Prisma\Sif\Service\SharedReceiptLegacyProjectionService();
reject(fn()=>$shared->sync($db,$web,['uuid_operation'=>$operation,'ds_order'=>'order','source_type'=>'GRUP','idpag'=>73,'movement_date'=>'2026-12-21']));
check($balances()===['100.00','0.00'] && $db->locksEmpty() && !$db->inTransaction() && !$web->inTransaction());
reject(fn()=>$recover($identity,$gate));
check($balances()===['100.00','0.00'] && $ackCount()===0 && $db->locksEmpty());
$checks=0;
$held=static function(PDO $s,PDO $w,array $scope)use(&$checks,$db,$web,$plan):bool {
    check($s===$db && $w===$web && $scope===$plan);
    ++$checks;
    return $checks<2; // fail after WEB CAS but before COMMIT
};
reject(fn()=>$recover($identity,$gate,3,$held));
check($checks===2 && $balances()===['100.00','0.00'] && $ackCount()===0 && $db->locksEmpty());
$checks=0;
$held=static function(PDO $s,PDO $w,array $scope)use(&$checks,$db,$web,$plan):bool {
    check($s===$db && $w===$web && $scope===$plan);
    ++$checks;
    return $w->inTransaction(); // fail immediately after durable WEB COMMIT
};
$failed=false;
try {$recover($identity,$gate,3,$held);} catch (RuntimeException) {$failed=true;}
check($failed && $checks===3 && $balances()===['35.00','65.00'] && $ackCount()===0
    && $db->locksEmpty() && !$db->inTransaction() && !$web->inTransaction());
$held=static fn(PDO $s,PDO $w,array $scope):bool=>$s===$db && $w===$web && $scope===$plan;
// Deliberately fail the SIF ACK after WEB commit. Recovery must not attempt
// another transfer or subtract 65 EUR a second time.
$db->exec("CREATE TRIGGER fail_ack BEFORE INSERT ON sif_audit_event WHEN NEW.ACTION='FUND_PROJECTION_ACK'
    BEGIN SELECT RAISE(ABORT,'fixture ACK failure'); END");
$failed=false;
try {$recover($identity,$gate,3,$held);} catch (RuntimeException) {$failed=true;}
check($failed && $balances()===['35.00','65.00'] && $ackCount()===0 && $db->locksEmpty()
    && !$db->inTransaction() && !$web->inTransaction());
$db->exec('DROP TRIGGER fail_ack');
check($recover($identity,$gate,3,$held)===['status'=>'ACKNOWLEDGED']);
check($balances()===['35.00','65.00'] && $ackCount()===2 && $db->locksEmpty());
// Once the exact ACK exists, the shared ingress admits the original ordinary
// writer again, still under CURS. Complete the synthetic refund-history schema.
$db->exec('ALTER TABLE enrollment_fund_movement ADD COLUMN UUID_PAYMENT TEXT');
$db->exec('ALTER TABLE enrollment_fund_movement ADD COLUMN CORRELATION_ID TEXT');
$db->exec('ALTER TABLE enrollment_fund_movement ADD COLUMN IDEMPOTENCY_KEY TEXT');
check($ordinaryAttempt()===['ok'=>true] && $ordinaryCalls===1 && $db->locksEmpty());
// Multiple locks are always ordered and held through WEB COMMIT; a preheld
// second lock refuses the whole family without leaking the first lock.
$ingress=\Prisma\Sif\Service\TransitionalProjectionIngress::class;
$ran=0;
$multi=static function(Closure $checkpoint)use($db,$web,&$ran,$ingress):array {
    ++$ran;
    foreach ([42,44] as $i) {
        $q=$db->prepare('SELECT IS_USED_LOCK(?)');$q->execute([$ingress::lockName($i)]);
        check((int)$q->fetchColumn()===101);
    }
    $web->beginTransaction();$checkpoint();$web->commit();$checkpoint();
    return ['ok'=>true];
};
check($ingress::runOrdinaryScope($db,$web,[44,42],$multi)===['ok'=>true] && $ran===1 && $db->locksEmpty());
$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$ingress::lockName(44)]);check((int)$q->fetchColumn()===1);
try {
    $ingress::runOrdinaryScope($db,$web,[44,42],$multi);
    throw new LogicException('Borrowed scope accepted');
} catch (\Prisma\Sif\Exception\SifException) {}
$q=$db->prepare('SELECT IS_USED_LOCK(?)');$q->execute([$ingress::lockName(42)]);check($q->fetchColumn()===null);
$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$ingress::lockName(44)]);check((int)$q->fetchColumn()===1);
check($ran===1 && $db->locksEmpty());
reject(fn()=>$ingress::runOrdinaryScope($db,$web,[42,42],$multi));


$priorCalls=$gateCalls;
check($recover($identity,$gate)===['status'=>'ACKNOWLEDGED'] && $gateCalls===$priorCalls);
check((int)$db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn()===4);
$db->beginTransaction();$finish();$db->commit();
check($recover($identity,$gate)===['status'=>'ACKNOWLEDGED'] && $gateCalls===$priorCalls);
reject(fn()=>$recover($identity,$gate,4));
check($ackCount()===2 && (int)$db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn()===2);
// Exercise a real admitted legacy GRUP WEB transaction. An extra M row
// with the same IDPAG but no fiscal relation must never be touched.
$db->exec('CREATE TABLE factura(UUID_FACTURA TEXT,TOTAL TEXT,ESTAT_FACTURA TEXT)');
$db->exec('CREATE TABLE fact_rels(UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,RELATION_TYPE TEXT)');
$db->exec('CREATE TABLE factura_linia(UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT)');
$db->exec('CREATE TABLE payment_allocation(ID INTEGER PRIMARY KEY,UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT TEXT)');
$db->exec("INSERT INTO factura VALUES('g-invoice','100.00','ISSUED')");
$db->exec("INSERT INTO fact_rels VALUES('g-invoice','INSCRIPCIO','51','ORIGIN'),('g-invoice','INSCRIPCIO','52','ORIGIN')");
$db->exec("INSERT INTO factura_linia VALUES('g-invoice','INSCRIPCIO','51'),('g-invoice','INSCRIPCIO','52')");
$db->exec("INSERT INTO payment_transaction VALUES('g-charge','fixture','CONFIRMED','CHARGE','g-order',950)");
$db->exec("INSERT INTO payment_allocation VALUES(1,'g-charge','g-invoice','100.00')");
$web->exec("INSERT INTO inscripcions VALUES(51,950,'G','0.00','35.00','M',NULL),
    (52,950,'G','0.00','65.00','M',NULL),(53,950,'G','0.00','99.00','M',NULL)");
$group=[['source_type'=>'INSCRIPCIO','source_id'=>'52'],['source_type'=>'INSCRIPCIO','source_id'=>'51']];
try {
    $legacy->syncGroupPaymentProjection($db,$web,[$group[1]],'100.00','2026-12-21',950,'g-invoice');
    throw new LogicException('Incomplete fiscal family accepted');
} catch (\Prisma\Sif\Exception\SifException) {}
$legacy->syncGroupPaymentProjection($db,$web,$group,'1.00','2026-12-21',950,'g-invoice');
$groupRows=$web->query('SELECT PAGAMENT,`INSC CURS` FROM inscripcions WHERE ID>=51 ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
check($groupRows===[['PAGAMENT'=>'35.00','INSC CURS'=>'1'],['PAGAMENT'=>'65.00','INSC CURS'=>'1'],
    ['PAGAMENT'=>'0.00','INSC CURS'=>'M']] && $db->locksEmpty());
$legacy->syncGroupPaymentProjection($db,$web,$group,'100.00','2026-12-21',950,'g-invoice');
check($web->query('SELECT PAGAMENT,`INSC CURS` FROM inscripcions WHERE ID>=51 ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC)===$groupRows);
echo "PASS FAC044 reserved transfer exact provenance, ACL, two-PDO recovery, WEB commit/ACK retry, notices and idempotent closure (SQLite fixture)\n";
