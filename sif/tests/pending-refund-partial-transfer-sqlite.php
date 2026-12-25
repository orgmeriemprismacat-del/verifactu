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
        // This fixture deliberately has no optional historical fiscal views.
        if (str_starts_with($query,'SELECT TABLE_NAME FROM information_schema.')) $query='SELECT NULL WHERE 0';
        return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        if ($this->mysqlMetadata && str_contains($sql,'information_schema.TABLES'))
            $sql="SELECT 'InnoDB' AS ENGINE";
        return parent::prepare(str_replace(['INSERT IGNORE',' FOR UPDATE NOWAIT',' FOR UPDATE','DATEDIFF(CURRENT_DATE,c.created_at)'],['INSERT OR IGNORE','','','1'],$sql),$options);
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

$id='11111111-1111-4111-8111-111111111111';
$lotA='33333333-3333-4333-8333-333333333333';$lotB='44444444-4444-4444-8444-444444444444';
$service=new Cases($db);
$db->beginTransaction();
$display=['reference'=>'R1','student'=>'Fixture','dni'=>'TEST','course'=>'Curs','course_code'=>'TEST',
    'origin'=>'Baixa','enrollment_ids'=>[42],'resolution'=>'TRANSFER_PROJECTION_PENDING',
    'destination_enrollment_id'=>44,'transferred_cents'=>2500,'invoices'=>[],'charges'=>[]];
$db->prepare("INSERT INTO pending_refund_case VALUES(?,2,?,'REVIEW',6500,0,0,4000,CURRENT_DATE)")->execute([$id,json_encode($display)]);
$db->prepare("INSERT INTO pending_refund_access VALUES (?,'editor',1,1),(?,'readonly',0,0)")->execute([$id,$id]);
$lots=$db->prepare('INSERT INTO pending_refund_lot VALUES (?,42,?,?)');
$lots->execute([$id,$lotA,4000]);$lots->execute([$id,$lotB,0]);
$mk=static function(int $version,int $dest,int $before,array $parts,array $ownBefore,array $ownAfter,int $prior)use($db,$service,$id):array {
    $op=sprintf('22222222-2222-4222-8222-%012d',$version);
    $move=sprintf('55555555-5555-4555-8555-%012d',$version);
    $n=array_sum($parts);$lot=array_key_first($parts);$baseline=[42=>['idpag'=>73,'before_cents'=>$before],$dest=>['idpag'=>$dest+30,'before_cents'=>0]];
    $plan=Projection::plan('TRANSFER',[['movement_uuid'=>$move,'origin'=>42,'destination'=>$dest,'cents'=>$n]],$baseline);
    $proof=Proof::allocation($id,$version,42,$dest,$op,$parts,[$lot=>$lot],$baseline,$plan,true,
        ['scope_sha256'=>str_repeat('a',64),'approval_ref'=>'signed-scope'],['prior_transferred_cents'=>$prior,'before'=>$ownBefore,'after'=>$ownAfter]);
    check(Proof::decode($proof)===$proof);
    $db->prepare("INSERT INTO enrollment_fund_movement VALUES (?,'INTERNAL_TRANSFER',?,'EUR',42,?,?,NULL,NULL,NULL)")
        ->execute([$move,$op,$dest,number_format($n/100,2,'.','')]);
    $db->prepare("INSERT INTO enrollment_fund_movement_provenance(UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,IMPORT,RELATION_TYPE) VALUES(?,?,?,'CONSUMES')")
        ->execute([$move,$lot,number_format($n/100,2,'.','')]);
    (new ReflectionMethod(Cases::class,'event'))->invoke($service,$id,$version+1,'editor','Gestió','transfer_pending','Traspàs registrat',$proof);
    $add=static function(bool $ack)use($db,$plan,$dest,$version):void {
        $journal=$db->prepare("INSERT INTO sif_audit_event(UUID_EVENT,RESOURCE_TYPE,RESOURCE_ID,CORRELATION_ID,ACTION,RESULT,
            CAUSATION_ID,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON) VALUES(?,'TRANSITIONAL_FUND_PROJECTION',?,?,?,?,?,NULL,?,?)");
        foreach ([42,$dest] as $i) {
            $prep=sprintf('77777777-7777-4777-8777-%012d',$version*100+$i);
            $ackId=sprintf('88888888-8888-4888-8888-%012d',$version*100+$i);
            $journal->execute([$ack?$ackId:$prep,(string)$i,$plan['operation'],$ack?'FUND_PROJECTION_ACK':'FUND_PROJECTION_PREPARED',
                $ack?'APPLIED':'PENDING',$ack?$prep:null,$plan['sha256'],json_encode($plan)]);
        }
    };
    $add(false);
    return [$proof,$add];
};
[$p1,$ack1]=$mk(1,44,6500,[$lotB=>2500],[$lotA=>4000,$lotB=>2500],[$lotA=>4000],0);
check($service->transferRecoveryContext('editor',$id,2,true)===['proof'=>$p1,'status'=>'PENDING']);
reject(fn()=>$service->finalizeReservedTransfer('editor','Gestió',$id,2,'ACK verificat'));
$ack1(true);
$service->finalizeReservedTransfer('editor','Gestió',$id,2,'ACK verificat');
$service->finalizeReservedTransfer('editor','Gestió',$id,2,'ACK verificat');
$case=$service->page('editor','',true)['cases'][0];
check($case['state']==='DECISION_REQUIRED'&&$case['reserved_cents']===4000&&$case['transferred_cents']===2500
    &&$case['transfer_resolution']==='TRANSFER_PARTIAL'&&$case['withdrawal_transfer_version']===3
    &&$case['withdrawal_transfer_lots']===[['reference'=>substr($lotA,-8),'cents'=>4000]]);
check(!isset($service->page('readonly','',true)['cases'][0]['withdrawal_transfer_lots']));
check($service->transferRecoveryContext('editor',$id,2,true)['status']==='ACKNOWLEDGED');
// A second effect uses the previous exact remainder; the original requested total never changes.
$display['transferred_cents']=6500;$display['destination_enrollment_id']=45;
$db->prepare("UPDATE pending_refund_case SET version=4,state='REVIEW',reserved_cents=0,display_json=? WHERE case_id=?")->execute([json_encode($display),$id]);
$db->prepare('UPDATE pending_refund_lot SET reserved_cents=0 WHERE case_id=? AND lot_uuid=?')->execute([$id,$lotA]);
[$p2,$ack2]=$mk(3,45,4000,[$lotA=>4000],[$lotA=>4000],[],2500);
check($service->transferRecoveryContext('editor',$id,4,true)===['proof'=>$p2,'status'=>'PENDING']);
reject(fn()=>$service->finalizeReservedTransfer('editor','Gestió',$id,4,'ACK verificat'));
$ack2(true);
$db->exec('SAVEPOINT corrupted');$db->exec("UPDATE pending_refund_event SET allocation_json='{}' WHERE case_id='$id' AND version=2");
reject(fn()=>$service->finalizeReservedTransfer('editor','Gestió',$id,4,'ACK verificat'));
$db->exec('ROLLBACK TO corrupted');$db->exec('RELEASE corrupted');
$service->finalizeReservedTransfer('editor','Gestió',$id,4,'ACK verificat');
$service->finalizeReservedTransfer('editor','Gestió',$id,4,'ACK verificat');
$case=$service->page('editor','',true)['cases'][0];
check($case['state']==='CANCELLED'&&$case['reserved_cents']===0&&$case['transferred_cents']===6500&&$case['requested_cents']===6500
    &&$case['transfer_resolution']==='TRANSFERRED'&&!isset($case['withdrawal_transfer_version']));
$db->rollBack();
echo "PASS partial-transfer persisted proof, per-lot remainder, authorization, ACK, replay and second tranche (SQLite fixture; synthetic effects)\n";
