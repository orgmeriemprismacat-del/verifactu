<?php
declare(strict_types=1);
use Prisma\Sif\Service\RedsysGiftBuyerExcessReturn as T;
use Prisma\Sif\Service\RedsysReceiptDisposition as D;
foreach (['CourseReceiptOwnershipJournal','RedsysGiftBuyerExcessReturn','RedsysReceiptDisposition'] as $class)
    require dirname(__DIR__).'/src/Service/'.$class.'.php';
function check(bool $ok):void {if (!$ok) throw new LogicException('Gift excess regression');}
function reject(callable $fn):void {try {$fn();} catch (DomainException) {return;} throw new LogicException('Invalid gift excess accepted');}
$a='10000000-0000-4000-8000-000000000001';$b='10000000-0000-4000-8000-000000000002';
check(T::excess(7200,[$a=>7200,$b=>7200],$b)===7200);
check(T::excess(7200,[$a=>6000,$b=>2000],$b)===800);
reject(fn()=>T::excess(7200,[$a=>3000,$b=>4200],$b));
reject(fn()=>T::excess(7200,[$a=>10000,$b=>2000],$b));
reject(fn()=>T::excess(7200,[$a=>8000],$a));
reject(fn()=>T::excess(7200,[$a=>7200,$b=>7200],'missing'));
$bank=['decision'=>'ACCOUNTED_GIFT_EXCESS_RETURN','uuid_payment'=>$b,'amount_cents'=>7200,'receipt_sha256'=>str_repeat('a',64),
    'assignment_sha256'=>str_repeat('b',64),'invoice_uuid'=>'20000000-0000-4000-8000-000000000001','return_cents'=>800,
    'return_date'=>'2025-01-02 10:00:00','return_provider_ref'=>'RETURN-1','original_payer_returned'=>true,'no_fiscal_document_required'=>true];
$commercial=$bank+['no_refund_due'=>false];
check(D::validateFacts($bank,$commercial)['return_cents']===800);
foreach (['return_cents'=>0,'original_payer_returned'=>false,'no_fiscal_document_required'=>false,'return_date'=>'not a date',
    'return_provider_ref'=>'bad reference','invoice_uuid'=>'invalid','assignment_sha256'=>'invalid'] as $k=>$v)
    reject(fn()=>D::validateFacts(array_replace($bank,[$k=>$v]),array_replace($commercial,[$k=>$v])));
reject(fn()=>D::validateFacts($bank,array_replace($commercial,['return_cents'=>801])));
reject(fn()=>D::validateFacts($bank,array_replace($commercial,['assignment_sha256'=>str_repeat('c',64)])));
reject(fn()=>D::validateFacts($bank,array_replace($commercial,['no_refund_due'=>true])));
echo "PASS REGAL exact buyer excess and dual disposition facts\n";
