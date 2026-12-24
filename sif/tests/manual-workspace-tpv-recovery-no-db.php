<?php
declare(strict_types=1);
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/ManualLinkedSettlementPolicy.php';
require __DIR__.'/../src/Service/ManualWorkspaceTpvRecovery.php';
use Prisma\Sif\Service\ManualWorkspaceTpvRecovery as Tpv;
function check(bool $ok):void{if(!$ok)throw new RuntimeException('assertion failed');}
function reject(callable $f):void{try{$f();}catch(\Prisma\Sif\Exception\SifException|DomainException $e){return;}throw new RuntimeException('expected rejection');}
$scope=['kind'=>'CURS','idpag'=>15,'member_ids'=>[5],'net'=>'95.00','paid'=>'0.00'];
$order='1234AB';$hash=str_repeat('a',64);
$i=['DS_ORDER'=>$order,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'5','IDPAG'=>15,'CURRENCY'=>'EUR','TERMINAL'=>'1','STATUS'=>'PENDING',
    'UUID_INTENT'=>'12345678-1234-4234-8234-123456789abc','EXPECTED_AMOUNT'=>'95.00',
    'SNAPSHOT_JSON'=>json_encode(['inscription'=>['ID'=>5],'payment'=>['idpag'=>15,'amount'=>'95.00']])];
$n=['ID'=>2,'DS_ORDER'=>$order,'IDPAG'=>15,'STATUS'=>'VALIDATED','SIGNATURE_VALID'=>1,'PAYLOAD_HASH'=>$hash,'IMPORT'=>'95.00','RESPONSE_CODE'=>'0000','TERMINAL'=>'1','CURRENCY_CODE'=>'978'];
$s=['DS_ORDER'=>$order,'STATUS'=>'CAPTURED','PAYLOAD_HASH'=>$hash,'IMPORT'=>'95.00','RESPONSE_CODE'=>'0000'];
check(Tpv::evidence($scope,$i,$n,$s,$order)['notification_id']===2);
foreach(['SIGNATURE_VALID'=>0,'IDPAG'=>16,'IMPORT'=>'96.00','TERMINAL'=>'2','STATUS'=>'DENIED','DS_ORDER'=>'1234ab'] as $key=>$bad){
    $x=$n;$x[$key]=$bad;reject(fn()=>Tpv::evidence($scope,$i,$x,$s,$order));
}
$x=$s;$x['PAYLOAD_HASH']=str_repeat('b',64);reject(fn()=>Tpv::evidence($scope,$i,$n,$x,$order));
$x=$i;$x['STATUS']='CANCELLED';reject(fn()=>Tpv::evidence($scope,$x,$n,$s,$order));
foreach(['PACK','GRUP'] as $kind){
    $scope['kind']=$kind;$scope['member_ids']=[5,6];
    $i['SOURCE_TYPE']=$kind;$i['SNAPSHOT_JSON']=json_encode(['items'=>[['inscription'=>['ID'=>6,'IDPAG'=>15]],['inscription'=>['ID'=>5,'IDPAG'=>15]]],
        'payment'=>['idpag'=>15,'amount'=>'95.00']]);
    check(Tpv::evidence($scope,$i,$n,$s,$order)['member_ids']===[5,6]);
    $x=$scope;$x['member_ids']=[5];reject(fn()=>Tpv::evidence($x,$i,$n,$s,$order));
}
check(Tpv::TERMINAL_RELEASED===false);
echo "manual TPV signed evidence scope: PASS\n";

$receipt=['UUID_PAYMENT'=>'11111111-1111-4111-8111-111111111111','DS_ORDER'=>'TESTORDER',
    'METODE'=>'REDSYS','TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IDPAG'=>123,'IMPORT'=>'95.00'];
$ev=['amount'=>'95.00','idpag'=>123];
$alloc=['UUID_FACTURA'=>'22222222-2222-4222-8222-222222222222','IMPORT_ASSIGNAT'=>'95.00',
    'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED','OWNED'=>1,'FISCAL_ALTA'=>1];
$states=[
    ['SIGNED_WITHOUT_JOB',[],[],null,'SIGNED_WITHOUT_JOB'],
    ['SIGNED_WITHOUT_JOB',[$receipt],[],null,'RECEIPT_WITHOUT_FISCAL_RESULT'],
    ['INCIDENT',[$receipt],[$alloc],null,'RECEIPT_WITH_FISCAL_RESULT'],
    ['INCIDENT',[$receipt],[array_replace($alloc,['IMPORT_ASSIGNAT'=>'25.00'])],null,'RECEIPT_PARTIALLY_INVOICED'],
    ['PROCESSED',[$receipt],[],null,'REVIEW_REQUIRED'],
    ['PROCESSED',[$receipt],[$alloc],['UUID_PAYMENT'=>$receipt['UUID_PAYMENT'],'UUID_FACTURA'=>$alloc['UUID_FACTURA']],'PROCESSED'],
    ['QUEUED',[$receipt],[],null,'QUEUED'],
    ['INCIDENT',[$receipt,$receipt],[],null,'REVIEW_REQUIRED'],
    ['INCIDENT',[array_replace($receipt,['IDPAG'=>1])],[],null,'REVIEW_REQUIRED'],
    ['INCIDENT',[$receipt],[array_replace($alloc,['IMPORT_ASSIGNAT'=>'95.01'])],null,'REVIEW_REQUIRED'],
    ['INCIDENT',[$receipt],[array_replace($alloc,['OWNED'=>0])],null,'REVIEW_REQUIRED'],
    ['PROCESSED',[$receipt],[array_replace($alloc,['FISCAL_ALTA'=>0])],['UUID_PAYMENT'=>$receipt['UUID_PAYMENT'],'UUID_FACTURA'=>$alloc['UUID_FACTURA']],'REVIEW_REQUIRED'],
];
foreach($states as [$state,$payments,$allocs,$job,$want]){
    $actual=\Prisma\Sif\Service\ManualWorkspaceTpvRecovery::receiptState($ev,'TESTORDER',$state,$payments,$allocs,$job);
    if($actual!==$want)throw new RuntimeException("TPV state: $actual != $want");
}
echo "PASS confirmed TPV receipt is never re-enqueued or falsely marked processed\n";

$incidentEvidence=['uuid_intent'=>'33333333-3333-4333-8333-333333333333','notification_id'=>14];
$incident=['ID'=>2,'UUID_JOB'=>'44444444-4444-4444-8444-444444444444','UUID_INTENT'=>$incidentEvidence['uuid_intent'],
    'NOTIFICATION_ID'=>14,'STATUS'=>'INCIDENT','ATTEMPTS'=>3,'LOCKED_AT'=>null,'LOCKED_BY'=>null,'RESULT_JSON'=>null,
    'UUID_FACTURA'=>null,'UUID_PAYMENT'=>null,'PROCESSED_AT'=>null];
if(!\Prisma\Sif\Service\ManualWorkspaceTpvRecovery::retryableIncident($incident,$incidentEvidence))
    throw new RuntimeException('Verified original terminal incident');
foreach(['UUID_FACTURA','UUID_PAYMENT','LOCKED_AT','LOCKED_BY','RESULT_JSON','PROCESSED_AT'] as $field){
    if(\Prisma\Sif\Service\ManualWorkspaceTpvRecovery::retryableIncident(array_replace($incident,[$field=>'not-null']),$incidentEvidence))
        throw new RuntimeException('Incident carries a result or lease: '.$field);
}
foreach(['QUEUED','PROCESSING','RETRY','PROCESSED'] as $state){
    if(\Prisma\Sif\Service\ManualWorkspaceTpvRecovery::retryableIncident(array_replace($incident,['STATUS'=>$state]),$incidentEvidence))
        throw new RuntimeException('Incorrect retry state');
}
echo "PASS terminal incident retry requires original job and no result or lease\n";
