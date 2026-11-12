<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/support/Uc111FaultPdo.php';
require __DIR__.'/Support/NoviceUsocContractFixture.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NovicePromotionDeliveryAttemptService;
use Prisma\Sif\Service\NovicePromotionRedemptionService;
use Prisma\Sif\Service\NovicePromotionPaidContractGuard;

$passed=0;
function pcCheck(bool $ok,string $reason):void{global $passed;if(!$ok)throw new RuntimeException($reason);++$passed;}
function pcRows(string $sql,array $data):array{return ['sql'=>$sql,'rows'=>$data];}
function pcRefuses(callable $run,int $code=409):void{
    try{$run();}catch(SifException $e){pcCheck($e->getCode()===$code,'explicit fail-closed consumer outcome');return;}
    throw new RuntimeException('Consumer accepted an ineligible or unverified paid origin');
}
function pcOperation(NoviceUsocContractDb $f):array{return $f->novice+[
    'CURRENCY'=>'EUR','STATUS'=>'PAID','UUID_FACTURA'=>$f->receipts[0]['UUID_FACTURA']];}
function pcContractPlans(NoviceUsocContractDb $f):array{
    $p=[pcRows('FROM commercial_operation op',[]),pcRows('FROM usoc_validation_decision',$f->decisions),
        pcRows('FROM commercial_operation_party p',$f->people),pcRows('FROM payment_transaction pt',$f->receipts)];
    if($f->apOperations!==[])array_push($p,pcRows('FROM commercial_operation WHERE',$f->apOperations),
        pcRows('FROM discount_validation WHERE',$f->apValidations),pcRows('FROM commercial_operation_line',$f->apLines),
        pcRows('FROM commercial_operation_party',$f->apPeople));
    if($f->financing!==[])$p[]=pcRows('FROM usoc_financing_case',$f->financing);
    return $p;
}
function pcGuardPlans(NoviceUsocContractDb $f,?string $entityCash=null):array{
    $invoices=[['UUID_FACTURA'=>$f->receipts[0]['UUID_FACTURA'],'TOTAL'=>$f->receipts[0]['IMPORT'],
        'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PAID']];
    if($f->financing!==[])$invoices[]=['UUID_FACTURA'=>$f->financing[0]['UUID_ENTITY_INVOICE'],
        'TOTAL'=>$f->financing[0]['ENTITY_AMOUNT'],'ESTAT_FACTURA'=>'ISSUED',
        'ESTAT_COBRAMENT'=>$f->financing[0]['ENTITY_PAYMENT_STATUS']];
    $p=[pcRows('FROM commercial_operation WHERE',[pcOperation($f)]),...pcContractPlans($f),
        pcRows('FROM factura f',$invoices),pcRows('FROM payment_allocation',[['NET_CASH'=>$f->receipts[0]['IMPORT']]])];
    if($f->financing!==[])$p[]=pcRows('FROM payment_allocation',[['NET_CASH'=>$entityCash??$f->financing[0]['ENTITY_AMOUNT']]]);
    return $p;
}
function pcRight(NoviceUsocContractDb $f):array{
    $amount=$f->receipts[0]['IMPORT'];
    return ['UUID_ENTITLEMENT'=>'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee','RIGHT_STATUS'=>'ACTIVE',
        'STATUS'=>'ACTIVE','ENTITLEMENT_STATUS'=>'ACTIVE','ENTITLEMENT_TYPE'=>'FUTURE_DISCOUNT','CURRENCY'=>'EUR',
        'CODE_HASH'=>str_repeat('e',64),'EXPIRES_AT'=>'2027-11-12 12:00:00','HOLDER_PARTY_KEY'=>'person:student',
        'ISSUED_AT'=>'2026-11-12 09:00:00','ORIGIN_UUID_OPERATION'=>$f->novice['UUID_OPERATION'],
        'ORIGINAL_CASH_AMOUNT'=>$amount,'AVAILABLE_AMOUNT'=>$amount,'VALIDATION_STATUS'=>'VALIDATED',
        'ENROLLMENT_ID'=>712,'ORIGIN_STATUS'=>'PAID','ORIGIN_NET_AMOUNT'=>$f->novice['NET_AMOUNT'],
        'VERIFIED_EMAIL'=>'synthetic-student@example.invalid','VERIFIED_AT'=>'2026-11-12 10:00:00',
        'OUTBOX_STATUS'=>'QUEUED','DELIVERY_STATUS'=>'SENT','CLAIM_ID'=>null,'CLAIMED_AT'=>null,
        'NEXT_ATTEMPT_AT'=>null,'ATTEMPTS'=>0,'TOKEN_CIPHERTEXT'=>'sealed-fixture','TOKEN_NONCE'=>'nonce',
        'TOKEN_TAG'=>'tag','WRAP_KEY_VERSION'=>'v1'];
}
function pcClaimPlans(NoviceUsocContractDb $f,array $right,?string $entityCash=null,bool $load=false):array{
    $p=[pcRows('g.ORIGINAL_CASH_AMOUNT',[$right]),pcRows('FROM commercial_operation_party',[['PARTY_KEY'=>'person:student']]),
        ...pcGuardPlans($f,$entityCash)];
    if(!$load)$p[]=['sql'=>'UPDATE novice_promotion_code_outbox','capture'=>'claim'];
    return $p;
}
function pcDestination():array{return ['UUID_OPERATION'=>'dddddddd-dddd-4ddd-8ddd-dddddddddddd',
    'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'900','PRODUCT_TYPE'=>'CURS','CURRENCY'=>'EUR','STATUS'=>'READY_FOR_PAYMENT',
    'UUID_FACTURA'=>null,'UUID_INTENT'=>null,'CREATED_AT'=>'2026-11-12 11:00:00',
    'NET_AMOUNT'=>'20.00','GROSS_AMOUNT'=>'20.00','DISCOUNT_AMOUNT'=>'0.00',
    'PRICE_SNAPSHOT_JSON'=>json_encode(['novice_promotion_quote'=>[
        'stage'=>'BEFORE_PROMOTION','source'=>'TRUSTED_SIF_PRICING','ordinary_net'=>'20.00']])];}
function pcReservePlans(NoviceUsocContractDb $f,array $right,?string $entityCash=null):array{return [
    pcRows('g.ORIGINAL_CASH_AMOUNT',[$right]),pcRows('FROM novice_promotion_application',[]),
    pcRows('FROM commercial_operation WHERE',[pcDestination()]),
    pcRows('FROM commercial_operation_party',[['PARTY_KEY'=>'person:student']]),
    pcRows('FROM novice_promotion_application',[]),...pcGuardPlans($f,$entityCash),
    ['sql'=>'UPDATE novice_promotion_grant','capture'=>'debit'],
    ['sql'=>'INSERT INTO novice_promotion_application','capture'=>'reservation'],
    ['sql'=>'INSERT INTO commercial_entitlement_event']];}
function pcApplication(array $right):array{return ['UUID_APPLICATION'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'UUID_ENTITLEMENT'=>$right['UUID_ENTITLEMENT'],'UUID_DESTINATION_OPERATION'=>pcDestination()['UUID_OPERATION'],
    'STATUS'=>'RESERVED','RESERVATION_EXPIRES_AT'=>'2026-11-12 14:00:00',
    'AMOUNT'=>'5.00','DESTINATION_ORDINARY_NET_AMOUNT'=>'20.00'];}
function pcConfirmPlans(NoviceUsocContractDb $f,array $right,?string $entityCash=null):array{
    $a=pcApplication($right);$d=pcDestination();
    $d['STATUS']='PAID';$d['UUID_FACTURA']='ffffffff-ffff-4fff-8fff-ffffffffffff';
    $d['NET_AMOUNT']='15.00';$d['DISCOUNT_AMOUNT']='5.00';
    $d['PRICE_SNAPSHOT_JSON']=json_encode(['novice_promotion_application'=>[
        'uuid_application'=>$a['UUID_APPLICATION'],'uuid_entitlement'=>$right['UUID_ENTITLEMENT'],
        'amount'=>'5.00','ordinary_net_before_promotion'=>'20.00']]);
    return [pcRows('FROM novice_promotion_application',[['UUID_ENTITLEMENT'=>$right['UUID_ENTITLEMENT']]]),
        pcRows('FROM commercial_entitlement',[['UUID_ENTITLEMENT'=>$right['UUID_ENTITLEMENT']]]),
        pcRows('FROM novice_promotion_application',[$a]),pcRows('g.ORIGINAL_CASH_AMOUNT',[$right]),
        ...pcGuardPlans($f,$entityCash),pcRows('FROM commercial_operation WHERE',[$d]),
        pcRows('FROM commercial_operation_party',[['PARTY_KEY'=>'person:student']]),
        pcRows('FROM factura WHERE',[['UUID_FACTURA'=>$d['UUID_FACTURA'],'TOTAL'=>'15.00',
            'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PAID','TIPUS_FACTURA'=>'F2']]),
        pcRows('FROM payment_allocation',[['NET_CASH'=>'15.00']]),pcRows('FROM fact_rels',[['ID'=>99]]),
        ['sql'=>'UPDATE novice_promotion_application','capture'=>'application'],
        ['sql'=>'INSERT INTO commercial_entitlement_event']];
}

$now=new DateTimeImmutable('2026-11-12 12:00:00',new DateTimeZone('UTC'));
$delivery=new NovicePromotionDeliveryAttemptService(new UuidGenerator());
$redemption=new NovicePromotionRedemptionService(new UuidGenerator());
foreach(['ORDINARY','AP','AFFILIATE','FUNDED'] as $route){
    $f=new NoviceUsocContractDb($route);$r=pcRight($f);
    $sif=new Uc111FaultPdo(pcClaimPlans($f,$r));
    $claim=$delivery->claim($sif,$r['UUID_ENTITLEMENT'],$now);
    pcCheck($claim['status']==='CLAIMED'&&isset($sif->captured['claim'])&&$sif->plans===[],
        $route.' actual delivery claim accepts the final reconciled contract');
    $r['OUTBOX_STATUS']='SENDING';$r['CLAIM_ID']=$claim['claim_id'];$r['CLAIMED_AT']='2026-11-12 12:00:00';
    $sif=new Uc111FaultPdo(pcClaimPlans($f,$r,null,true));
    $sealed=$delivery->loadClaimForPrivateMailer($sif,$r['UUID_ENTITLEMENT'],$r['CLAIM_ID'],$now);
    pcCheck($sealed['ciphertext']==='sealed-fixture'&&$sif->plans===[]&&$sif->commits===1,
        $route.' private handoff revalidates every payer before exposing sealed code');
    $sif=new Uc111FaultPdo(pcReservePlans($f,$r));
    $reserved=$redemption->reserveForHolder($sif,'person:student',pcDestination()['UUID_OPERATION'],
        'synthetic-reservation-'.$route,$now->modify('+2 hours'),'5.00',$now);
    pcCheck($reserved['status']==='RESERVED'&&$reserved['reserved_amount']==='5.00'
        &&$sif->captured['debit'][0]==='5.00'&&$sif->plans===[],
        $route.' authenticated redemption debits only the chosen student balance');
    if($route==='FUNDED')pcCheck($reserved['available_amount']==='5.00',
        'funded enrollment keeps only student10, never entity70 or total80');
    $sif=new Uc111FaultPdo(pcConfirmPlans($f,$r));
    $applied=$redemption->confirmApplied($sif,pcApplication($r)['UUID_APPLICATION'],
        'ffffffff-ffff-4fff-8fff-ffffffffffff',$now);
    pcCheck($applied['status']==='APPLIED'&&$applied['applied_amount']==='5.00'
        &&isset($sif->captured['application'])&&$sif->plans===[],
        $route.' settlement confirms the exact reservation after rechecking paid source');
}

foreach(['0.00','30.00','69.99','70.01'] as $cash){
    $f=new NoviceUsocContractDb('FUNDED');$r=pcRight($f);
    $sif=new Uc111FaultPdo(pcClaimPlans($f,$r,$cash));
    pcRefuses(fn()=>$delivery->claim($sif,$r['UUID_ENTITLEMENT'],$now));
    pcCheck(!isset($sif->captured['claim'])&&$sif->rollbacks===1,'unreconciled entity cash cannot claim a code');
    $sif=new Uc111FaultPdo(pcReservePlans($f,$r,$cash));
    pcRefuses(fn()=>$redemption->reserveForHolder($sif,'person:student',pcDestination()['UUID_OPERATION'],
        'negative-cash',$now->modify('+2 hours'),'5.00',$now));
    pcCheck(!isset($sif->captured['debit'])&&$sif->rollbacks===1,'unreconciled entity cash cannot spend a grant');
    $sif=new Uc111FaultPdo(pcConfirmPlans($f,$r,$cash));
    pcRefuses(fn()=>$redemption->confirmApplied($sif,pcApplication($r)['UUID_APPLICATION'],
        'ffffffff-ffff-4fff-8fff-ffffffffffff',$now));
    pcCheck(!isset($sif->captured['application']),'unreconciled source cannot confirm a later application');
}
foreach(['VALIDATION_STATUS'=>'REJECTED','EXPIRES_AT'=>'2026-11-11 12:00:00','RIGHT_STATUS'=>'CANCELLED'] as $key=>$value){
    $f=new NoviceUsocContractDb('ORDINARY');$r=pcRight($f);$r[$key]=$value;
    $sif=new Uc111FaultPdo([pcRows('g.ORIGINAL_CASH_AMOUNT',[$r])]);
    pcRefuses(fn()=>$delivery->claim($sif,$r['UUID_ENTITLEMENT'],$now));
    pcCheck(!isset($sif->captured['claim']),'revoked or expired delivery never claims');
    $r['OUTBOX_STATUS']='SENDING';$r['CLAIM_ID']='cccccccc-cccc-4ccc-8ccc-cccccccccccc';
    $r['CLAIMED_AT']='2026-11-12 12:00:00';
    $sif=new Uc111FaultPdo([pcRows('g.ORIGINAL_CASH_AMOUNT',[$r])]);
    pcRefuses(fn()=>$delivery->loadClaimForPrivateMailer($sif,$r['UUID_ENTITLEMENT'],$r['CLAIM_ID'],$now));
    pcCheck($sif->rollbacks===1,'revocation after claim still prevents the private sealed-code handoff');
    if($key==='RIGHT_STATUS')$r['ENTITLEMENT_STATUS']=$r['STATUS']=$value;
    $sif=new Uc111FaultPdo([pcRows('g.ORIGINAL_CASH_AMOUNT',[$r]),pcRows('FROM novice_promotion_application',[])]);
    pcRefuses(fn()=>$redemption->reserveForHolder($sif,'person:student',pcDestination()['UUID_OPERATION'],
        'negative-eligibility',$now->modify('+2 hours'),'5.00',$now));
    pcCheck(!isset($sif->captured['debit']),'revoked or expired grant never debits');
    $sif=new Uc111FaultPdo(array_slice(pcConfirmPlans($f,$r),0,4));
    pcRefuses(fn()=>$redemption->confirmApplied($sif,pcApplication($r)['UUID_APPLICATION'],
        'ffffffff-ffff-4fff-8fff-ffffffffffff',$now));
    pcCheck(!isset($sif->captured['application']),'revocation before settlement prevents application confirmation');
}

$f=new NoviceUsocContractDb('FUNDED');$r=pcRight($f);$r['ORIGINAL_CASH_AMOUNT']='80.00';
$sif=new Uc111FaultPdo(pcClaimPlans($f,$r));
pcRefuses(fn()=>$delivery->claim($sif,$r['UUID_ENTITLEMENT'],$now));
pcCheck(!isset($sif->captured['claim']),'full course80 cannot masquerade as the student10 grant');
$r=pcRight($f);$r['AVAILABLE_AMOUNT']='80.00';
$sif=new Uc111FaultPdo(pcReservePlans($f,$r));
pcRefuses(fn()=>$redemption->reserveForHolder($sif,'person:student',pcDestination()['UUID_OPERATION'],
    'overstated-available',$now->modify('+2 hours'),'20.00',$now));
pcCheck(!isset($sif->captured['debit']),'available80 cannot authorize spending beyond the student10 grant');
$plans=pcGuardPlans($f);$plans[0]['rows'][0]['UUID_FACTURA']=$f->financing[0]['UUID_ENTITY_INVOICE'];
$sif=new Uc111FaultPdo($plans);$sif->beginTransaction();
pcRefuses(fn()=>NovicePromotionPaidContractGuard::assertReconciled($sif,$f->novice['UUID_OPERATION'],1000));
$sif->rollBack();
$plans=pcGuardPlans($f);$plans[0]['sql_state']='HY000';
$sif=new Uc111FaultPdo($plans);$sif->beginTransaction();
pcRefuses(fn()=>NovicePromotionPaidContractGuard::assertReconciled($sif,$f->novice['UUID_OPERATION'],1000),503);
$sif->rollBack();
echo "UC111 paid contract consumers: {$passed} PASS / 0 FAIL (actual claim/handoff/reserve/confirm, synthetic PDO, no SMTP).\n";
