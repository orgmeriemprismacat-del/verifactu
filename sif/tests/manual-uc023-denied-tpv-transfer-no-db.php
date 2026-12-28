<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Exception/SifException.php';
require_once __DIR__.'/../src/Service/Uc023PendingTpvTransfer.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc023PendingTpvTransfer as Rule;
$intent=['DS_ORDER'=>'123456789012','IDPAG'=>20,'EXPECTED_AMOUNT'=>'80.00','CURRENCY'=>'EUR','TERMINAL'=>'1'];
$n=['DS_ORDER'=>$intent['DS_ORDER'],'IDPAG'=>'20','IMPORT'=>'80.00','CURRENCY_CODE'=>'978','TERMINAL'=>'1',
    'RESPONSE_CODE'=>'0190','STATUS'=>'ERROR','SIGNATURE_VALID'=>1,
    'SIGNATURE_VERSION'=>'HMAC_SHA512_V2','PAYLOAD_HASH'=>str_repeat('a',64)];
$e=array_intersect_key($n,array_flip(['DS_ORDER','IMPORT','RESPONSE_CODE','SIGNATURE_VERSION','PAYLOAD_HASH']));
$e['STATUS']='CAPTURED';
Rule::assertNoAuthorizedCallback($intent,[],[]);
Rule::assertNoAuthorizedCallback($intent,[$n],[]); // canonical legacy denial without journal row
Rule::assertNoAuthorizedCallback($intent,[$n],[$e]);
Rule::assertNoAuthorizedCallback($intent,[array_replace($n,['SIGNATURE_VALID'=>'1'])],[$e]);
$count=0;
function reject(array $i,array $n,array $e):void {
    global $count;
    try{Rule::assertNoAuthorizedCallback($i,$n,$e);}catch(SifException $ex){if($ex->getCode()===409){$count++;return;}throw $ex;}
    throw new RuntimeException('An unsafe callback was treated as a denial');
}
foreach(['VALIDATED','REVIEW','RECEIVED','PROCESSED'] as $s)reject($intent,[array_replace($n,['STATUS'=>$s])],[]);
foreach(['0000','0099','99','', '99999','SIS0190'] as $c)reject($intent,[array_replace($n,['RESPONSE_CODE'=>$c])],[]);
foreach(['SIGNATURE_VALID'=>0,'SIGNATURE_VERSION'=>'unknown','PAYLOAD_HASH'=>null,'DS_ORDER'=>'123456789013',
    'IDPAG'=>21,'IMPORT'=>'79.00','CURRENCY_CODE'=>'840','TERMINAL'=>'2'] as $k=>$v)reject($intent,[array_replace($n,[$k=>$v])],[]);
foreach(['STATUS'=>'REVIEW_REQUIRED','PAYLOAD_HASH'=>str_repeat('b',64),'RESPONSE_CODE'=>'0000',
    'IMPORT'=>'81.00','DS_ORDER'=>'123456789013','SIGNATURE_VERSION'=>'HMAC_SHA256_V1'] as $k=>$v)
    reject($intent,[$n],[array_replace($e,[$k=>$v])]);
reject($intent,[],[$e]);
reject($intent,[$n,$n],[$e]);
reject($intent,[$n],[$e,array_replace($e,['RESPONSE_CODE'=>'0000'])]);
// A real successful authorization cannot be omitted from the check even when
// there is no payment_transaction, invoice or queue ACK yet.
reject($intent,[array_replace($n,['RESPONSE_CODE'=>'0000','STATUS'=>'VALIDATED'])],[]);
echo "PASS authenticated denied callbacks are not money; $count negative cases\n";
