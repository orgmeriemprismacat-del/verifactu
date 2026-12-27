<?php
declare(strict_types=1);
use Prisma\Sif\Service\RedsysGiftBuyerPrincipalReturn as T;
use Prisma\Sif\Service\RedsysReceiptDisposition as D;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as B;
require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Domain/DecimalAmount.php';
foreach(['CourseReceiptOwnershipJournal','TransitionalCourseChangeEventBinding','RedsysReceiptDisposition','RedsysGiftBuyerPrincipalReturn'] as $name)
    require dirname(__DIR__).'/src/Service/'.$name.'.php';
function check(bool $ok):void{if(!$ok)throw new LogicException('Gift principal regression');}
function reject(callable $fn):void{try{$fn();}catch(DomainException|\Prisma\Sif\Exception\SifException){return;}throw new LogicException('Unsafe gift principal accepted');}
$ent=['STATUS'=>'ACTIVE','RESERVED_AT'=>null,'CONSUMED_AT'=>null,'CONSUMED_UUID_OPERATION'=>null,'CANCELLED_AT'=>null,'CURRENCY'=>'EUR','FACE_VALUE'=>'72.00'];
T::assertUnused($ent,7200);
T::assertUnused(array_replace($ent,['STATUS'=>'ISSUED']),7200);
foreach(['STATUS'=>'CONSUMED','RESERVED_AT'=>'2025-01-01','CONSUMED_AT'=>'2025-01-01','CONSUMED_UUID_OPERATION'=>'x','CANCELLED_AT'=>'2025-01-01','CURRENCY'=>'USD','FACE_VALUE'=>'71.99'] as $k=>$v)
    reject(fn()=>T::assertUnused(array_replace($ent,[$k=>$v]),7200));
reject(fn()=>T::assertUnused(array_replace($ent,['STATUS'=>'RESERVED']),7200));
$orig=['TIPUS_FACTURA'=>'F1','TIPUS_SERIE'=>'A','ESTAT_FACTURA'=>'RECTIFIED','TOTAL'=>'72.00','BILLING_NIF_CIF'=>'TEST-ID'];
$rect=['TIPUS_FACTURA'=>'R1','TIPUS_SERIE'=>'R','ESTAT_FACTURA'=>'ISSUED','TOTAL'=>'-72.00','BILLING_NIF_CIF'=>'TEST-ID'];
T::assertFullDifference($orig,$rect,7200);
foreach(['ESTAT_FACTURA'=>'ISSUED','TOTAL'=>'73.00','TIPUS_FACTURA'=>'F2'] as $k=>$v)reject(fn()=>T::assertFullDifference(array_replace($orig,[$k=>$v]),$rect,7200));
foreach(['TOTAL'=>'-71.99','TIPUS_SERIE'=>'A','BILLING_NIF_CIF'=>'OTHER','ESTAT_FACTURA'=>'RECTIFIED'] as $k=>$v)reject(fn()=>T::assertFullDifference($orig,array_replace($rect,[$k=>$v]),7200));
$bank=['decision'=>'ACCOUNTED_GIFT_PRINCIPAL_RETURN','uuid_payment'=>'10000000-0000-4000-8000-000000000001',
    'amount_cents'=>7200,'receipt_sha256'=>str_repeat('a',64),'assignment_sha256'=>str_repeat('b',64),
    'invoice_uuid'=>'20000000-0000-4000-8000-000000000001','rectification_invoice_uuid'=>'20000000-0000-4000-8000-000000000002',
    'classification_event_uuid'=>'30000000-0000-4000-8000-000000000001','entitlement_uuid'=>'40000000-0000-4000-8000-000000000001',
    'return_cents'=>7200,'return_date'=>'2025-01-02 10:00:00','return_provider_ref'=>'RETURN-1','original_payer_returned'=>true,'cancel_unused_entitlement'=>true];
$commercial=$bank+['no_refund_due'=>false];
check(D::validateFacts($bank,$commercial)['return_cents']===7200);
foreach(['return_cents'=>7199,'original_payer_returned'=>false,'cancel_unused_entitlement'=>false,'classification_event_uuid'=>'bad',
    'invoice_uuid'=>$bank['rectification_invoice_uuid'],'return_provider_ref'=>'bad reference'] as $k=>$v)
    reject(fn()=>D::validateFacts(array_replace($bank,[$k=>$v]),array_replace($commercial,[$k=>$v])));
reject(fn()=>D::validateFacts($bank,array_replace($commercial,['entitlement_uuid'=>'40000000-0000-4000-8000-000000000002'])));
reject(fn()=>D::validateFacts($bank,array_replace($commercial,['no_refund_due'=>true])));
check(B::digest(['a'=>1,'b'=>['c'=>2,'d'=>3]])===B::digest(['b'=>['d'=>3,'c'=>2],'a'=>1]));
echo "PASS REGAL principal unused right, full fiscal difference, dual disposition and stable context digest\n";
