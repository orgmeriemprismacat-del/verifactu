<?php
declare(strict_types=1);
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysUnallocatedReceiptReview as Review;
require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Service/RedsysUnallocatedReceiptReview.php';
function check(bool $v):void { if (!$v) throw new LogicException('FAC044 receipt classification assertion'); }
function receipt(string $type,string $order,string $intent):array {
    $payload=base64_encode(json_encode(['Ds_Order'=>$order]));
    $hash=hash('sha256',$payload);
    return ['DS_ORDER'=>$order,'UUID_INTENT'=>$intent,'SOURCE_TYPE'=>$type,'SOURCE_ID'=>'123',
        'IDPAG'=>42,'NOTIFICATION_IDPAG'=>42,'IMPORT'=>'72.00','EXPECTED_AMOUNT'=>'72.00',
        'CUSTODY_AMOUNT'=>'72.00','CURRENCY'=>'EUR','TERMINAL'=>'1','CUSTODY_COUNT'=>1,
        'CUSTODY_STATUS'=>'CAPTURED','SIGNATURE_VALID'=>1,'NOTIFICATION_STATUS'=>'VALIDATED',
        'RESPONSE_CODE'=>'0000','CUSTODY_RESPONSE'=>'0000','PAYLOAD_HASH'=>$hash,'QUEUE_STATUS'=>'PROCESSED',
        'UUID_PAYMENT'=>'original','SNAPSHOT_JSON'=>json_encode(['operation'=>['uuid'=>'10000000-0000-4000-8000-000000000001'],
            'payment'=>['contract_total'=>'100.00','paid_before'=>'0.00']]),
        'SIGNED_PAYLOAD_JSON'=>json_encode(['schema'=>'REDSYS_SIGNED_CALLBACK/1','ds_order'=>$order,'amount'=>'72.00',
            'currency'=>'EUR','terminal'=>'1','merchant_code'=>'merchant','signature_version'=>'HMAC_SHA256_V1',
            'response_code'=>'0000','received_signature'=>'fixture','merchant_parameters'=>$payload,'signed_parameters_sha256'=>$hash])];
}
foreach (['CURS','PACK','GRUP','USOC_ALUMNE','REGAL'] as $type) {
    $a=receipt($type,'1234A','new'); $b=receipt($type,'1234B','old');
    check(Review::authenticated($a)); check(Review::sameObligation($a,$b));
    check(!Review::sameObligation($a,$a));
    foreach (['SOURCE_ID'=>'124','IDPAG'=>43,'UUID_INTENT'=>'new','CUSTODY_COUNT'=>2,
        'SIGNATURE_VALID'=>0,'CUSTODY_STATUS'=>'REVIEW_REQUIRED','QUEUE_STATUS'=>'INCIDENT',
        'PAYLOAD_HASH'=>'wrong','SNAPSHOT_JSON'=>'{}','EXPECTED_AMOUNT'=>'71.00'] as $k=>$v) {
        $bad=$b;$bad[$k]=$v;check(!Review::sameObligation($a,$bad));
    }
    $bad=$b;$snap=json_decode($b['SNAPSHOT_JSON'],true);$snap['payment']['paid_before']='72.00';
    $bad['SNAPSHOT_JSON']=json_encode($snap);check(!Review::sameObligation($a,$bad));
    $p=['UUID_PAYMENT'=>'original','DS_ORDER'=>'1234B','IDPAG'=>42,'TIPUS_MOVIMENT'=>'CHARGE',
        'METODE'=>'REDSYS','ESTAT'=>'CONFIRMED','IMPORT'=>'72.00'];
    check(Review::settled($b,$p,['N'=>2,'TOTAL'=>'72.00']));
    check(!Review::settled($b,$p,['N'=>1,'TOTAL'=>'30.00']));
    $p['ESTAT']='FAILED';check(!Review::settled($b,$p,['N'=>1,'TOTAL'=>'72.00']));
}
$c=receipt('CURS','1234C','new');
$ex=SifException::courseExcess(123,42,7200,7200,10000);
check($ex->getCode()===409 && Review::validExcess($c,$ex->courseExcessEvidence()));
check($ex->courseExcessEvidence()['excess_cents']===4400);
check(!Review::validExcess($c,SifException::courseExcess(123,42,7200,20000,10000)->courseExcessEvidence()));
check(!Review::validExcess($c,SifException::conflict('other')->courseExcessEvidence()));
$source=file_get_contents(dirname(__DIR__).'/src/Service/RedsysUnallocatedReceiptReview.php');
check(!preg_match('/\b(?:INSERT INTO|UPDATE [a-z_]+ SET|DELETE FROM)\b/i',$source));
check(str_contains($source,"getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV') !== '1'"));
$worker=file_get_contents(dirname(__DIR__).'/src/Service/RedsysCallbackWorker.php');
check(str_contains($worker,'unallocated_receipt_review') && str_contains($worker,'CALLBACK_PROCESSING_FAILED'));
echo "PASS FAC044 signed custody, duplicate identity by channel, installments, exact excess, no writes\n";
