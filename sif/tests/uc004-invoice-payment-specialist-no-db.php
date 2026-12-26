<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\UsocEntityInvoiceLinkScope as Entity;
use Prisma\Sif\Service\InvoicePaymentLinkRecovery as Recovery;
use Prisma\Sif\Service\InvoicePaymentLinkScope as Scope;
use Prisma\Sif\Service\InvoicePaymentLinkCoveragePolicy as Coverage;
use Prisma\Sif\Service\RedsysInvoiceCollectionHandler as Handler;
use Prisma\Sif\Service\InvoicePaymentLinkService as Link;
use Prisma\Sif\Exception\SifException;
function check(bool $c):void{if(!$c)throw new RuntimeException('check failed');}
function reject(callable $fn):void{try{$fn();}catch(SifException $e){return;}throw new RuntimeException('Expected rejection');}
$invoice='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$student='bbbbbbbb-cccc-dddd-eeee-ffffffffffff';
$rel=['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'11','RELATION_TYPE'=>'USOC_ENTITY','IDPAG'=>'101','VISIBLE_ALUMNE'=>0];
check(Entity::matchesRelation($rel,11,101));
check(!Entity::matchesRelation(array_replace($rel,['RELATION_TYPE'=>'ORIGIN']),11,101));
check(!Entity::matchesRelation(array_replace($rel,['VISIBLE_ALUMNE'=>1]),11,101));
check(!Entity::matchesRelation($rel,11,102));
$member=['id_insc'=>11,'idpag'=>101,'line_id'=>5,'pending_cents'=>9000,'bank_review_required'=>false];
$scope=Scope::summarize($invoice,[$member])+['kind'=>Entity::KIND,'case_uuid'=>'cccccccc-dddd-eeee-ffff-aaaaaaaaaaaa','student_invoice'=>$student];
$frozen=Link::canonical($scope);
check($frozen['kind']===Entity::KIND&&$frozen['student_invoice']===$student&&$frozen['pending_cents']===9000);
check(Handler::plan($frozen)===[['uuid_factura'=>$invoice,'id_insc'=>11,'amount'=>'90.00']]);
reject(fn()=>Handler::plan(array_replace($frozen,['student_invoice'=>$invoice])));
check(Coverage::decide(1000,0,true,false)['action']==='KEEP');
$partial=Scope::summarize($invoice,[array_replace($member,['pending_cents'=>4000,'original_pending_cents'=>9000])]);
check($partial['partial_coverage']&&$partial['uncovered_cents']===5000&&$partial['pending_cents']===4000&&!$partial['replacement_preflight_ready']);
check(Coverage::decide(9000,4000,true,false)===['action'=>'RESTRICT','original_payable_cents'=>5000,'invoice_covered_cents'=>4000]);
$now=strtotime('2026-12-26 12:00:00 UTC');
check(Recovery::beforeDeadline('2026-12-26 12:00:01',$now));
check(!Recovery::beforeDeadline('2026-12-26 12:00:00',$now));
check(!Recovery::beforeDeadline('2026-02-31 12:00:00',$now));
check(!Recovery::beforeDeadline(null,$now));
echo "USOC payer separation, partial coverage and bounded recovery: PASS\n";
