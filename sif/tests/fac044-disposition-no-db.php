<?php
declare(strict_types=1);
use Prisma\Sif\Service\RedsysReceiptDisposition as D;
require dirname(__DIR__).'/src/Service/RedsysReceiptDisposition.php';
require dirname(__DIR__).'/src/Service/CourseReceiptOwnershipJournal.php';
function check(bool $v):void {if (!$v) throw new LogicException('Disposition regression');}
function reject(callable $fn):void {try {$fn();} catch (DomainException) {return;} throw new LogicException('Invalid disposition accepted');}
$b=['decision'=>'NO_CAPTURE','uuid_payment'=>null,'amount_cents'=>0,'receipt_sha256'=>null];
$c=$b+['assignment_sha256'=>null,'no_refund_due'=>true];
check(D::validateFacts($b,$c)['decision']==='NO_CAPTURE');
reject(fn()=>D::validateFacts(array_replace($b,['amount_cents'=>1]),$c));
reject(fn()=>D::validateFacts($b,array_replace($c,['no_refund_due'=>false])));
$p=['decision'=>'ACCOUNTED_NO_REFUND_DUE','uuid_payment'=>'10000000-0000-4000-8000-000000000001','amount_cents'=>7200,'receipt_sha256'=>str_repeat('a',64)];
$q=$p+['assignment_sha256'=>str_repeat('b',64),'no_refund_due'=>true];
check(D::validateFacts($p,$q)['amount_cents']===7200);
foreach (['assignment_sha256'=>null,'receipt_sha256'=>str_repeat('c',64),'amount_cents'=>7199,'uuid_payment'=>'bad','decision'=>'NO_CAPTURE'] as $k=>$v)
    reject(fn()=>D::validateFacts($p,array_replace($q,[$k=>$v])));
echo "PASS terminal disposition exact bank/commercial identity and no-capture zero amount\n";
require dirname(__DIR__).'/src/Service/RedsysUnallocatedReceiptOwner.php';
require dirname(__DIR__).'/src/Service/RedsysUnallocatedReturn.php';
$bank=['decision'=>'FULL_RETURN_UNALLOCATED','uuid_payment'=>null,'amount_cents'=>7200,'receipt_sha256'=>str_repeat('a',64),
    'capture_date'=>'2025-01-01 10:00:00','return_date'=>'2025-01-02 10:00:00','return_provider_ref'=>'BANK-REFUND-1',
    'return_cents'=>7200,'original_payer_returned'=>true,'no_fiscal_document_required'=>true];
$commercial=$bank+['assignment_sha256'=>null,'no_refund_due'=>true];
$facts=D::validateFacts($bank,$commercial);
$pair=\Prisma\Sif\Service\RedsysUnallocatedReturn::payloads('1234A',$facts);
check($pair['charge']['amount']==='72.00'&&$pair['refund']['amount']==='72.00'
    && $pair['charge']['ds_order']==='1234A'&&!isset($pair['refund']['ds_order'])
    && $pair['refund']['provider_ref']==='BANK-REFUND-1'
    && $pair['charge']['idempotency_key']!==$pair['refund']['idempotency_key']
    && $pair['charge']['allocations']===[]&&$pair['refund']['allocations']===[]
    && $pair['charge']['idpag']===null&&$pair['refund']['idpag']===null);
foreach(['return_cents'=>7199,'original_payer_returned'=>false,'no_fiscal_document_required'=>false,
    'return_date'=>'2024-12-01 10:00:00','return_provider_ref'=>'invalid ref'] as $k=>$v)
    reject(fn()=>D::validateFacts(array_replace($bank,[$k=>$v]),array_replace($commercial,[$k=>$v])));
reject(fn()=>D::validateFacts($bank,array_replace($commercial,['return_provider_ref'=>'OTHER'])));
reject(fn()=>\Prisma\Sif\Service\RedsysUnallocatedReturn::payloads('1234A',array_replace($facts,['return_provider_ref'=>'1234A'])));
\Prisma\Sif\Service\RedsysUnallocatedReturn::assertSelectedReceipt(['evidence'=>[['sha256'=>str_repeat('a',64),'response'=>'0000','reported_cents'=>7200]]],$facts);
reject(fn()=>\Prisma\Sif\Service\RedsysUnallocatedReturn::assertSelectedReceipt(['evidence'=>[['sha256'=>str_repeat('b',64),'response'=>'0000','reported_cents'=>7200]]],$facts));
echo "PASS signed full custody return pair; reject partial and divergent evidence\n";
