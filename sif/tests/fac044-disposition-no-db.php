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
