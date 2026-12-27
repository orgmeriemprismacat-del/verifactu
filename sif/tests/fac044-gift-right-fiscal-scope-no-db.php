<?php
declare(strict_types=1);
use Prisma\Sif\Service\GiftRightTransfer as Right;
require dirname(__DIR__).'/src/autoload.php';
$n=0;
function ck(callable $f,bool $ok=true):void {
    global $n;
    try{$f();$actual=true;}catch(DomainException $e){$actual=false;}
    if($actual!==$ok)throw new RuntimeException('Unexpected gift fiscal evidence '.($n+1));
    $n++;
}
$payment='11111111-1111-4111-8111-000000000001';$refund='11111111-1111-4111-8111-000000000002';
$p=['UUID_PAYMENT'=>$payment,'NET_AMOUNT'=>'40.00','CURRENCY'=>'EUR'];
$e=['FACE_VALUE'=>'40.00','CURRENCY'=>'EUR'];
$d=['TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED','TOTAL'=>'40.00','BILLING_NIF_CIF'=>'TEST'];
$r=['SOURCE_TYPE'=>'REGAL','SOURCE_ID'=>'42','RELATION_TYPE'=>'ORIGIN','IDPAG'=>null];
$l=['SOURCE_TYPE'=>'REGAL','SOURCE_ID'=>'42','TOTAL'=>'40.00'];
ck(fn()=>Right::assertPurchaseDocuments($d,$r,$l,$p,$e,42));
ck(fn()=>Right::assertPurchaseDocuments($d,$r,array_replace($l,['SOURCE_TYPE'=>'INSCRIPCIO']),$p,$e,42),false);
ck(fn()=>Right::assertPurchaseDocuments($d,array_replace($r,['IDPAG'=>10]),$l,$p,$e,42),false);
ck(fn()=>Right::assertPurchaseDocuments($d,$r,$l,$p,$e,43),false);
$charge=['UUID_PAYMENT'=>$payment,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IMPORT'=>'40.00','IMPORT_ASSIGNAT'=>'40.00',
    'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','ALLOCATION_COUNT'=>1];
ck(fn()=>Right::assertPurchaseReceipts($d,$p,4000,[$charge],4000));
ck(fn()=>Right::assertPurchaseReceipts($d,$p,4000,[array_replace($charge,['ALLOCATION_COUNT'=>2])],4000),false);
ck(fn()=>Right::assertPurchaseReceipts($d,$p,4000,[array_replace($charge,['IMPORT_ASSIGNAT'=>'39.99'])],4000),false);
$ret=array_replace($charge,['UUID_PAYMENT'=>$refund,'TIPUS_MOVIMENT'=>'REFUND','IMPORT'=>'10.00','IMPORT_ASSIGNAT'=>'10.00','TIPUS_ASSIGNACIO'=>'INVOICE_REFUND']);
ck(fn()=>Right::assertPurchaseReceipts($d,$p,4000,[$charge,$ret],3000),false);
$rect=array_replace($d,['ESTAT_FACTURA'=>'RECTIFIED']);
ck(fn()=>Right::assertPurchaseReceipts($rect,$p,4000,[$charge,$ret],3000));
ck(fn()=>Right::assertPurchaseReceipts($rect,$p,4000,[$charge,$ret],2999),false);
ck(fn()=>Right::assertPurchaseReceipts($rect,$p,4000,[$charge,$ret],0),false);
echo "REGAL fiscal isolation: $n assertions PASS\n";
