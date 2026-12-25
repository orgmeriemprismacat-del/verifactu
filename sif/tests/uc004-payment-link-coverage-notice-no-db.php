<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\InvoicePaymentLinkCoveragePolicy as Policy;
use Prisma\Sif\Service\PaymentLinkRevocationNotice as Notice;

function check(bool $value):void { if (!$value) throw new RuntimeException('check failed'); }

check(Policy::decide(15000,15000,true,false)['action']==='REVOKE');
// Group member: its own contractual 50 EUR, not a 150 EUR group total.
check(Policy::decide(5000,5000,true,false)['action']==='REVOKE');
check(Policy::decide(15000,10000,true,false)===['action'=>'RESTRICT','original_payable_cents'=>5000,'invoice_covered_cents'=>10000]);
// Entity-only USOC invoice: the student's 10 EUR is outside its coverage.
check(Policy::decide(1000,0,true,false)===['action'=>'KEEP','original_payable_cents'=>1000,'invoice_covered_cents'=>0]);
check(Policy::decide(1000,1000,true,false)['action']==='REVOKE');
check(Policy::decide(15000,15000,false,false)['action']==='REVIEW');
check(Policy::decide(15000,15000,true,true)['action']==='REVIEW');
check(Policy::decide(0,0,true,false)['action']==='NO_BALANCE');
try { Policy::decide(1000,14000,true,false); throw new RuntimeException('Expected invalid coverage'); }
catch (InvalidArgumentException) {}

check(Notice::reference(new RuntimeException('arbitrary failure'))===null);
check(Notice::reference(\Prisma\Sif\Exception\SifException::conflict('This course payment link has been revoked; use an expressly reauthorized link'))===null);
$actual=Notice::denied('451');
check($actual->getCode()===409);
$reference=Notice::reference($actual);
check(is_string($reference)&&preg_match('/^PAG-[A-F0-9]{16}$/D',$reference)===1);
$html=Notice::html($reference);
check(str_contains($html,'Enllaç de pagament anul·lat')&&str_contains($html,'Secretaria'));
check(str_contains($html,$reference)&&!str_contains($html,'block_id')&&!str_contains($html,'<button'));
check(Notice::denied('bad')->getCode()===503);
echo "UC004 coverage policy and cancellation notice: PASS\n";
