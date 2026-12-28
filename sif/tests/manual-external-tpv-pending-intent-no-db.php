<?php
declare(strict_types=1);
// Pure identity checks only: no database, callbacks, invoices or real funds.
foreach (['Exception/SifException','Service/CourseCommercialReceiptScope','Service/Uc023ManualCommercialSnapshotProducer','Service/ManualExternalTpvReceipt'] as $name)
    require_once __DIR__.'/../src/'.$name.'.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualExternalTpvReceipt as Receipt;

$opId='11111111-1111-4111-8111-111111111111';
$intentId='22222222-2222-4222-8222-222222222222';
$p=['ds_order'=>'123456789012','inscription_id'=>101,'idpag'=>301,'amount'=>'60.00','terminal'=>'001','recipient_nif'=>'EXAMPLE'];
$payment=['idpag'=>301,'amount'=>'60.00','paid_before'=>'0.00','contract_total'=>'60.00','fractional'=>false];
$snapshot=['operation'=>['uuid'=>$opId],'inscription'=>['ID'=>101,'DNI'=>'EXAMPLE'],'payment'=>$payment,'confirmed_billing'=>['nif'=>'EXAMPLE']];
$price=['source'=>'legacy_pending_balance','contract_total'=>'60.00','paid_before'=>'0.00','requested_amount'=>'60.00','fractional'=>false];
$op=['UUID_OPERATION'=>$opId,'UUID_INTENT'=>$intentId,'IDEMPOTENCY_KEY'=>'UC014|CURS_PAYMENT|ID_INSC:101|IDPAG:301|PAID_BEFORE:0',
  'OPERATION_TYPE'=>'COURSE_PAYMENT','SOURCE_CHANNEL'=>'WEB','SOURCE_TYPE'=>'CURS_PAYMENT','SOURCE_ID'=>'ID_INSC:101|IDPAG:301|PAID_BEFORE:0',
  'PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>'EXAMPLE','PRODUCT_EDITION'=>'2027/01','CLASSIFICATION'=>'BILLABLE','CLASSIFICATION_REASON'=>'COURSE_PAYMENT_DUE',
  'CURRENCY'=>'EUR','GROSS_AMOUNT'=>'60.00','DISCOUNT_AMOUNT'=>'0.00','NET_AMOUNT'=>'60.00',
  'PRICE_SNAPSHOT_JSON'=>json_encode($price),'TAX_SNAPSHOT_JSON'=>'{}','STATUS'=>'INTENT_CREATED','UUID_FACTURA'=>null,'UUID_PAYMENT'=>null];
$i=['UUID_INTENT'=>$intentId,'DS_ORDER'=>$p['ds_order'],'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'101','IDPAG'=>301,'CURRENCY'=>'EUR','TERMINAL'=>'1','EXPECTED_AMOUNT'=>'60.00','SNAPSHOT_JSON'=>json_encode($snapshot),'STATUS'=>'PENDING'];
$bound=Receipt::pendingIntentIdentity($p,$i,$op);
if($bound['uuid_intent']!==$intentId||$bound['uuid_operation']!==$opId||$bound['order']!==$p['ds_order'])throw new RuntimeException('Identity not bound');
echo "PASS exact pending DS_ORDER and normalized terminal\n";
foreach ([
    [array_replace($p,['ds_order'=>'123456789013']),$i,$op],
    [array_replace($p,['amount'=>'59.99']),$i,$op],
    [array_replace($p,['terminal'=>'2']),$i,$op],
    [array_replace($p,['recipient_nif'=>'OTHER']),$i,$op],
    [$p,array_replace($i,['IDPAG'=>302]),$op],
    [$p,array_replace($i,['SOURCE_TYPE'=>'PACK']),$op],
    [$p,array_replace($i,['SOURCE_ID'=>'102']),$op],
    [$p,$i,array_replace($op,['UUID_INTENT'=>'33333333-3333-4333-8333-333333333333'])],
    [$p,$i,array_replace($op,['SOURCE_ID'=>'ID_INSC:102|IDPAG:301|PAID_BEFORE:0'])],
    [$p,$i,array_replace($op,['NET_AMOUNT'=>'61.00'])],
] as $idx=>[$x,$y,$z]){
    try{Receipt::pendingIntentIdentity($x,$y,$z);throw new RuntimeException('Accepted mismatched identity '.$idx);}
    catch(SifException $e){if($e->getCode()!==409)throw $e;}
}
echo "PASS 10 mismatched order, enrollment, amount, payer, terminal and graph identities rejected\n";
$changed=$snapshot;$changed['payment']['paid_before']='1.00';
try{Receipt::pendingIntentIdentity($p,array_replace($i,['SNAPSHOT_JSON'=>json_encode($changed)]),$op);throw new RuntimeException('Prior receipt allowed');}
catch(SifException $e){if($e->getCode()!==409)throw $e;}
echo "PASS prior payment cannot enter first-receipt exception\n";
$late=Receipt::pendingIntentIdentity($p,array_replace($i,['STATUS'=>'VALIDATED']),array_replace($op,['UUID_FACTURA'=>'historical-F1']));
if($late!==$bound)throw new RuntimeException('Immutable binding changed on legitimate later state');
echo "PASS immutable identity survives the original later notification/fiscal state\n";
