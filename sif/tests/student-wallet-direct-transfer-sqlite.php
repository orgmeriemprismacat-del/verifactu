<?php
declare(strict_types=1);
use Prisma\Sif\Service\StudentWalletDirectTransfer as Free;
use Prisma\Sif\Service\StudentWalletFamilyEvidence as Family;
use Prisma\Sif\Service\SharedTransitionalProjectionFence as Fence;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Service\TransitionalEnrollmentMultiInvoiceScopePlan as Multi;
use Prisma\Sif\Service\TransitionalEnrollmentInvoiceScopeJournal as Journal;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
use Prisma\Sif\Service\EnrollmentFundTransferPayloadBuilder as Builder;
require dirname(__DIR__).'/src/autoload.php';
$n=0;
function ck(bool $b):void {global $n;if (!$b) throw new RuntimeException('Unexpected free transfer result '.($n+1));$n++;}
function reject(Closure $f):void {try {$f();} catch (DomainException $e) {ck(true);return;} throw new RuntimeException('Expected REVIEW');}
function u(int $n):string {return sprintf('11111111-1111-4111-8111-%012d',$n);}
$id=u(1);$actor='actor';$a=u(3);$b=u(4);$s1=u(5);$s2=u(6);$t1=u(7);$t2=u(8);
$parts=[$a=>1000,$b=>1500];$mapping=[$a=>$t1,$b=>$t2];
$cmd=['action'=>'preview_wallet_transfer','selected'=>['id'=>42,'dni'=>'TEST'],'counterpart'=>43,'direction'=>'OUT','request_id'=>$id];
ck(Free::command($cmd)===['preview_wallet_transfer',$id,42,43,'TEST',null,null]);
ck(Free::command(array_replace($cmd,['direction'=>'IN']))===['preview_wallet_transfer',$id,43,42,'TEST',null,null]);
foreach ([array_replace($cmd,['counterpart'=>42]),array_replace($cmd,['direction'=>'OTHER']),$cmd+['amount'=>1],
    array_replace($cmd,['action'=>'confirm_wallet_transfer']),array_replace($cmd,['request_id'=>'../file'])] as $bad) reject(fn()=>Free::command($bad));
ck(Free::operation($id)!==Free::operation(u(2)));
$draftCmd=array_replace($cmd,['action'=>'draft_wallet_transfer','amount_cents'=>2500]);
ck(Free::command($draftCmd)===['draft_wallet_transfer',$id,42,43,'TEST',2500,2500]);
$confirmCmd=array_replace($draftCmd,["action"=>"confirm_wallet_transfer","review_token"=>str_repeat("a",64),"direction"=>"IN"]);
ck(Free::command($confirmCmd)===["confirm_wallet_transfer",$id,43,42,"TEST",str_repeat("a",64),2500]);
reject(fn()=>Free::command(array_replace($confirmCmd,["amount_cents"=>0])));
reject(fn()=>Free::command(array_replace($draftCmd,['amount_cents'=>'2500'])));
reject(fn()=>Free::command(array_replace($draftCmd,['amount_cents'=>0])));
ck(Free::selectParts(['status'=>'CALCULATED','available_cents'=>4000,'available_by_lot'=>[$b=>2000,$a=>2000]],2500)===[$a=>2000,$b=>500]);
reject(fn()=>Free::selectParts(['status'=>'CALCULATED','available_cents'=>1000,'available_by_lot'=>[$a=>1000]],1001));
ck(Free::remainingCapacity(10000,['25.00'],['10.00','15.00'])===5000);
ck(Free::remainingCapacity(10000,['75.00'],['40.00'])===0);
reject(fn()=>Free::remainingCapacity(10000,['-1.00'],[]));
reject(fn()=>Free::remainingCapacity(10000,[],['1.001']));


$baseline=[42=>['idpag'=>73,'before_cents'=>5500],43=>['idpag'=>74,'before_cents'=>1200]];
$attributions=[$a=>['current_invoice_uuid'=>$s1,'remaining_cents'=>4000,'root_movement_uuid'=>$a,'uuid_payment'=>u(9),
    'uuid_factura'=>$s1,'line_id'=>1,'root_enrollment_id'=>42],
    $b=>['current_invoice_uuid'=>$s2,'remaining_cents'=>1500,'root_movement_uuid'=>$b,'uuid_payment'=>u(10),
    'uuid_factura'=>$s2,'line_id'=>2,'root_enrollment_id'=>42]];
$source=['ledger_cents'=>5500,'web_cents'=>5500,'protected_cents'=>1000,'receipts_verified'=>true,'owner_verified'=>true,
    'eligible_lots'=>[$a=>4000,$b=>1500],'receipt_attributions_by_lot'=>$attributions];
$held=[$a=>500];$terms=['origin'=>['state'=>'X'],'destination'=>['state'=>'1']];
$scope=Free::scope($id,$actor,42,43,$baseline,$source,$held,$parts,$terms);
ck($scope['available_cents']===4000&&$scope['parts']===$parts&&$scope['reserved_lots']===$held);
reject(fn()=>Free::scope($id,$actor,42,43,$baseline,$source,$held,[$a=>4000,$b=>1500],$terms));
reject(fn()=>Free::scope($id,$actor,42,43,$baseline,array_replace($source,['owner_verified'=>false]),$held,$parts,$terms));
ck(Binding::digest($scope)!==Binding::digest(Free::scope($id,$actor,42,43,$baseline,$source,[$a=>501],$parts,$terms)));
$record=['schema'=>'FAC044_FREE_SCOPED_APPROVAL_V1','request_id'=>$id,'actor_id'=>$actor,'origin'=>42,'destination'=>43,
    'scope_sha256'=>Binding::digest($scope),'approval_ref'=>'approval-1','fiscal_resolved'=>true,'requires_invoice_scope'=>true,
    'valid_from'=>'2026-12-25 10:00:00.000000','valid_until'=>'2026-12-25 11:00:00.000000','destinations'=>$mapping,'parts'=>$parts];
$now='2026-12-25 10:30:00.000000';
$approved=Free::approval($record,$id,$actor,42,43,$now);
ck($approved===$record);
foreach ([['actor_id'=>'other'],['destination'=>44],['valid_until'=>$now],['requires_invoice_scope'=>false],['fiscal_resolved'=>false],
    ['parts'=>[$a=>0,$b=>1500]],['destinations'=>[$a=>$t1]],['scope_sha256'=>'invalid'],['new_field'=>'forged']] as $bad)
    reject(fn()=>Free::approval(array_replace($record,$bad),$id,$actor,42,43,$now));
$pack=['owner'=>'PACK','members'=>[42=>'2027:01:TEST',45=>'2027:02:TEST']];
$group=['owner'=>'GRUP','members'=>[43=>'2027:03:TEST',46=>'2027:03:TEST']];
$usoc=['owner'=>'USOC','members'=>[43=>'2027:03:TEST']];
$packScope=$pack+['enrollment_id'=>42];$packScope['members']=[42=>['id'=>42,'edition'=>'2027:01:TEST'],45=>['id'=>45,'edition'=>'2027:02:TEST']];
$groupScope=$group+['enrollment_id'=>43];$groupScope['members']=[43=>['id'=>43,'edition'=>'2027:03:TEST'],46=>['id'=>46,'edition'=>'2027:03:TEST']];
ck(Family::transferFamilies([42=>$packScope,43=>$groupScope])===[42=>$pack,43=>$group]);
ck(Family::transferLockIds([42=>$packScope,43=>$groupScope])===[42,43,45,46]);
reject(fn()=>Family::transferFamilies([42=>$packScope,45=>null]));
reject(fn()=>Family::transferFamilies([42=>['owner'=>'REGAL','enrollment_id'=>42],43=>null]));
$memberBase=$baseline;$memberBase[42]['shared_family']=$pack;
ck(Fence::enrollmentIds($memberBase)===[42,43,45]);
ck(Binding::digest(Free::scope($id,$actor,42,43,$memberBase,$source,$held,$parts,$terms))!==Binding::digest($scope));
$financed=['owner'=>'USOC','enrollment_id'=>43,'idpag'=>74,'gift_id'=>null,
    'members'=>[43=>['id'=>43,'idpag'=>74,'edition'=>'2027:03:TEST','usoc_model'=>'ENTITY_FINANCING']]];
ck(Family::historicalUsocBaseline($financed,43)===['idpag'=>74,'shared_family'=>$usoc]);
$affiliate=$financed;$affiliate['members'][43]['usoc_model']='AFFILIATE_DISCOUNT';
ck(Family::historicalUsocBaseline($affiliate,43)===[]);
foreach([null,$packScope,$groupScope,array_replace($financed,['gift_id'=>3]),array_replace($financed,['idpag'=>75]),
    array_replace($financed,['enrollment_id'=>44]),array_replace_recursive($financed,['members'=>[43=>['usoc_model'=>'UNKNOWN']]]),
    array_replace_recursive($financed,['members'=>[44=>['id'=>44]]])] as $bad)
    reject(fn()=>Family::historicalUsocBaseline($bad,43));
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) exit(77);
final class FreeFixture extends PDO {
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if (str_starts_with($query,'SELECT TABLE_NAME FROM information_schema.')) $query='SELECT NULL WHERE 0';
        return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return parent::prepare(str_replace(['INSERT IGNORE',' FOR UPDATE NOWAIT',' FOR UPDATE'],['INSERT OR IGNORE','',''],$sql),$options);
    }
}
$memberLines=[43=>['line_id'=>12,'net_cents'=>5000],46=>['line_id'=>13,'net_cents'=>9000]];
$allocations=[['UUID_PAYMENT'=>u(80),'IMPORT_ASSIGNAT'=>'60.00','TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED']];
$rootBase=['UUID_PAYMENT'=>u(80),'UUID_CREDIT'=>null,'ID_INSC_ORIGEN'=>null,'CURRENCY'=>'EUR','MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION'];
$roots=[$rootBase+['UUID_MOVEMENT'=>u(81),'ID_INSC_DESTI'=>43,'ID_FACTURA_LINIA'=>12,'IMPORT'=>'20.00'],
    $rootBase+['UUID_MOVEMENT'=>u(82),'ID_INSC_DESTI'=>46,'ID_FACTURA_LINIA'=>13,'IMPORT'=>'40.00']];
$arrivals=[['UUID_MOVEMENT'=>u(83),'ID_INSC_DESTI'=>43,'SOURCE_UUID_FACTURA'=>$s1,'IMPORT'=>'5.00','CURRENCY'=>'EUR'],
    ['UUID_MOVEMENT'=>u(84),'ID_INSC_DESTI'=>46,'SOURCE_UUID_FACTURA'=>$s2,'IMPORT'=>'10.00','CURRENCY'=>'EUR']];
ck(Free::memberCapacity(43,$memberLines,$allocations,$roots,$arrivals)===2500);
ck(Free::memberCapacity(46,$memberLines,$allocations,$roots,$arrivals)===4000);
ck(Free::memberCapacity(43,$memberLines,[],[],[])===5000);
reject(fn()=>Free::memberCapacity(43,$memberLines,$allocations,[$roots[0]],$arrivals));
reject(fn()=>Free::memberCapacity(43,$memberLines,$allocations,[$roots[0],array_replace($roots[1],['ID_FACTURA_LINIA'=>12])],$arrivals));
reject(fn()=>Free::memberCapacity(43,$memberLines,$allocations,[$roots[0],array_replace($roots[1],['ID_INSC_DESTI'=>99])],$arrivals));
reject(fn()=>Free::memberCapacity(43,$memberLines,$allocations,[$roots[0],array_replace($roots[1],['MOVEMENT_TYPE'=>'REFUND_EXIT'])],$arrivals));
reject(fn()=>Free::memberCapacity(43,$memberLines,$allocations,$roots,[array_replace($arrivals[0],['SOURCE_UUID_FACTURA'=>null])]));
reject(fn()=>Free::memberCapacity(43,$memberLines,[array_replace($allocations[0],['ESTAT'=>'PENDING'])],$roots,$arrivals));
$originalBaseline=$baseline;
foreach ([[],[42=>$pack],[43=>$group],[42=>$pack,43=>$group],[43=>$usoc]] as $familySet) {
$baseline=$originalBaseline;
foreach ($familySet as $member=>$family) $baseline[$member]['shared_family']=$family;
$db=new FreeFixture('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
@$db->sqliteCreateFunction('JSON_UNQUOTE',static fn($v)=>$v,1);
$db->exec('CREATE TABLE enrollment_payment_flow_lock(SOURCE_TYPE TEXT,SOURCE_ID INTEGER,PRIMARY KEY(SOURCE_TYPE,SOURCE_ID))');
$db->exec('CREATE TABLE commercial_operation(UUID_OPERATION TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,PRICE_SNAPSHOT_JSON TEXT)');
$db->exec('CREATE TABLE discount_validation(UUID_OPERATION TEXT,DISCOUNT_TYPE TEXT)');

$db->exec('CREATE TABLE enrollment_fund_movement(ID INTEGER PRIMARY KEY,NOTES TEXT,UUID_MOVEMENT TEXT UNIQUE,IDEMPOTENCY_KEY TEXT UNIQUE,MOVEMENT_TYPE TEXT,ORDRE INTEGER,
    UUID_PAYMENT TEXT,UUID_CREDIT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER,ID_INSC_ORIGEN INTEGER,ID_INSC_DESTI INTEGER,
    IMPORT TEXT,CURRENCY TEXT,UUID_OPERATION TEXT,CORRELATION_ID TEXT,SOURCE_UUID_FACTURA TEXT,DESTINATION_UUID_FACTURA TEXT,REVERSES_UUID_MOVEMENT TEXT)');
$db->exec('CREATE TABLE enrollment_fund_movement_provenance(ID INTEGER PRIMARY KEY,UUID_MOVEMENT TEXT,UUID_SOURCE_MOVEMENT TEXT,IMPORT TEXT,RELATION_TYPE TEXT)');
$db->exec('CREATE TABLE sif_audit_event(ID INTEGER PRIMARY KEY,UUID_EVENT TEXT,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,CORRELATION_ID TEXT,
    ACTION TEXT,RESULT TEXT,ACTOR_ID TEXT,CAUSATION_ID TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT,
    REQUEST_ID TEXT,SOURCE_ENVIRONMENT TEXT,SOURCE_CHANNEL TEXT,ACTOR_TYPE TEXT,ACTOR_ROLE TEXT,REASON_CODE TEXT,ERROR_CODE TEXT,OCCURRED_AT TEXT)');
$db->exec('CREATE TABLE payment_transaction(UUID_PAYMENT TEXT,IDEMPOTENCY_KEY TEXT,ESTAT TEXT,TIPUS_MOVIMENT TEXT)');
$db->beginTransaction();
$operation=Free::operation($id);$key='FAC044|FREE|'.$id;
$p=(new Builder())->build(['idempotency_key'=>$key,'source_enrollment_id'=>42,'target_enrollment_id'=>43,'amount'=>'25.00','uuid_operation'=>$operation]);
$plan=Multi::prepare($p,$parts,$mapping,$attributions);
$bound=$approved;$bound['scope_sha256']=Binding::digest(Free::scope($id,$actor,42,43,$baseline,$source,$held,$parts,$terms));
$approvalSha=Binding::digest($bound);
$body=['request_id'=>$id,'actor_id'=>$actor,'uuid_operation'=>$operation,'approval_sha256'=>$approvalSha,
    'baseline'=>$baseline,'manifest_json'=>json_encode($plan,JSON_THROW_ON_ERROR)];
$effects=[];$decision=u(11);$i=20;
$addAudit=static function(string $uuid,array $e)use($db,$actor):void {
    $db->prepare('INSERT INTO sif_audit_event(UUID_EVENT,RESOURCE_TYPE,RESOURCE_ID,CORRELATION_ID,ACTION,RESULT,ACTOR_ID,CAUSATION_ID,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON)
        VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([$uuid,$e['resource_type'],$e['resource_id'],$e['correlation_id'],$e['action'],$e['result'],$actor,
        $e['causation_id']??null,$e['before_hash'],$e['after_hash'],json_encode($e['changeset'],JSON_THROW_ON_ERROR)]);
};
$addAudit($decision,['resource_type'=>'FAC044_WALLET_TRANSFER','resource_id'=>$id,'correlation_id'=>Journal::correlation($key),
    'action'=>'FAC044_FREE_SCOPE_VERIFIED','result'=>'SUCCESS','before_hash'=>null,'after_hash'=>Binding::digest($body),'changeset'=>$body]);
foreach (Multi::contracts($plan) as $groupKey=>$contract) {
    $ids=[];
    foreach ($contract['children'] as $childKey=>$child) {
        $move=u($i++);$ids[]=$move;$in=$child['input'];
        $db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,IDEMPOTENCY_KEY,MOVEMENT_TYPE,ORDRE,UUID_PAYMENT,UUID_CREDIT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT,CURRENCY,UUID_OPERATION,CORRELATION_ID,SOURCE_UUID_FACTURA,DESTINATION_UUID_FACTURA,REVERSES_UUID_MOVEMENT) VALUES (?,?,'INTERNAL_TRANSFER',?,NULL,NULL,NULL,NULL,42,43,?,'EUR',?,?,?,?,NULL)")
            ->execute([$move,$childKey,$in['order'],$in['amount'],$operation,$in['correlation_id'],$in['source_invoice'],$in['destination_invoice']]);
        foreach ($child['parts'] as $lot=>$cents) $db->prepare("INSERT INTO enrollment_fund_movement_provenance(UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,IMPORT,RELATION_TYPE) VALUES(?,?,?,'CONSUMES')")
            ->execute([$move,$lot,number_format($cents/100,2,'.','')]);
        $effects[]=['movement_uuid'=>$move,'origin'=>42,'destination'=>43,'cents'=>array_sum($child['parts'])];
    }
    $g=$plan['manifest']['groups'][$groupKey];
    $addAudit(u($i++),Journal::auditCandidate($g['proposal'],$g['payload'],['status'=>'REVIEW','executable'=>false,
        'scope_manifest_sha256'=>$contract['scope_manifest_sha256'],'movement_uuids'=>$ids],$decision,$approvalSha));
}
$projection=Projection::plan('TRANSFER',$effects,$baseline);
ck($projection['rows'][0]['after_cents']===3000&&$projection['rows'][1]['after_cents']===3700);
ck(Projection::normalizeStored($projection)===$projection);
$overlap=$baseline;$overlap[42]['shared_family']=['owner'=>'PACK','members'=>[42=>'2027:01:TEST',43=>'2027:02:TEST']];
reject(fn()=>Projection::plan('TRANSFER',$effects,$overlap));
if ($familySet!==[]) {
    Free::assertSharedProjection($db,$projection);ck(true);
    $forged=$baseline;$forged[42]['shared_family']=['owner'=>'PACK','members'=>[42=>'2027:01:TEST',99=>'2027:02:TEST']];
    reject(fn()=>Free::assertSharedProjection($db,Projection::plan('TRANSFER',$effects,$forged)));
} else {
    reject(fn()=>Free::assertSharedProjection($db,Projection::plan('TRANSFER',$effects,$memberBase)));
}
$projector=new Projection();
$persist=new ReflectionMethod(Projection::class,'persistPreparedIntent');
$persist->invoke($projector,$db,$projection,['request_id'=>$id,'correlation_id'=>$id,'source_environment'=>'DEV',
    'source_channel'=>'INTRANET','actor_type'=>'USER','actor_id'=>$actor,'actor_role'=>'FAC044_WRITE']);
$state=$projector->load($db,$projection['operation']);$events=$state['events'];
ck($state['plan']===$projection&&$state['acknowledged']===false);
$dependencies=Projection::familyDependencies($projection);
if ($dependencies!==[]) {
    $db->exec('SAVEPOINT missing_dependency');
    $db->exec("DELETE FROM sif_audit_event WHERE RESOURCE_TYPE='FAC044_SHARED_PROJECTION'");
    reject(fn()=>Free::status($db,$id,$actor,42,43));
    $db->exec('ROLLBACK TO SAVEPOINT missing_dependency');$db->exec('RELEASE SAVEPOINT missing_dependency');
    reject(fn()=>Projection::assertAcknowledgedFamilyHistory($state,array_keys($dependencies)));
    foreach (array_keys($dependencies) as $sibling)
        reject(fn()=>$projector->assertNoPending($db,[$sibling]));
}
ck(count(Free::children($db,$operation,$projection['movements']))===2);
ck(Free::status($db,$id,$actor,42,43)===['status'=>'PROJECTION_PENDING','projection'=>$projection]);
$historyMove=$db->query("SELECT * FROM enrollment_fund_movement ORDER BY ID LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$historyChild=Free::children($db,$operation,$projection['movements'])[$historyMove['UUID_MOVEMENT']];
reject(fn()=>Free::historicalChild($db,$historyMove,$historyChild['root']));
$edge=$historyMove['UUID_MOVEMENT'];
$receipt=['root_movement_uuid'=>$historyChild['root'],'current_invoice_uuid'=>$historyMove['DESTINATION_UUID_FACTURA']];
reject(fn()=>Family::assertFiscalArrival($db,$edge,$receipt,43));
ck(Family::historyIds($db,[43],true)===[42,43]);
ck(Family::historyIds($db,[43,44],true)===[42,43,44]);

ck(Free::status($db,u(99),$actor,42,43)===null);
reject(fn()=>Free::status($db,$id,'other',42,43));
reject(fn()=>Free::status($db,$id,$actor,43,42));
reject(fn()=>Free::children($db,$operation,[$projection['movements'][0]]));
$method=new ReflectionMethod(Projection::class,'effects');
ck(Projection::plan('TRANSFER',$method->invoke(new Projection(),$db,'TRANSFER',$projection['movements'],null),$baseline)===$projection);
foreach ($projection['rows'] as $row) $addAudit(u($i++),['resource_type'=>'TRANSITIONAL_FUND_PROJECTION','resource_id'=>$row['enrollment_id'],
    'correlation_id'=>$projection['operation'],'action'=>'FUND_PROJECTION_ACK','result'=>'APPLIED','before_hash'=>null,
    'causation_id'=>$events[$row['enrollment_id']],'after_hash'=>$projection['sha256'],'changeset'=>$projection]);
ck(Free::status($db,$id,$actor,42,43)['status']==='ACKNOWLEDGED');
ck(Free::historicalChild($db,$historyMove,$historyChild['root'])===$historyChild);
Family::assertFiscalArrival($db,$edge,$receipt,43);ck(true);
reject(fn()=>Family::assertFiscalArrival($db,$edge,$receipt,44));
reject(fn()=>Family::assertFiscalArrival($db,$edge,array_replace($receipt,['current_invoice_uuid'=>u(99)]),43));
reject(fn()=>Family::assertFiscalArrival($db,$edge,array_replace($receipt,['root_movement_uuid'=>u(99)]),43));
reject(fn()=>Free::historicalChild($db,$historyMove,u(99)));
reject(fn()=>Free::historicalChild($db,array_replace($historyMove,['ID_INSC_DESTI'=>44]),$historyChild['root']));
reject(fn()=>Free::historicalChild($db,array_replace($historyMove,['IMPORT'=>'999.00']),$historyChild['root']));
$db->exec('SAVEPOINT historic_chain');
$db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,ID_INSC_ORIGEN,ID_INSC_DESTI) VALUES (?,'INTERNAL_TRANSFER',43,44)")->execute([u(100)]);
ck(Family::historyIds($db,[44],true)===[42,43,44]);
$db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,ID_INSC_ORIGEN,ID_INSC_DESTI) VALUES (?,'INTERNAL_TRANSFER',44,44)")->execute([u(101)]);
reject(fn()=>Family::historyIds($db,[44],true));
$db->exec('ROLLBACK TO SAVEPOINT historic_chain');$db->exec('RELEASE SAVEPOINT historic_chain');

if ($dependencies!==[]) {
    $state=(new Projection())->load($db,$projection['operation']);
    Projection::assertAcknowledgedFamilyHistory($state,array_keys($dependencies));ck(true);
    foreach (array_keys($dependencies) as $sibling) {$projector->assertNoPending($db,[$sibling]);ck(true);}
    reject(fn()=>Projection::assertAcknowledgedFamilyHistory($state,[99]));
    $db->exec("UPDATE sif_audit_event SET AFTER_HASH='tampered' WHERE RESOURCE_TYPE='FAC044_SHARED_PROJECTION'");
    reject(fn()=>Free::status($db,$id,$actor,42,43));
}
$db->prepare('UPDATE enrollment_fund_movement SET DESTINATION_UUID_FACTURA=? WHERE UUID_MOVEMENT=?')->execute([u(99),$projection['movements'][0]]);
reject(fn()=>Free::status($db,$id,$actor,42,43));
if($familySet===[]){
    // Journal only: two debited members share one exact commercial family.
    // The unaffected sibling depends on the whole multi-origin ACK set.
    $f=['owner'=>'PACK','members'=>[142=>'2027:01:TEST',144=>'2027:02:TEST',145=>'2027:03:TEST']];
    $mp=Projection::plan('TRANSFER',[
        ['movement_uuid'=>u(201),'origin'=>142,'destination'=>143,'cents'=>1000],
        ['movement_uuid'=>u(202),'origin'=>144,'destination'=>143,'cents'=>1200]],
        [142=>['idpag'=>170,'before_cents'=>2000,'shared_family'=>$f],
         143=>['idpag'=>171,'before_cents'=>500],144=>['idpag'=>170,'before_cents'=>2400,'shared_family'=>$f]]);
    $persist->invoke($projector,$db,$mp,['request_id'=>$id,'correlation_id'=>$id,'source_environment'=>'DEV',
        'source_channel'=>'INTRANET','actor_type'=>'USER','actor_id'=>$actor,'actor_role'=>'FAC044_WRITE']);
    $ms=$projector->load($db,$mp['operation']);
    ck($ms['plan']===$mp&&!$ms['acknowledged']&&count($ms['events'])===3);
    ck(Projection::familyDependencies($mp)===[145=>142]);
    foreach([142,143,144,145] as $member)reject(fn()=>$projector->assertNoPending($db,[$member]));
    foreach($mp['rows'] as $row){
        $addAudit(u($i++),['resource_type'=>'TRANSITIONAL_FUND_PROJECTION','resource_id'=>$row['enrollment_id'],
            'correlation_id'=>$mp['operation'],'action'=>'FUND_PROJECTION_ACK','result'=>'APPLIED','before_hash'=>null,
            'causation_id'=>$ms['events'][$row['enrollment_id']],'after_hash'=>$mp['sha256'],'changeset'=>$mp]);
        if($row['enrollment_id']!==144)reject(fn()=>$projector->assertNoPending($db,[145]));
    }
    ck($projector->load($db,$mp['operation'])['acknowledged']);
    foreach([142,143,144,145] as $member){$projector->assertNoPending($db,[$member]);ck(true);}
}
$db->rollBack();
}
// A real historical root can have several immutable fiscal slices. An
// exact logical root is not equivalent to the entire physical receipt.
$raw=['UUID_MOVEMENT'=>u(401),'UUID_PAYMENT'=>u(402),'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','ID_INSC_ORIGEN'=>null,
    'ID_INSC_DESTI'=>42,'CURRENCY'=>'EUR','IMPORT'=>'100.00','UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null];
$logicalId=\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::lotUuid($raw['UUID_MOVEMENT'],19);
$logical=array_replace($raw,['UUID_MOVEMENT'=>$logicalId,'ORIGINAL_UUID_MOVEMENT'=>$raw['UUID_MOVEMENT'],
    'UUID_FACTURA'=>u(403),'ID_FACTURA_LINIA'=>19,'IMPORT'=>'40.00']);
$sl=['UUID_LOT'=>$logicalId,'UUID_MOVEMENT'=>$raw['UUID_MOVEMENT'],'UUID_FACTURA'=>u(403),'ID_FACTURA_LINIA'=>19,'IMPORT'=>'40.00'];
Family::assertLogicalHistoryRow($logical,$raw,$sl);ck(true);
foreach(['UUID_LOT'=>u(405),'UUID_MOVEMENT'=>u(406),'UUID_FACTURA'=>u(407),'ID_FACTURA_LINIA'=>20,'IMPORT'=>'39.00'] as $key=>$v)
    reject(fn()=>Family::assertLogicalHistoryRow($logical,$raw,array_replace($sl,[$key=>$v])));
reject(fn()=>Family::assertLogicalHistoryRow($logical,$raw,null));
reject(fn()=>Family::assertLogicalHistoryRow(array_replace($logical,['UUID_PAYMENT'=>u(408)]),$raw,$sl));
reject(fn()=>Family::assertLogicalHistoryRow(array_replace($logical,['ID_INSC_ORIGEN'=>0]),$raw,$sl));
$direct=array_replace($raw,['UUID_FACTURA'=>u(403),'ID_FACTURA_LINIA'=>19]);
Family::assertLogicalHistoryRow($direct,$raw,null);ck(true);
reject(fn()=>Family::assertLogicalHistoryRow(array_replace($direct,['IMPORT'=>'60.00']),$raw,null));
echo "Free wallet transfer: $n assertions PASS (SQLite evidence/recovery journal; no physical money writes)\n";
