<?php
declare(strict_types=1);
use Prisma\Sif\Service\RedsysGiftPrincipalAccount as A;
use Prisma\Sif\Service\RedsysReceiptDisposition as D;
use Prisma\Sif\Service\RedsysGiftBuyerPrincipalReturn as T;
require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Domain/PendingRefundCasePolicy.php';
require dirname(__DIR__).'/src/Domain/DecimalAmount.php';
foreach(['CourseReceiptOwnershipJournal','TransitionalCourseChangeEventBinding','RedsysReceiptDisposition','RedsysGiftBuyerPrincipalReturn','RedsysGiftPrincipalAccount'] as $name)
    require dirname(__DIR__).'/src/Service/'.$name.'.php';
function check(bool $ok):void{if(!$ok)throw new LogicException('Gift principal account regression');}
function reject(callable $fn):void{try{$fn();}catch(DomainException|\Prisma\Sif\Exception\SifException){return;}throw new LogicException('Unsafe gift principal accepted');}
check(A::next(7200,0,2400)===['confirmed_cents'=>2400,'reserved_cents'=>4800,'state'=>'PARTIAL']);
check(A::next(7200,2400,4800)===['confirmed_cents'=>7200,'reserved_cents'=>0,'state'=>'COMPLETED']);
foreach([[7200,0,0],[7200,2400,4801],[7200,7200,1],[7200,-1,1],[0,0,1]] as $v)reject(fn()=>A::next(...$v));
$bank=['decision'=>'ACCOUNTED_GIFT_PRINCIPAL_AUTHORIZE','uuid_payment'=>'10000000-0000-4000-8000-000000000001',
    'amount_cents'=>7200,'receipt_sha256'=>str_repeat('a',64),'assignment_sha256'=>str_repeat('b',64),
    'invoice_uuid'=>'20000000-0000-4000-8000-000000000001','rectification_invoice_uuid'=>'20000000-0000-4000-8000-000000000002',
    'classification_event_uuid'=>'30000000-0000-4000-8000-000000000001','entitlement_uuid'=>'40000000-0000-4000-8000-000000000001',
    'authorized_cents'=>7200,'original_payer_confirmed'=>true,'cancel_unused_entitlement'=>true];
$commercial=$bank+['no_refund_due'=>false];
check(D::validateFacts($bank,$commercial)['authorized_cents']===7200);
foreach(['authorized_cents'=>7199,'original_payer_confirmed'=>false,'cancel_unused_entitlement'=>false,'return_cents'=>1,'return_provider_ref'=>'X'] as $k=>$v)
    reject(fn()=>D::validateFacts(array_replace($bank,[$k=>$v]),array_replace($commercial,[$k=>$v])));
$part=array_replace($bank,['decision'=>'ACCOUNTED_GIFT_PRINCIPAL_PART_RETURN','authorization_sha256'=>str_repeat('c',64),
    'previous_confirmed_cents'=>2400,'return_cents'=>2000,'return_date'=>'2025-01-02 10:00:00','return_provider_ref'=>'RETURN-2','original_payer_returned'=>true]);
$pc=$part+['no_refund_due'=>false];check(D::validateFacts($part,$pc)['return_cents']===2000);
foreach(['return_cents'=>4801,'previous_confirmed_cents'=>7200,'original_payer_returned'=>false,'return_provider_ref'=>'bad reference','authorization_sha256'=>'bad'] as $k=>$v)
    reject(fn()=>D::validateFacts(array_replace($part,[$k=>$v]),array_replace($pc,[$k=>$v])));
reject(fn()=>D::validateFacts($part,array_replace($pc,['previous_confirmed_cents'=>2300])));
putenv('SIF_BUSINESS_TIMEZONE=Europe/Madrid');
$auth=['context'=>['payment_date'=>'2025-01-01 09:00:00'],'reserved_at'=>'2025-01-01 09:00:00'];
A::assertSettlementDate($auth,'2025-01-01 10:00:00');reject(fn()=>A::assertSettlementDate($auth,'2025-01-01 09:59:59'));
reject(fn()=>T::assertUnused(['STATUS'=>'REFUND_RESERVED','RESERVED_AT'=>'2025-01-01 09:00:00','CONSUMED_AT'=>null,'CONSUMED_UUID_OPERATION'=>null,'CANCELLED_AT'=>null,'CURRENCY'=>'EUR','FACE_VALUE'=>'72.00'],7200));
echo "PASS REGAL preauthorization, cumulative settlement, dual authority, time and exclusive right\n";
