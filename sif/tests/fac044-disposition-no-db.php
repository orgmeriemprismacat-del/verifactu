<?php
declare(strict_types=1);
use Prisma\Sif\Service\RedsysReceiptDisposition as D;
require dirname(__DIR__).'/src/Service/RedsysReceiptDisposition.php';
require dirname(__DIR__).'/src/Service/CourseReceiptOwnershipJournal.php';
function check(bool $v):void {if (!$v) throw new LogicException('Disposition regression');}
function reject(callable $fn):void {try {$fn();} catch (DomainException) {return;} throw new LogicException('Invalid disposition accepted');}
$b=['decision'=>'NO_CAPTURE','uuid_payment'=>null,'amount_cents'=>0,'receipt_sha256'=>null];
$c=$b+['assignment_sha256'=>null,'no_refund_due'=>true];
check(D::validateFacts($b,$c)['decision']==='NO_CAPTURE');
reject(fn()=>D::validateFacts(array_replace($b,['amount_cents'=>1]),$c));
reject(fn()=>D::validateFacts($b,array_replace($c,['no_refund_due'=>false])));
$p=['decision'=>'ACCOUNTED_NO_REFUND_DUE','uuid_payment'=>'10000000-0000-4000-8000-000000000001','amount_cents'=>7200,'receipt_sha256'=>str_repeat('a',64)];
$q=$p+['assignment_sha256'=>str_repeat('b',64),'no_refund_due'=>true];
check(D::validateFacts($p,$q)['amount_cents']===7200);
foreach (['assignment_sha256'=>null,'receipt_sha256'=>str_repeat('c',64),'amount_cents'=>7199,'uuid_payment'=>'bad','decision'=>'NO_CAPTURE'] as $k=>$v)
    reject(fn()=>D::validateFacts($p,array_replace($q,[$k=>$v])));
echo "PASS terminal disposition exact bank/commercial identity and no-capture zero amount\n";
require dirname(__DIR__).'/src/Service/RedsysUnallocatedReceiptOwner.php';
require dirname(__DIR__).'/src/Service/RedsysUnallocatedReturn.php';
$bank=['decision'=>'FULL_RETURN_UNALLOCATED','uuid_payment'=>null,'amount_cents'=>7200,'receipt_sha256'=>str_repeat('a',64),
    'capture_date'=>'2025-01-01 10:00:00','return_date'=>'2025-01-02 10:00:00','return_provider_ref'=>'BANK-REFUND-1',
    'return_cents'=>7200,'original_payer_returned'=>true,'no_fiscal_document_required'=>true];
$commercial=$bank+['assignment_sha256'=>null,'no_refund_due'=>true];
$facts=D::validateFacts($bank,$commercial);
$pair=\Prisma\Sif\Service\RedsysUnallocatedReturn::payloads('1234A',$facts);
check($pair['charge']['amount']==='72.00'&&$pair['refund']['amount']==='72.00'
    && $pair['charge']['ds_order']==='1234A'&&!isset($pair['refund']['ds_order'])
    && $pair['refund']['provider_ref']==='BANK-REFUND-1'
    && $pair['charge']['idempotency_key']!==$pair['refund']['idempotency_key']
    && $pair['charge']['allocations']===[]&&$pair['refund']['allocations']===[]
    && $pair['charge']['idpag']===null&&$pair['refund']['idpag']===null);
foreach(['return_cents'=>7199,'original_payer_returned'=>false,'no_fiscal_document_required'=>false,
    'return_date'=>'2024-12-01 10:00:00','return_provider_ref'=>'invalid ref'] as $k=>$v)
    reject(fn()=>D::validateFacts(array_replace($bank,[$k=>$v]),array_replace($commercial,[$k=>$v])));
reject(fn()=>D::validateFacts($bank,array_replace($commercial,['return_provider_ref'=>'OTHER'])));
reject(fn()=>\Prisma\Sif\Service\RedsysUnallocatedReturn::payloads('1234A',array_replace($facts,['return_provider_ref'=>'1234A'])));
\Prisma\Sif\Service\RedsysUnallocatedReturn::assertSelectedReceipt(['evidence'=>[['sha256'=>str_repeat('a',64),'response'=>'0000','reported_cents'=>7200]]],$facts);
reject(fn()=>\Prisma\Sif\Service\RedsysUnallocatedReturn::assertSelectedReceipt(['evidence'=>[['sha256'=>str_repeat('b',64),'response'=>'0000','reported_cents'=>7200]]],$facts));
echo "PASS signed full custody return pair; reject partial and divergent evidence\n";
require dirname(__DIR__).'/src/Service/RedsysCustodyBalance.php';
$bc=['decision'=>'CUSTODY_BALANCE_UNALLOCATED','uuid_payment'=>null,'amount_cents'=>7200,'receipt_sha256'=>str_repeat('a',64),
    'capture_date'=>'2025-01-01 10:00:00','returns'=>[],'original_payer_returned'=>true,'no_fiscal_document_required'=>true,
    'custody_only'=>true,'bank_balance_cents'=>7200];
$cs=$bc+['assignment_sha256'=>null,'no_refund_due'=>false];
$first=D::validateFacts($bc,$cs);
check($first['bank_balance_cents']===7200 && $first['return_cents']===0);
$b2=array_replace($bc,['returns'=>[['provider_ref'=>'R-1','cents'=>2000,'date'=>'2025-01-02 10:00:00']],'bank_balance_cents'=>5200]);
$f2=D::validateFacts($b2,$b2+['assignment_sha256'=>null,'no_refund_due'=>false]);
\Prisma\Sif\Service\RedsysCustodyBalance::assertExtension($first,$f2);
$b3=array_replace($b2,['returns'=>[...$b2['returns'],['provider_ref'=>'R-2','cents'=>5200,'date'=>'2025-01-03 10:00:00']],'bank_balance_cents'=>0]);
$f3=D::validateFacts($b3,$b3+['assignment_sha256'=>null,'no_refund_due'=>true]);
\Prisma\Sif\Service\RedsysCustodyBalance::assertExtension($f2,$f3);
$p2=\Prisma\Sif\Service\RedsysCustodyBalance::payloads('1234A',$f2);$p3=\Prisma\Sif\Service\RedsysCustodyBalance::payloads('1234A',$f3);
check(count($p2)===2&&count($p3)===3&&array_intersect_key($p3,$p2)===$p2&&$p3['charge']['amount']==='72.00');
foreach ($p3 as $p) check($p['idpag']===null&&$p['allocations']===[]&&strlen($p['idempotency_key'])<=120);
reject(fn()=>\Prisma\Sif\Service\RedsysCustodyBalance::assertExtension($f2,$first));
reject(fn()=>D::validateFacts($b2,$b2+['assignment_sha256'=>null,'no_refund_due'=>true]));
foreach ([['bank_balance_cents'=>999],['custody_only'=>false],['returns'=>[$b2['returns'][0],$b2['returns'][0]]]] as $change) {
    $bad=array_replace($b2,$change);reject(fn()=>D::validateFacts($bad,$bad+['assignment_sha256'=>null,'no_refund_due'=>false]));
}
echo "PASS monotonic partial custody and exact remainder; no duplicate refs or over-return\n";
$reordered=$f2;
ksort($reordered['returns'][0]);
\Prisma\Sif\Service\RedsysCustodyBalance::assertExtension($reordered,$f3);
$handoffBank=['decision'=>'ACCOUNTED_SPECIALIST_HANDOFF','uuid_payment'=>'10000000-0000-4000-8000-000000000001',
    'amount_cents'=>7200,'receipt_sha256'=>str_repeat('a',64)];
$handoffCommercial=$handoffBank+['assignment_sha256'=>str_repeat('b',64),'no_refund_due'=>false,
    'remaining_assigned_reviewed'=>true,'handoff_sha256'=>str_repeat('c',64)];
check(D::validateFacts($handoffBank,$handoffCommercial)['handoff_sha256']===str_repeat('c',64));
foreach (['remaining_assigned_reviewed'=>false,'handoff_sha256'=>'invalid','no_refund_due'=>true] as $k=>$bad)
    reject(fn()=>D::validateFacts($handoffBank,array_replace($handoffCommercial,[$k=>$bad])));
echo "PASS specialist handoff needs separate signed assignment and reservation graph\n";
require dirname(__DIR__).'/src/Service/RedsysQuarantinedReceiptOwner.php';
$qp=['evidence'=>[['response'=>'0000','reported_cents'=>8000]]];
check(\Prisma\Sif\Service\RedsysQuarantinedReceiptOwner::overcaptureCents($qp,7200)===800);
check(\Prisma\Sif\Service\RedsysQuarantinedReceiptOwner::overcaptureCents($qp,8000)===null);
$qp['evidence'][]=['response'=>'0000','reported_cents'=>7900];
check(\Prisma\Sif\Service\RedsysQuarantinedReceiptOwner::overcaptureCents($qp,7200)===null);
echo "PASS quarantine overcapture is diagnostic only and never chooses contradictory approvals\n";
require dirname(__DIR__).'/src/Service/RedsysCustodyGiftAssignment.php';
$giftBank=array_replace($handoffBank,['decision'=>'CUSTODY_ASSIGN_GIFT_INVOICE','bank_balance_cents'=>7200]);
$giftCommercial=$giftBank+['assignment_sha256'=>str_repeat('d',64),'no_refund_due'=>true,
    'invoice_uuid'=>'20000000-0000-4000-8000-000000000001'];
$gift= D::validateFacts($giftBank,$giftCommercial);
$old=$first+['payments'=>['charge'=>$gift['uuid_payment']]];
\Prisma\Sif\Service\RedsysCustodyGiftAssignment::assertGross($old,$gift);
foreach (['bank_balance_cents'=>7199,'invoice_uuid'=>'x','no_refund_due'=>false] as $k=>$v)
    reject(fn()=>D::validateFacts($giftBank,array_replace($giftCommercial,[$k=>$v])));
foreach (['return_cents'=>1,'returns'=>[['provider_ref'=>'R-1','cents'=>1]],'bank_balance_cents'=>7199,
    'payments'=>['charge'=>'bad']] as $k=>$v)
    reject(fn()=>\Prisma\Sif\Service\RedsysCustodyGiftAssignment::assertGross(array_replace($old,[$k=>$v]),$gift));
reject(fn()=>\Prisma\Sif\Service\RedsysCustodyGiftAssignment::assertGross($old,array_replace($gift,['receipt_sha256'=>str_repeat('f',64)])));
echo "PASS strict full custody gift allocation; no partial balance or changed receipt\n";

$oldR=$f2+['payments'=>['charge'=>$gift['uuid_payment'],'return'=> '20000000-0000-4000-8000-000000000002']];
$remBank=array_replace($giftBank,['decision'=>'CUSTODY_ASSIGN_GIFT_REMAINDER','bank_balance_cents'=>5200,
    'return_cents'=>2000,'returns_sha256'=>\Prisma\Sif\Service\RedsysCustodyGiftAssignment::returnsDigest($oldR)]);
$remCommercial=$remBank+['assignment_sha256'=>str_repeat('d',64),'no_refund_due'=>true,'invoice_uuid'=>$giftCommercial['invoice_uuid']];
$rem=D::validateFacts($remBank,$remCommercial);
\Prisma\Sif\Service\RedsysCustodyGiftAssignment::assertAssignment($oldR,$rem);
foreach (['return_cents'=>1999,'bank_balance_cents'=>7200,'returns_sha256'=>str_repeat('a',64)] as $k=>$v)
    reject(fn()=>D::validateFacts($remBank,array_replace($remCommercial,[$k=>$v])));
$changed=$oldR;$changed['returns'][0]['provider_ref']='OTHER';
reject(fn()=>\Prisma\Sif\Service\RedsysCustodyGiftAssignment::assertAssignment($changed,$rem));
reject(fn()=>\Prisma\Sif\Service\RedsysCustodyGiftAssignment::assertAssignment($old,$rem));
$reordered=$oldR;ksort($reordered['returns'][0]);
check(\Prisma\Sif\Service\RedsysCustodyGiftAssignment::returnsDigest($reordered)===$rem['returns_sha256']);
echo "PASS exact REGAL custody remainder after signed original returns; changed return journal rejected\n";

require dirname(__DIR__).'/src/Service/RedsysCustodyEnrollmentAssignment.php';
use Prisma\Sif\Service\RedsysCustodyEnrollmentAssignment as E;
$enrollBank=array_replace($giftBank,['decision'=>'CUSTODY_ASSIGN_ENROLLMENT_INVOICE']);
$enrollCommercial=array_replace($giftCommercial,['decision'=>'CUSTODY_ASSIGN_ENROLLMENT_INVOICE']);
$enroll=D::validateFacts($enrollBank,$enrollCommercial);
E::assertAssignment($old,$enroll);
foreach(['bank_balance_cents'=>7199,'invoice_uuid'=>'x','no_refund_due'=>false,'assignment_sha256'=>null] as $k=>$v)
    reject(fn()=>D::validateFacts($enrollBank,array_replace($enrollCommercial,[$k=>$v])));
reject(fn()=>E::assertAssignment($oldR,$enroll));
reject(fn()=>E::assertAssignment($old,$gift));
$intent=['UUID_INTENT'=>'30000000-0000-4000-8000-000000000001','SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'123','IDPAG'=>'456',
    'CURRENCY'=>'EUR','EXPECTED_AMOUNT'=>'72.00'];
$snapshot=['inscription'=>['ID'=>123,'IDPAG'=>456,'A_PAGAR'=>'100.00','ANY'=>'2027','MES'=>'01','CURS'=>'LING'],
    'payment'=>['idpag'=>456,'amount'=>'72.00','paid_before'=>'0.00','contract_total'=>'100.00',
        'before_payment_invoice_uuid'=>$enroll['invoice_uuid']],'confirmed_billing'=>['name'=>'QA']];
$scope=E::scope($intent,$snapshot);
check($scope['amount_cents']===7200&&$scope['contract_cents']===10000&&$scope['id']===123&&$scope['idpag']===456);
foreach(['SOURCE_TYPE'=>'PACK','SOURCE_ID'=>'124','IDPAG'=>'457','EXPECTED_AMOUNT'=>'71.00','CURRENCY'=>'USD'] as $k=>$v)
    reject(fn()=>E::scope(array_replace($intent,[$k=>$v]),$snapshot));
foreach(['paid_before'=>'29.00','contract_total'=>'71.00','before_payment_invoice_uuid'=>null,'idpag'=>457] as $k=>$v){
    $bad=$snapshot;$bad['payment'][$k]=$v;reject(fn()=>E::scope($intent,$bad));
}
$prior=$snapshot;$prior['payment']['paid_before']='28.00';
$priorScope=E::scope($intent,$prior);
check(E::paidBefore($priorScope)===2800&&E::paidBefore($scope)===0);
check($priorScope['amount_cents']===7200&&$priorScope['contract_cents']===10000);
echo "PASS CURS custody assignment; exact intent and preexisting fraction bounded by contract\n";

$enrollRemBank=array_replace($remBank,['decision'=>'CUSTODY_ASSIGN_ENROLLMENT_REMAINDER']);
$enrollRemCommercial=array_replace($remCommercial,['decision'=>'CUSTODY_ASSIGN_ENROLLMENT_REMAINDER']);
$enrollRem=D::validateFacts($enrollRemBank,$enrollRemCommercial);
E::assertAssignment($oldR,$enrollRem);
reject(fn()=>E::assertAssignment($old,$enrollRem));
reject(fn()=>E::assertAssignment($changed,$enrollRem));
reject(fn()=>D::validateFacts($enrollRemBank,array_replace($enrollRemCommercial,['bank_balance_cents'=>7200])));
echo "PASS CURS residual after exact original bank return history\n";
require dirname(__DIR__).'/src/Service/TransitionalEnrollmentPaymentProjection.php';
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as P;
$case=\Prisma\Sif\Service\RedsysUnallocatedReceiptOwner::identity('1234A')['case_id'];
$root='30000000-0000-4000-8000-000000000003';
$effect=['movement_uuid'=>$root,'origin'=>null,'destination'=>123,'cents'=>5200];
$base=[123=>['idpag'=>456,'before_cents'=>0]];
$projection=P::plan('CUSTODY_CHARGE',[$effect],$base,$case);
check($projection['custody_case_id']===$case&&$projection['refund_case_id']===null);
check(P::normalizeStored($projection)===$projection&&P::recoveryDisposition($projection,[123=>0])==='APPLY'
    &&P::recoveryDisposition($projection,[123=>5200])==='ALREADY_APPLIED');
reject(fn()=>P::recoveryDisposition($projection,[123=>7200]));
$priorPlan=P::plan('CUSTODY_CHARGE',[$effect],[123=>['idpag'=>456,'before_cents'=>2800]],$case);
check($priorPlan['rows']===[['enrollment_id'=>123,'idpag'=>456,'before_cents'=>2800,'after_cents'=>8000]]);
check(P::normalizeStored($priorPlan)===$priorPlan&&P::recoveryDisposition($priorPlan,[123=>2800])==='APPLY'
    &&P::recoveryDisposition($priorPlan,[123=>8000])==='ALREADY_APPLIED');
reject(fn()=>P::recoveryDisposition($priorPlan,[123=>5200]));
reject(fn()=>P::plan('CUSTODY_CHARGE',[$effect],[123=>['idpag'=>456,'before_cents'=>-1]],$case));
reject(fn()=>P::plan('CUSTODY_CHARGE',[array_replace($effect,['origin'=>456])],$base,$case));
reject(fn()=>P::normalizeStored(array_replace($projection,['custody_case_id'=>'20000000-0000-4000-8000-000000000001'])));
$oldAccount=['schema'=>'FAC044_CUSTODY_ENROLLMENT_ACCOUNT_V1','web'=>['paid_cents'=>0,'state'=>'M','paid_date'=>null]];
$ordered=$oldAccount;ksort($ordered['web']);
check(E::accountDigest($oldAccount)===E::accountDigest($ordered));
check(E::accountDigest($oldAccount)===\Prisma\Sif\Service\RedsysCustodyGiftAssignment::digest($oldAccount));
$priorAccount=$oldAccount+['paid_before_cents'=>2800,'prior_sha256'=>str_repeat('a',64)];
$priorAccount['web']['paid_cents']=2800;
check(E::accountDigest($priorAccount)!==E::accountDigest($oldAccount));
check(E::accountDigest($priorAccount)!==E::accountDigest(array_replace($priorAccount,['prior_sha256'=>str_repeat('b',64)])));
echo "PASS custody projection canonical absolute target and idempotent retry; altered scope and legacy JSON ordering\n";
$prepId='30000000-0000-4000-8000-000000000004';$ackId='30000000-0000-4000-8000-000000000005';
$prepareRow=['UUID_EVENT'=>$prepId,'RESOURCE_TYPE'=>'TRANSITIONAL_FUND_PROJECTION','RESOURCE_ID'=>'123',
    'CORRELATION_ID'=>$projection['operation'],'ACTION'=>'FUND_PROJECTION_PREPARED','RESULT'=>'PENDING','CAUSATION_ID'=>null,
    'BEFORE_HASH'=>null,'AFTER_HASH'=>$projection['sha256'],'CHANGESET_JSON'=>json_encode($projection,JSON_THROW_ON_ERROR)];
$ackRow=array_replace($prepareRow,['UUID_EVENT'=>$ackId,'ACTION'=>'FUND_PROJECTION_ACK','RESULT'=>'APPLIED','CAUSATION_ID'=>$prepId]);
check(P::decodeJournal($projection['operation'],[$prepareRow])['acknowledged']===false);
check(P::decodeJournal($projection['operation'],[$prepareRow,$ackRow])['acknowledged']===true);
reject(fn()=>P::decodeJournal($projection['operation'],[$prepareRow,array_replace($ackRow,['CAUSATION_ID'=>$root])]));
reject(fn()=>P::decodeJournal($projection['operation'],[$prepareRow,$ackRow,$ackRow]));
$oldTransfer=P::plan('TRANSFER',[['movement_uuid'=>$root,'origin'=>123,'destination'=>124,'cents'=>100]],
    [123=>['idpag'=>456,'before_cents'=>500],124=>['idpag'=>457,'before_cents'=>0]]);
check(!isset($oldTransfer['custody_case_id'])&&P::normalizeStored($oldTransfer)===$oldTransfer);
echo "PASS custody causal PREPARE/ACK, replay and unchanged legacy transfer journal\n";

require dirname(__DIR__).'/src/Service/RedsysSpecialistExcessReservation.php';
require dirname(__DIR__).'/src/Domain/DecimalAmount.php';
$lot='30000000-0000-4000-8000-000000000010';
$grant=['actor_id'=>'qa-operator','manage'=>true,'decide'=>true];
$part=['enrollment_id'=>123,'cents'=>800,'paid_cents'=>8000,'protected_cents'=>7200,
    'owner_key'=>str_repeat('a',64),'certificate_fingerprint'=>str_repeat('b',64)];
$selection=['lots'=>[$lot=>$part],'grants'=>[$grant]];
$bank=array_replace($handoffBank,['decision'=>'ACCOUNTED_SPECIALIST_RESERVE','reservation'=>$selection]);
$commercial=$bank+['assignment_sha256'=>str_repeat('e',64),'no_refund_due'=>false,'remaining_assigned_reviewed'=>true];
$verified=D::validateFacts($bank,$commercial);
check($verified['reservation']['lots'][$lot]['cents']===800);
$S=\Prisma\Sif\Service\RedsysSpecialistExcessReservation::class;
$S::assertMemberExcess([$part],8000,7200);
reject(fn()=>$S::assertMemberExcess([$part,$part],8000,7200));
reject(fn()=>$S::assertMemberExcess([$part],8000,7100));
reject(fn()=>$S::assertMemberExcess([$part],7900,7200));
foreach(['cents'=>801,'protected_cents'=>7201,'owner_key'=>'invalid','enrollment_id'=>0] as $k=>$v){
    $bad=$selection;$bad['lots'][$lot][$k]=$v;
    reject(fn()=>D::validateFacts(array_replace($bank,['reservation'=>$bad]),array_replace($commercial,['reservation'=>$bad])));
}
$bad=$selection;$bad['grants'][0]['decide']=false;
reject(fn()=>D::validateFacts(array_replace($bank,['reservation'=>$bad]),array_replace($commercial,['reservation'=>$bad])));
$bad=$selection;$bad['lots'][$lot]['cents']=799;
reject(fn()=>D::validateFacts($bank,array_replace($commercial,['reservation'=>$bad])));
echo "PASS signed specialist excess, exact protected price, roster grants, aggregate member cap and divergent attestations\n";
$line=['ID'=>'17','TOTAL'=>'100.00','DESC_IMPORT'=>'0.00','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'123'];
$discount=['ID'=>'18','TOTAL'=>'-28.00','DESC_IMPORT'=>'28.00','SOURCE_TYPE'=>null,'SOURCE_ID'=>null];
check(E::productLine([$line,$discount],123,7200)===17);
check(E::productLine([$line],123,10000)===17);
reject(fn()=>E::productLine([$line,$discount],123,7100));
reject(fn()=>E::productLine([$line,$line],123,20000));
reject(fn()=>E::productLine([$line,array_replace($discount,['SOURCE_ID'=>'124'])],123,7200));
reject(fn()=>E::productLine([$line,array_replace($discount,['DESC_IMPORT'=>'27.00'])],123,7200));
echo "PASS custody F1 with explicit discount lines; correct positive product allocation only\n";
$one='30000000-0000-4000-8000-000000000011';
$two='30000000-0000-4000-8000-000000000012';
$u='30000000-0000-4000-8000-000000000013';
$inv='30000000-0000-4000-8000-000000000014';
$raw=[$one=>['IMPORT'=>'12.00'],$two=>['IMPORT'=>'16.00']];
$logical=[['UUID_MOVEMENT'=>$one,'UUID_PAYMENT'=>$u,'UUID_FACTURA'=>$inv,'ID_FACTURA_LINIA'=>17,
    'ID_INSC_DESTI'=>123,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR','IMPORT'=>'12.00']];
$logical[]=array_replace($logical[0],['UUID_MOVEMENT'=>$two,'IMPORT'=>'16.00']);
check(array_keys(E::priorLogicalGraph($raw,array_reverse($logical),$u,$inv,17,123))===[$one,$two]);
reject(fn()=>E::priorLogicalGraph($raw,[$logical[0]],$u,$inv,17,123));
foreach(['UUID_MOVEMENT'=>$one,'ID_INSC_DESTI'=>124,'IMPORT'=>'15.99','ID_FACTURA_LINIA'=>18] as $k=>$v)
    reject(fn()=>E::priorLogicalGraph($raw,[$logical[0],array_replace($logical[1],[$k=>$v])],$u,$inv,17,123));
echo "PASS prior historical/direct physical roots exactly conserved with canonical F1 attribution\n";
