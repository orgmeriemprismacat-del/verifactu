<?php
declare(strict_types=1);
use Prisma\Sif\Service\PendingRefundCases as Cases;
use Prisma\Sif\Service\PendingRefundReservedTransferProof as Proof;
use Prisma\Sif\Service\PendingRefundScopedTransfer as Scoped;
use Prisma\Sif\Service\ReservedWithdrawalApproval as Approval;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Service\TransitionalEnrollmentMultiInvoiceScopePlan as Multi;
use Prisma\Sif\Service\TransitionalEnrollmentInvoiceScopeJournal as Journal;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
require dirname(__DIR__).'/src/autoload.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) exit(77);
function ck(bool $b):void {if (!$b) throw new RuntimeException('Unexpected scoped result');}
function reject(Closure $f):void {try {$f();} catch (DomainException $e) {return;} throw new RuntimeException('Expected REVIEW');}
function u(int $n):string {return sprintf('11111111-1111-4111-8111-%012d',$n);}
final class ScopedFixture extends PDO {
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return parent::prepare(str_replace(' FOR UPDATE','',$sql),$options);
    }
}
foreach ([false,true] as $mass) {
$db=new ScopedFixture('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
@$db->sqliteCreateFunction('JSON_UNQUOTE',static fn($v)=>$v,1);
$db->exec('CREATE TABLE enrollment_fund_movement(UUID_MOVEMENT TEXT PRIMARY KEY,IDEMPOTENCY_KEY TEXT UNIQUE,MOVEMENT_TYPE TEXT,ORDRE INTEGER,
    UUID_PAYMENT TEXT,UUID_CREDIT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER,ID_INSC_ORIGEN INTEGER,ID_INSC_DESTI INTEGER,
    IMPORT TEXT,CURRENCY TEXT,UUID_OPERATION TEXT,CORRELATION_ID TEXT,SOURCE_UUID_FACTURA TEXT,DESTINATION_UUID_FACTURA TEXT,REVERSES_UUID_MOVEMENT TEXT)');
$db->exec('CREATE TABLE enrollment_fund_movement_provenance(ID INTEGER PRIMARY KEY,UUID_MOVEMENT TEXT,UUID_SOURCE_MOVEMENT TEXT,IMPORT TEXT,RELATION_TYPE TEXT)');
$db->exec('CREATE TABLE sif_audit_event(ID INTEGER PRIMARY KEY,UUID_EVENT TEXT,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,CORRELATION_ID TEXT,
    ACTION TEXT,RESULT TEXT,CAUSATION_ID TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT)');
$db->exec('CREATE TABLE pending_refund_event(case_id TEXT,version INTEGER,action_name TEXT,allocation_json TEXT)');
$db->beginTransaction();
$id=u(1);$operation=u(2);$a=u(3);$b=u(4);$s1=u(5);$s2=u(6);$t1=u(7);$t2=u(8);
$parts=[$a=>1000,$b=>1500];$roots=[$a=>$a,$b=>$b];$mapping=[$a=>$t1,$b=>$t2];
$key=$mass?'UC071|CANCEL|'.$id:'FAC044|DIRECT|'.$id.'|3';
$scope=['case_id'=>$id,'actor_id'=>'actor','edition'=>$mass?'2026:12:CURS':null,'cancellation_event'=>$mass?u(100):null,'parts'=>$parts,'roots'=>$roots,
    'origin'=>42,'destination'=>43,'operation_key'=>$key,'context'=>['uuid_operation'=>$operation]];
$record=['schema'=>$mass?'FAC044_COURSE_CANCELLATION_SCOPED_APPROVAL_V1':'FAC044_WITHDRAWAL_SCOPED_APPROVAL_V1','case_id'=>$id,'actor_id'=>'actor','scope_sha256'=>Binding::digest($scope),
    'approval_ref'=>'approval-1','fiscal_resolved'=>true,'requires_invoice_scope'=>true,
    'valid_from'=>'2026-12-25 10:00:00.000000','valid_until'=>'2026-12-25 11:00:00.000000','destinations'=>$mapping];
$approved=Approval::bind($record,$scope,'2026-12-25 10:30:00.000000');
Cases::assertReservedTransferApproval($scope,$approved);
if ($mass) {
    reject(fn()=>Cases::assertReservedTransferApproval($scope,array_replace($approved,['schema'=>'FAC044_RESERVED_TRANSFER_EXECUTION_V2'])));
    reject(fn()=>Approval::bind(array_replace($record,['schema'=>'FAC044_WITHDRAWAL_SCOPED_APPROVAL_V1']),$scope,'2026-12-25 10:30:00.000000'));
    $wrong=array_replace($scope,['cancellation_event'=>u(101)]);
    reject(fn()=>Approval::bind($record,$wrong,'2026-12-25 10:30:00.000000'));
} else reject(fn()=>Approval::bind(array_replace($record,['schema'=>'FAC044_COURSE_CANCELLATION_SCOPED_APPROVAL_V1']),$scope,'2026-12-25 10:30:00.000000'));
reject(fn()=>Approval::bind(array_replace($record,['destinations'=>[$a=>$t1]]),$scope,'2026-12-25 10:30:00.000000'));
$swap=Approval::bind(array_replace($record,['destinations'=>[$a=>$t2,$b=>$t1]]),$scope,'2026-12-25 10:30:00.000000');
ck(Approval::token($scope,$approved)!==Approval::token($scope,$swap));
$p=['idempotency_key'=>$key,'order'=>73,'id_insc_origin'=>42,'id_insc_destination'=>43,'amount'=>'25.00',
    'currency'=>'EUR','uuid_operation'=>$operation,'correlation_id'=>'test','notes'=>null];
$attributions=[$a=>['current_invoice_uuid'=>$s1,'remaining_cents'=>4000,'root_movement_uuid'=>$a,'uuid_payment'=>u(9),
    'uuid_factura'=>$s1,'line_id'=>1,'root_enrollment_id'=>42],
    $b=>['current_invoice_uuid'=>$s2,'remaining_cents'=>1500,'root_movement_uuid'=>$b,'uuid_payment'=>u(10),
    'uuid_factura'=>$s2,'line_id'=>2,'root_enrollment_id'=>42]];
$original=Multi::prepare($p,$parts,$mapping,$attributions);Scoped::assertPlanApproval($original,$approved);
reject(fn()=>Scoped::assertPlanApproval($original,$swap));
$effects=[];$decision=u(11);$i=20;$groupAudits=[];
$addAudit=static function(string $uuid,array $e)use($db):void {
    $db->prepare('INSERT INTO sif_audit_event(UUID_EVENT,RESOURCE_TYPE,RESOURCE_ID,CORRELATION_ID,ACTION,RESULT,CAUSATION_ID,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON)
        VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$uuid,$e['resource_type'],$e['resource_id'],$e['correlation_id'],$e['action'],$e['result'],
        $e['causation_id']??null,$e['before_hash'],$e['after_hash'],json_encode($e['changeset'],JSON_THROW_ON_ERROR)]);
};
$body=['scope_sha256'=>$record['scope_sha256'],'approval_ref'=>$record['approval_ref'],'decision_sha256'=>$approved['decision_sha256'],
    'manifest_sha256'=>$original['sha256']];
$addAudit($decision,['resource_type'=>'FAC044_FISCAL_SCOPE','resource_id'=>$id,'correlation_id'=>Journal::correlation($key),
    'action'=>'FAC044_SCOPED_APPROVAL_VERIFIED','result'=>'SUCCESS','before_hash'=>null,'after_hash'=>Binding::digest($body),'changeset'=>$body]);
foreach (Multi::contracts($original) as $groupKey=>$contract) {
    $ids=[];
    foreach ($contract['children'] as $childKey=>$child) {
        $move=u($i++);$ids[]=$move;$in=$child['input'];
        $db->prepare("INSERT INTO enrollment_fund_movement VALUES (?,?,'INTERNAL_TRANSFER',?,NULL,NULL,NULL,NULL,42,43,?,'EUR',?,?,?,?,NULL)")
            ->execute([$move,$childKey,$in['order'],$in['amount'],$operation,$in['correlation_id'],$in['source_invoice'],$in['destination_invoice']]);
        foreach ($child['parts'] as $lot=>$n) $db->prepare("INSERT INTO enrollment_fund_movement_provenance(UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,IMPORT,RELATION_TYPE) VALUES(?,?,?,'CONSUMES')")
            ->execute([$move,$lot,number_format($n/100,2,'.','')]);
        $effects[]=['movement_uuid'=>$move,'origin'=>42,'destination'=>43,'cents'=>array_sum($child['parts'])];
    }
    $g=$original['manifest']['groups'][$groupKey];
    $event=Journal::auditCandidate($g['proposal'],$g['payload'],['status'=>'REVIEW','executable'=>false,
        'scope_manifest_sha256'=>$contract['scope_manifest_sha256'],'movement_uuids'=>$ids],$decision,$approved['decision_sha256']);
    $addAudit(u($i++),$event);
}
$baseline=[42=>['idpag'=>73,'before_cents'=>5500],43=>['idpag'=>74,'before_cents'=>0]];
$projection=Projection::plan('TRANSFER',$effects,$baseline);
$seal=['manifest_json'=>json_encode($original,JSON_THROW_ON_ERROR),'decision_event_uuid'=>$decision,'decision_sha256'=>$approved['decision_sha256']];
$proof=Proof::allocation($id,3,42,43,$operation,$parts,$roots,$baseline,$projection,!$mass,
    ['scope_sha256'=>$record['scope_sha256'],'approval_ref'=>'approval-1']+($mass?['operation_key'=>$key]:[]),
    $mass?null:['prior_transferred_cents'=>0,'before'=>[$a=>4000,$b=>1500],'after'=>[$a=>3000]],$seal);
ck(Proof::isCourseCancellation($proof)===$mass);
if ($mass) {
    $changed=$proof;$changed['approval']['operation_key']='UC071|OTHER';
    reject(fn()=>Proof::decode($changed));
}
ck(Proof::decode($proof)===$proof);
$reordered=$proof;$reordered['invoice_scope']=array_reverse($seal,true);ck(Proof::decode($reordered)===$proof);
ck(count(Scoped::verify($db,$proof,$original,true))===2);
$method=new ReflectionMethod(Projection::class,'effects');$projector=new Projection();
reject(fn()=> $method->invoke($projector,$db,'TRANSFER',$projection['movements'],null));
ck(Projection::plan('TRANSFER',$method->invoke($projector,$db,'TRANSFER',$projection['movements'],null,$proof),$baseline)===$projection);
$db->prepare("INSERT INTO pending_refund_event VALUES (?,4,'transfer_pending',?)")->execute([$id,json_encode($proof,JSON_THROW_ON_ERROR)]);
ck(Projection::plan('TRANSFER',$method->invoke($projector,$db,'TRANSFER',$projection['movements'],null,null,true),$baseline)===$projection);
$db->prepare('UPDATE enrollment_fund_movement SET DESTINATION_UUID_FACTURA=? WHERE UUID_MOVEMENT=?')->execute([u(99),$projection['movements'][0]]);
reject(fn()=> $method->invoke($projector,$db,'TRANSFER',$projection['movements'],null,null,true));
$db->exec('UPDATE enrollment_fund_movement SET SOURCE_UUID_FACTURA=NULL,DESTINATION_UUID_FACTURA=NULL');
reject(fn()=> $method->invoke($projector,$db,'TRANSFER',$projection['movements'],null,null,true));
$db->rollBack();
echo "PASS ".($mass?"course cancellation":"withdrawal")." signed multifactura partition, sealed movements and projection recovery; altered scope rejected (SQLite fixture)\n";
}
