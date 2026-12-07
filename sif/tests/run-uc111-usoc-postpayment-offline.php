<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/support/Uc111FaultPdo.php';
require __DIR__.'/Support/NoviceUsocContractFixture.php';
require __DIR__.'/Support/NovicePromotionActivationPlan.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NovicePromotionInvoiceLinkService;
use Prisma\Sif\Service\NovicePromotionGrantService;
use Prisma\Sif\Service\NovicePromotionUsocPostcommit;
use Prisma\Sif\Service\NovicePromotionCodePreparationService;

$passed=0;
function check(bool $ok,string $reason):void{global $passed;if(!$ok)throw new RuntimeException($reason);++$passed;}
function rows(string $sql,array $data):array{return ['sql'=>$sql,'rows'=>$data];}
function refuses(callable $run):void{
    try{$run();}catch(SifException $e){check($e->getCode()===409,'explicit postpayment conflict');return;}
    throw new RuntimeException('Unreconciled USOC financing granted novice balance');
}
function contractPlans(NoviceUsocContractDb $f):array{
    $p=[rows('FROM commercial_operation op',[]),rows('FROM usoc_validation_decision',$f->decisions),
        rows('FROM commercial_operation_party p',$f->people),rows('FROM payment_transaction pt',$f->receipts)];
    if($f->apOperations!==[])array_push($p,rows('FROM commercial_operation WHERE',$f->apOperations),
        rows('FROM discount_validation WHERE',$f->apValidations),rows('FROM commercial_operation_line',$f->apLines),
        rows('FROM commercial_operation_party',$f->apPeople));
    if($f->financing!==[])$p[]=rows('FROM usoc_financing_case',$f->financing);
    return $p;
}
function operation(NoviceUsocContractDb $f):array{return $f->novice+['PRODUCT_TYPE'=>'CURS','CURRENCY'=>'EUR',
    'STATUS'=>'PAID','UUID_FACTURA'=>$f->receipts[0]['UUID_FACTURA']];}
function invoices(NoviceUsocContractDb $f):array{
    $result=[['UUID_FACTURA'=>$f->receipts[0]['UUID_FACTURA'],'TOTAL'=>$f->receipts[0]['IMPORT'],
        'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PAID']];
    if(($f->financing[0]['UUID_ENTITY_INVOICE']??null)!==null)$result[]=[
        'UUID_FACTURA'=>$f->financing[0]['UUID_ENTITY_INVOICE'],'TOTAL'=>$f->financing[0]['ENTITY_AMOUNT'],
        'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>$f->financing[0]['ENTITY_PAYMENT_STATUS']];
    return $result;
}
function linkPlans(NoviceUsocContractDb $f,string $state='VALIDATED'):array{return [
    rows('FROM fact_rels',[['ID'=>1]]),rows('FROM commercial_operation',[operation($f)]),
    rows('FROM discount_validation',[['STATUS'=>$state]]),rows('FROM factura f',invoices($f)),
    ...contractPlans($f),['sql'=>'UPDATE commercial_operation','capture'=>'link']];}
function grantPlans(NoviceUsocContractDb $f,?string $entityCash=null):array{
    $p=[rows('FROM commercial_operation WHERE',[operation($f)]),rows('FROM novice_promotion_grant',[]),
        rows('FROM discount_validation',[[
            'UUID_VALIDATION'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','STATUS'=>'VALIDATED',
            'VALIDATED_AT'=>'2026-11-12 10:00:00','VALIDATED_BY'=>'synthetic-secretary',
            'SUBJECT_PARTY_KEY'=>'person:student','FUTURE_ENTITLEMENT_REF'=>null]]),
        rows('FROM commercial_operation_party',[['PARTY_KEY'=>'person:student']]),rows('FROM novice_promotion_grant',[]),
        rows('FROM factura f',invoices($f)),...contractPlans($f),
        rows('FROM payment_allocation',[['NET_CASH'=>$f->receipts[0]['IMPORT']]])];
    if(($f->financing[0]['UUID_ENTITY_INVOICE']??null)!==null)$p[]=rows('FROM payment_allocation',[[
        'NET_CASH'=>$entityCash??$f->financing[0]['ENTITY_AMOUNT']]]);
    array_push($p,['sql'=>'INSERT INTO commercial_entitlement','capture'=>'entitlement'],
        ['sql'=>'INSERT INTO novice_promotion_grant','capture'=>'grant'],
        ['sql'=>'INSERT INTO commercial_entitlement_event'],['sql'=>'UPDATE discount_validation']);
    return $p;
}

$link=new NovicePromotionInvoiceLinkService();$grant=new NovicePromotionGrantService(new UuidGenerator());
$preparation=new NovicePromotionCodePreparationService(new UuidGenerator());
$wrappingKey=str_repeat('8b',32);$issuedCopies=[];
foreach(['ORDINARY'=>'100.00','AP'=>'90.00','AFFILIATE'=>'80.00','FUNDED'=>'10.00'] as $route=>$expected){
    $f=new NoviceUsocContractDb($route);$sif=new Uc111FaultPdo(linkPlans($f));
    $linked=$link->attach($sif,712,$f->receipts[0]['UUID_FACTURA']);
    check($linked['grant_eligible']&&$linked['status']==='ELIGIBLE_FOR_GRANT',$route.' finalized contract links to the novice origin');
    check($sif->captured['link'][0]===$f->receipts[0]['UUID_FACTURA']&&$sif->plans===[],$route.' keeps student origin invoice');
    $sif=new Uc111FaultPdo(grantPlans($f));$issued=$grant->issueForOperation($sif,$f->novice['UUID_OPERATION']);
    check($issued['original_amount']===$expected&&$sif->captured['grant'][5]===$expected,$route.' grants exactly eligible reconciled cash');
    check($sif->plans===[]&&$sif->commits===1,$route.' completes one grant transaction');
    $snapshot=json_decode($sif->captured['entitlement'][5],true,32,JSON_THROW_ON_ERROR);
    check($snapshot['origin_contract']['provenance']==='UC019_PAID_CANONICAL_CONTRACT'
        &&$snapshot['origin_contract']['request_id']===$f->decisions[0]['REQUEST_ID'],$route.' preserves the decision/contract audit');
    if($route==='FUNDED')check($snapshot['origin_contract']['total_amount_cents']===8000
        &&$snapshot['origin_contract']['amount_cents']===1000&&$snapshot['origin_contract']['entity_amount_cents']===7000,
        'entity70 is required to reconcile course80 and never becomes student promotional credit');
    $issuedCopies[$route]=['result'=>$issued,'captured'=>$sif->captured];
    $cash=array_column(invoices($f),'TOTAL','UUID_FACTURA');
    $active=new Uc111FaultPdo(uc111ActivationPlans(operation($f),contractPlans($f),invoices($f),$cash));
    $active->captured=$sif->captured;
    $prepared=$preparation->prepare($active,$issued['uuid_entitlement'],$wrappingKey,'offline_v1');
    uc111AssertPrepared($active,$prepared,$wrappingKey,$expected);
    foreach(['PREPARED','SENT'] as $delivery){
        $replay=new Uc111FaultPdo([uc111ActivationReplayPlan($active,operation($f),$delivery)]);
        $reused=$preparation->prepare($replay,$issued['uuid_entitlement'],$wrappingKey,'offline_v1');
        check($reused['idempotency_reused']&&$reused['uuid_entitlement']===$issued['uuid_entitlement']
            &&$reused['delivery_status']===$delivery,$route.' code preparation replay preserves the same delivery');
        check($replay->captured===[]&&$replay->plans===[],$route.' replay creates no second token, grant or payment');
    }
}
foreach(['NO_ENTITY_INVOICE','ENTITY_PENDING','ENTITY_PARTIAL'] as $stage){
    $f=new NoviceUsocContractDb('FUNDED');
    $f->financing[0]['STATUS']=$stage==='NO_ENTITY_INVOICE'?'PENDING_ENTITY_INVOICE':($stage==='ENTITY_PARTIAL'?'ENTITY_PARTIAL':'ENTITY_INVOICED');
    $f->financing[0]['ENTITY_PAYMENT_STATUS']=$stage==='ENTITY_PARTIAL'?'PARTIAL':'PENDING';
    if($stage==='NO_ENTITY_INVOICE')$f->financing[0]['UUID_ENTITY_INVOICE']=null;
    $sif=new Uc111FaultPdo(linkPlans($f));$result=$link->attach($sif,712,$f->receipts[0]['UUID_FACTURA']);
    check(!$result['grant_eligible']&&$result['status']==='WAITING_FULL_PAYMENT',$stage.' waits for the other payer');
    check($sif->captured['link'][1]==='PAYMENT_PENDING',$stage.' remains explicit in SIF');
    $sif=new Uc111FaultPdo(grantPlans($f));refuses(fn()=>$grant->issueForOperation($sif,$f->novice['UUID_OPERATION']));
    check(!isset($sif->captured['grant'])&&$sif->rollbacks===1,$stage.' cannot issue a promotional right');
}
foreach(['0.00','30.00','69.99','70.01'] as $cash){
    $f=new NoviceUsocContractDb('FUNDED');$sif=new Uc111FaultPdo(grantPlans($f,$cash));
    refuses(fn()=>$grant->issueForOperation($sif,$f->novice['UUID_OPERATION']));
    check(!isset($sif->captured['grant']),'paid case labels cannot replace exact reconciled entity cash '.$cash);
}
$f=new NoviceUsocContractDb('ORDINARY');
$f->receipts[0]['IMPORT']=$f->receipts[0]['EXPECTED_AMOUNT']=$f->receipts[0]['IMPORT_ASSIGNAT']='50.00';
$f->snapshot(static function(&$s){$s['payment']['amount']='50.00';});
$sif=new Uc111FaultPdo(linkPlans($f));$result=$link->attach($sif,712,$f->receipts[0]['UUID_FACTURA']);
check(!$result['grant_eligible']&&$result['status']==='WAITING_FULL_PAYMENT','denied USOC partial50 cannot cover final contract100');
$sif=new Uc111FaultPdo(grantPlans($f));refuses(fn()=>$grant->issueForOperation($sif,$f->novice['UUID_OPERATION']));
check(!isset($sif->captured['grant']),'partial denied-USOC contract creates no grant');

// Real postcommit consumer: code preparation failure must preserve the
// already issued student10 and never instruct a new payment.
$f=new NoviceUsocContractDb('FUNDED');
$config=['novice_promotion'=>['enabled'=>true,'wrapping_key_hex'=>'','key_version'=>'v1']];
$consumer=NovicePromotionUsocPostcommit::fromConfig($config);
$sif=new Uc111FaultPdo([...linkPlans($f),...grantPlans($f)]);
$result=$consumer->afterCommit($sif,$f->financing[0]);
check(($result['novice_promotion_recovery']['retry_payment']??null)===false,'postcommit recovery never creates another CHARGE');
check(isset($sif->captured['grant'])&&$sif->captured['grant'][5]==='10.00','real postcommit consumer invokes link and student-only grant');
check(($result['novice_promotion_sync']??null)==='RECOVERY_REQUIRED'
    &&($result['novice_promotion_recovery']['stage']??null)==='CODE_PREPARATION',
    'code delivery prerequisite cannot hide the committed grant');
$replayRecord=['UUID_ENTITLEMENT'=>$result['novice_promotion']['uuid_entitlement'],
    'ORIGINAL_CASH_AMOUNT'=>'10.00','EXPIRES_AT'=>$result['novice_promotion']['expires_at'],'STATUS'=>'ISSUED'];
$replay=new Uc111FaultPdo([...linkPlans($f),rows('FROM commercial_operation WHERE',[operation($f)]),
    rows('FROM novice_promotion_grant',[$replayRecord])]);
$retried=$consumer->afterCommit($replay,$f->financing[0]);
check($retried['novice_promotion']['idempotency_reused']&&$retried['novice_promotion']['uuid_entitlement']===$replayRecord['UUID_ENTITLEMENT'],
    'postcommit retry reuses exactly the already committed student right');
check(!isset($replay->captured['grant'])&&$replay->plans===[]
    &&$retried['novice_promotion_recovery']['smtp_attempted']===false,'retry never inserts another grant or sends mail');

// With configured wrapping material the same postcommit path reaches ACTIVE,
// rather than stopping after a durable but unprepared student grant.
$f=new NoviceUsocContractDb('FUNDED');
$consumer=NovicePromotionUsocPostcommit::fromConfig(['novice_promotion'=>[
    'enabled'=>true,'wrapping_key_hex'=>$wrappingKey,'key_version'=>'offline_v1']]);
$cash=array_column(invoices($f),'TOTAL','UUID_FACTURA');
$sif=new Uc111FaultPdo([...linkPlans($f),...grantPlans($f),
    ...uc111ActivationPlans(operation($f),contractPlans($f),invoices($f),$cash)]);
$result=$consumer->afterCommit($sif,$f->financing[0]);
check(($result['novice_promotion_sync']??null)==='ELIGIBLE_FOR_GRANT'
    &&($result['novice_promotion_pending']??null)===false,'actual postcommit reaches fully prepared promotion');
uc111AssertPrepared($sif,$result['novice_promotion_code'],$wrappingKey,'10.00');
check($sif->commits===3,'link, grant and encrypted preparation each commit independently after payment');
$activeRecord=['UUID_ENTITLEMENT'=>$result['novice_promotion']['uuid_entitlement'],'ORIGINAL_CASH_AMOUNT'=>'10.00',
    'EXPIRES_AT'=>$result['novice_promotion']['expires_at'],'STATUS'=>'ACTIVE'];
$replay=new Uc111FaultPdo([...linkPlans($f),rows('FROM commercial_operation WHERE',[operation($f)]),
    rows('FROM novice_promotion_grant',[$activeRecord]),uc111ActivationReplayPlan($sif,operation($f))]);
$reused=$consumer->afterCommit($replay,$f->financing[0]);
check($reused['novice_promotion']['idempotency_reused']&&$reused['novice_promotion_code']['idempotency_reused']
    &&$reused['novice_promotion_code']['uuid_entitlement']===$activeRecord['UUID_ENTITLEMENT'],
    'actual postcommit replay reuses both the committed grant and the encrypted code');
check(array_keys($replay->captured)===['link']&&$replay->plans===[],'postcommit replay creates no second right or code');

foreach(['student_refund','entity_refund','entity_pending','entity_origin','foreign_invoice','inflated_grant','changed_face'] as $fault){
    $f=new NoviceUsocContractDb('FUNDED');$op=operation($f);$bills=invoices($f);
    $cash=array_column($bills,'TOTAL','UUID_FACTURA');$alter=null;
    if($fault==='student_refund')$cash[$bills[0]['UUID_FACTURA']]='9.99';
    if($fault==='entity_refund')$cash[$bills[1]['UUID_FACTURA']]='69.99';
    if($fault==='entity_pending'){$f->financing[0]['STATUS']='ENTITY_PARTIAL';$f->financing[0]['ENTITY_PAYMENT_STATUS']='PARTIAL';}
    if($fault==='entity_origin')$op['UUID_FACTURA']=$bills[1]['UUID_FACTURA'];
    if($fault==='foreign_invoice')$bills[1]['UUID_FACTURA']='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    if($fault==='inflated_grant')$alter=static fn(array $right):array=>array_replace($right,
        ['ORIGINAL_CASH_AMOUNT'=>'80.00','FACE_VALUE'=>'80.00','AVAILABLE_AMOUNT'=>'80.00']);
    if($fault==='changed_face')$alter=static fn(array $right):array=>array_replace($right,['FACE_VALUE'=>'80.00']);
    $sif=new Uc111FaultPdo(uc111ActivationPlans($op,contractPlans($f),$bills,$cash,$alter));
    $sif->captured=$issuedCopies['FUNDED']['captured'];
    refuses(fn()=>$preparation->prepare($sif,$issuedCopies['FUNDED']['result']['uuid_entitlement'],$wrappingKey,'offline_v1'));
    check(!isset($sif->captured['activate'])&&!isset($sif->captured['code_outbox'])&&$sif->rollbacks===1,
        $fault.' prevents activation without changing the already granted right or payment');
}
foreach(['begin_failure','read_failure','activation_race','outbox_write_failure','commit_failure','lost_commit'] as $fault){
    $f=new NoviceUsocContractDb('FUNDED');$cash=array_column(invoices($f),'TOTAL','UUID_FACTURA');
    $plans=uc111ActivationPlans(operation($f),contractPlans($f),invoices($f),$cash);$faults=[];
    if($fault==='begin_failure')$faults=['begin_false'=>true];
    if($fault==='read_failure')$plans[0]['execute_ok']=false;
    if($fault==='activation_race')$plans[count($plans)-3]['affected']=0;
    if($fault==='outbox_write_failure')$plans[count($plans)-2]['execute_ok']=false;
    if($fault==='commit_failure')$faults=['commit_false'=>true];
    if($fault==='lost_commit')$faults=['lost_commit'=>true];
    $sif=new Uc111FaultPdo($plans,$faults);$sif->captured=$issuedCopies['FUNDED']['captured'];
    $caught=null;
    try{$preparation->prepare($sif,$issuedCopies['FUNDED']['result']['uuid_entitlement'],$wrappingKey,'offline_v1');}
    catch(Throwable $error){$caught=$error;}
    check($caught!==null,$fault.' never reports an unconfirmed activation as PREPARED');
    check(!$sif->inTransaction()&&$sif->captured['grant'][5]==='10.00',
        $fault.' preserves the already committed eligible grant and closes only preparation');
    if(!in_array($fault,['commit_failure','lost_commit'],true))
        check(!isset($sif->captured['code_outbox']),$fault.' cannot leave a successfully prepared delivery');
}
echo "UC111 real USOC link/grant/postcommit: {$passed} PASS / 0 FAIL (synthetic PDO, no SMTP or real financial effects).\n";
