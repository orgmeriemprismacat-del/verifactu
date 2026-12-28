<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Exception/SifException.php';
require_once __DIR__.'/../src/Service/ManualLinkedSettlementPolicy.php';
require_once __DIR__.'/../src/Service/Uc023PendingTpvTransfer.php';
use Prisma\Sif\Service\Uc023PendingTpvTransfer as Rule;
use Prisma\Sif\Exception\SifException;
$op=['UUID_OPERATION'=>'operation','UUID_INTENT'=>'intent','STATUS'=>'INTENT_CREATED',
    'SOURCE_TYPE'=>'CURS_PAYMENT','SOURCE_ID'=>'ID_INSC:10|IDPAG:20|PAID_BEFORE:0',
    'PRODUCT_CODE'=>'VEU','PRODUCT_EDITION'=>'2027/01','CURRENCY'=>'EUR','NET_AMOUNT'=>'60.00',
    'PRICE_SNAPSHOT_JSON'=>json_encode(['source'=>'legacy_pending_balance','contract_total'=>'60.00',
        'paid_before'=>'0.00','requested_amount'=>'60.00','fractional'=>false])];
$snapshot=['operation'=>['uuid'=>'operation'],'inscription'=>['ID'=>10,'CURS'=>'VEU','ANY'=>2027,'MES'=>'01'],
    'payment'=>['idpag'=>20,'amount'=>'60.00','paid_before'=>'0.00','contract_total'=>'60.00','fractional'=>false]];
$intent=['UUID_INTENT'=>'intent','DS_ORDER'=>'123456789012','STATUS'=>'PENDING','SOURCE_TYPE'=>'CURS',
    'SOURCE_ID'=>'10','IDPAG'=>20,'CURRENCY'=>'EUR','EXPECTED_AMOUNT'=>'60.00','SNAPSHOT_JSON'=>json_encode($snapshot)];
$proof=Rule::identity($op,$intent,10,20,'60.00');
if($proof['order']!==$intent['DS_ORDER']||$proof['snapshot_sha256']!==hash('sha256',$intent['SNAPSHOT_JSON']))
    throw new RuntimeException('Pending intent is not properly bound');
$cases=0;
function rejected(array $op,array $i,string $amount):void {
    global $cases;
    try{Rule::identity($op,$i,10,20,$amount);}catch(SifException $e){if($e->getCode()===409){$cases++;return;}throw $e;}
    throw new RuntimeException('Invalid prior intent accepted');
}
foreach(['CONFIRMED','PROCESSING','CANCELLED','PAID','FAILED','REVIEW'] as $status)
    rejected($op,array_replace($intent,['STATUS'=>$status]),'60.00');
foreach(['UUID_INTENT'=>'foreign','IDPAG'=>21,'SOURCE_TYPE'=>'PACK','SOURCE_ID'=>'11','CURRENCY'=>'USD','EXPECTED_AMOUNT'=>'50.00','DS_ORDER'=>'invalid'] as $k=>$v)
    rejected($op,array_replace($intent,[$k=>$v]),'60.00');
rejected($op,$intent,'30.00');
rejected(array_replace($op,['STATUS'=>'INVOICED']),$intent,'60.00');
foreach(['paid_before'=>'10.00','before_payment_invoice_uuid'=>'invoice','contract_total'=>'70.00','amount'=>'50.00','fractional'=>true] as $k=>$v){
    $s=$snapshot;$s['payment'][$k]=$v;
    rejected($op,array_replace($intent,['SNAPSHOT_JSON'=>json_encode($s)]),'60.00');
}
echo "PASS UC023 pending transfer identity, $cases negative identity/amount/status cases\n";
