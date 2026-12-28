<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Exception/SifException.php';
foreach(['ManualLinkedSettlementPolicy','ManualIndependentHistoricalAuthorization','CourseCommercialReceiptScope',
    'Uc023HistoricalCommercialReconciliation','Uc023ManualCommercialSnapshotProducer','Uc023PendingTpvTransfer'] as $name)
    require_once __DIR__.'/../src/Service/'.$name.'.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc023PendingTpvTransfer as Rule;
use Prisma\Sif\Service\Uc023ManualCommercialSnapshotProducer as Producer;
function check(bool $value,string $label):void {if(!$value)throw new RuntimeException($label);}
function operation(string $uuid,string $intent,string $amount,string $before='0.00'):array {
    return ['UUID_OPERATION'=>$uuid,'IDEMPOTENCY_KEY'=>'UC014|'.$uuid,
        'UUID_INTENT'=>$intent,'STATUS'=>'INTENT_CREATED','UUID_FACTURA'=>null,'UUID_PAYMENT'=>null,
        'OPERATION_TYPE'=>'COURSE_PAYMENT','SOURCE_CHANNEL'=>'WEB','SOURCE_TYPE'=>'CURS_PAYMENT',
        'SOURCE_ID'=>'ID_INSC:10|IDPAG:20|PAID_BEFORE:'.Prisma\Sif\Service\ManualLinkedSettlementPolicy::cents($before),
        'PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>'VEU','PRODUCT_EDITION'=>'2027/01',
        'CLASSIFICATION'=>'BILLABLE','CLASSIFICATION_REASON'=>'INSTALLMENT_PAYMENT_DUE',
        'CURRENCY'=>'EUR','GROSS_AMOUNT'=>$amount,'DISCOUNT_AMOUNT'=>'0.00','NET_AMOUNT'=>$amount,
        'PRICE_SNAPSHOT_JSON'=>json_encode(['source'=>'legacy_pending_balance','contract_total'=>'60.00',
            'paid_before'=>$before,'requested_amount'=>$amount,'fractional'=>true]),
        'TAX_SNAPSHOT_JSON'=>'{}'];
}
function intent(array $op,string $uuid,string $order):array{
    $p=json_decode($op['PRICE_SNAPSHOT_JSON'],true);
    return ['UUID_INTENT'=>$uuid,'DS_ORDER'=>$order,'STATUS'=>'PENDING','SOURCE_TYPE'=>'CURS',
        'SOURCE_ID'=>'10','IDPAG'=>20,'CURRENCY'=>'EUR','EXPECTED_AMOUNT'=>$op['NET_AMOUNT'],
        'SNAPSHOT_JSON'=>json_encode(['operation'=>['uuid'=>$op['UUID_OPERATION']],
            'inscription'=>['ID'=>10,'CURS'=>'VEU','ANY'=>2027,'MES'=>'01'],
            'course'=>['DATAI'=>'2027-01-11','DATAF'=>'2027-02-02'],'discount'=>null,
            'payment'=>['idpag'=>20,'amount'=>$op['NET_AMOUNT'],'paid_before'=>$p['paid_before'],
                'contract_total'=>$p['contract_total'],'fractional'=>$p['fractional']]])];
}
$a=operation('operation-a','intent-a','60.00');
$b=operation('operation-b','intent-b','25.00');
$i=intent($a,'intent-a','123456789012');
$j=intent($b,'intent-b','123456789013');
$k=intent($a,'intent-c','123456789014');
$transfer=operation('manual','unused','35.00');
$transfer['SOURCE_CHANNEL']='INTRANET';$transfer['STATUS']='READY_FOR_PAYMENT';$transfer['UUID_INTENT']=null;
$p=json_decode($transfer['PRICE_SNAPSHOT_JSON'],true);
$p['contract_gross']='60.00';$p['contract_discount']='0.00';
$transfer['PRICE_SNAPSHOT_JSON']=json_encode($p);
$transfer['TAX_SNAPSHOT_JSON']=json_encode(['course_start_date'=>'2027-01-11','course_end_date'=>'2027-02-02']);
$original=[$a,$b,$i,$j,$k];
$proof=Rule::validateSet([$a,$b],[$k,$j,$i],10,20,$transfer);
check(array_column($proof,'amount')===['60.00','25.00','60.00'],'Each original amount conserved');
check($proof===Rule::validateSet([$b,$a],[$i,$j,$k],10,20,$transfer),'Stable proof order');
check(count(Rule::validateSet([$a],[$i],10,20,$transfer))===1,'One different amount');
check(count(Rule::validateSet([$a],[$i,$k],10,20,$transfer))===2,'Multiple same operation');
$new=Rule::independentOperation($transfer,$proof);
check($new['UUID_OPERATION']==='manual'&&$new['NET_AMOUNT']==='35.00'
    &&$new['IDEMPOTENCY_KEY']==='UC023|MANUAL_TRANSFER|'.$transfer['SOURCE_ID'],'Distinct transfer event');
check([$a,$b,$i,$j,$k]===$original,'Original operations and intents untouched');
check(json_decode($new['PRICE_SNAPSHOT_JSON'],true)['pending_tpv_transfer_set']===$proof,'Complete set bound to monetary event');
$laterOp=operation('operation-later','intent-later','15.00','35.00');
$laterIntent=intent($laterOp,'intent-later','123456789015');
check(count(Rule::validateSet([$a,$laterOp],[$i,$laterIntent],10,20,$transfer,3500))===2,'Later paid-before scope');
$rejected=0;
function deny(array $ops,array $intents,array $candidate,int $prior=0):void{
    global $rejected;
    try{Rule::validateSet($ops,$intents,10,20,$candidate,$prior);}
    catch(SifException $e){if($e->getCode()===409){$rejected++;return;}throw $e;}
    throw new RuntimeException('Invalid intent set admitted');
}
deny([$a,$b],[$i,$k],$transfer);
deny([$a],[$i,$j],$transfer);
deny([$a],[$k],$transfer);
deny([$a],[$i,$i],$transfer);
deny([$a],[$i,array_replace($k,['DS_ORDER'=>$i['DS_ORDER']])],$transfer);
deny([$a],[array_replace($i,['DS_ORDER'=>'000012345678']),array_replace($k,['DS_ORDER'=>'12345678'])],$transfer);
foreach(['CONFIRMED','PROCESSING','FAILED','REVIEW'] as $status)
    deny([$a],[array_replace($i,['STATUS'=>$status])],$transfer);
foreach(['UUID_PAYMENT'=>'payment','UUID_FACTURA'=>'invoice','SOURCE_CHANNEL'=>'INTRANET'] as $k1=>$v)
    deny([array_replace($a,[$k1=>$v])],[$i],$transfer);
foreach(['IDPAG'=>21,'SOURCE_TYPE'=>'PACK','SOURCE_ID'=>'11','CURRENCY'=>'USD','EXPECTED_AMOUNT'=>'55.00'] as $key=>$v)
    deny([$a],[array_replace($i,[$key=>$v])],$transfer);
deny([$laterOp],[$laterIntent],$transfer,3400);
deny([$a],[$i],array_replace($transfer,['PRODUCT_CODE'=>'ALTRE']));
$wrong=json_decode($i['SNAPSHOT_JSON'],true);$wrong['course']['DATAI']='2027-01-12';
deny([$a],[array_replace($i,['SNAPSHOT_JSON'=>json_encode($wrong)])],$transfer);
echo "PASS multiple pending TPV intents / different amounts / later slices; $rejected negative cases\n";
