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
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return parent::prepare(str_replace(['INSERT IGNORE',' FOR UPDATE'],['INSERT OR IGNORE',''],$sql),$options);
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
$db->prepare("INSERT INTO pending_refund_event(case_id,version,actor_id,actor_name,action_name,reason,allocation_json)
    VALUES(?,3,'editor','Gestió','transfer_pending','Traspàs registrat',?)")->execute([$id,json_encode($proof,JSON_THROW_ON_ERROR)]);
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
$finish=fn(string $who='editor',int $version=3,string $reason='ACK verificat')=>
    $service->finalizeReservedTransfer($who,'Gestió',$id,$version,$reason);
reject(fn()=>Proof::verify($db,$proof)); // No PREPARE.
reject($finish);
$add(42,false);$add(44,false);
check(Proof::verify($db,$proof)==='PENDING');
check($service->page('editor','')['cases'][0]['transfer_projection_status']==='PENDING');
reject($finish);
$add(42,true);reject(fn()=>Proof::verify($db,$proof));reject($finish);
$add(44,true);check(Proof::verify($db,$proof)==='ACKNOWLEDGED');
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
    $db->exec('SAVEPOINT mutation');$db->exec($change);reject($finish);
    $db->exec('ROLLBACK TO mutation');$db->exec('RELEASE mutation');
}
$finish();$finish();reject(fn()=>$finish('editor',3,'Changed reason'));
$closed=$service->page('editor','')['cases'][0];
check($closed['state']==='CANCELLED' && $closed['resolution']==='TRANSFERRED'
    && $closed['confirmed_cents']===0 && $closed['reserved_cents']===0 && $closed['transfer_projection_status']==='ACKNOWLEDGED'
    && count($closed['history'])===2 && $closed['version']===4);
check($service->page('absent','')['cases']===[]);
check(!str_contains(json_encode($closed,JSON_THROW_ON_ERROR),$plan['operation']));
$db->rollBack();
echo "PASS FAC044 reserved transfer exact provenance, independent execution scope, PREPARE/ACK, ACL and idempotent closure (SQLite fixture)\n";
