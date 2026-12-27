<?php
declare(strict_types=1);
use Prisma\Sif\Service\StudentWalletMultiOriginTransfer as Batch;
use Prisma\Sif\Service\StudentWalletDirectTransfer as Free;
use Prisma\Sif\Service\TransitionalEnrollmentMultiInvoiceScopePlan as Scope;
use Prisma\Sif\Service\EnrollmentFundTransferPayloadBuilder as Builder;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
require dirname(__DIR__).'/src/autoload.php';
$n=0;
function ck(bool $b):void {global $n;if(!$b)throw new RuntimeException('Unexpected result '.($n+1));$n++;}
function reject(Closure $f):void {try{$f();}catch(DomainException $e){ck(true);return;}throw new RuntimeException('Expected REVIEW');}
function u(int $n):string{return sprintf('11111111-1111-4111-8111-%012d',$n);}
$request=u(1);$target=43;$actor='actor';
$cmd=['action'=>'draft_wallet_multi_origin','request_id'=>$request,'selected'=>['id'=>43,'dni'=>'DEST'],
    'origins'=>[['id'=>44,'dni'=>'OTHER','amount_cents'=>1200],['id'=>42,'dni'=>'SOURCE','amount_cents'=>1000]]];
ck(Batch::command($cmd)===['draft_wallet_multi_origin',$request,['id'=>43,'dni'=>'DEST'],[42=>'SOURCE',44=>'OTHER'],[42=>1000,44=>1200],null]);
ck(Batch::childRequest($request,42)!==Batch::childRequest($request,44));
ck(Batch::childRequest($request,42)===Batch::childRequest($request,42));
foreach([array_replace($cmd,['origins'=>[$cmd['origins'][0]]]),array_replace($cmd,['origins'=>[$cmd['origins'][0],$cmd['origins'][0]]]),
    array_replace($cmd,['origins'=>[$cmd['origins'][0],['id'=>43,'dni'=>'DEST','amount_cents'=>1000]]]),
    array_replace($cmd,['origins'=>[$cmd['origins'][0],['id'=>42,'dni'=>'SOURCE','amount_cents'=>'1000']]]),
    $cmd+['flag'=>true],array_replace($cmd,['action'=>'confirm_wallet_multi_origin'])] as $bad)reject(fn()=>Batch::command($bad));
$baseline=[42=>['idpag'=>73,'before_cents'=>2000],43=>['idpag'=>74,'before_cents'=>500],44=>['idpag'=>75,'before_cents'=>2400]];
function fresh(int $id,int $n,array $baseline,int $root,int $doc,int $cap=2300,int $price=3000):array{
    $req=Batch::childRequest(u(1),$id);$part=[u($root)=>$n];
    $a=[u($root)=>['current_invoice_uuid'=>u($doc),'remaining_cents'=>3000,'root_movement_uuid'=>u($root),
        'uuid_payment'=>u($root+20),'uuid_factura'=>u($doc),'line_id'=>$id,'root_enrollment_id'=>$id]];
    $p=(new Builder())->build(['idempotency_key'=>'FAC044|FREE|'.$req,'uuid_operation'=>Free::operation($req),
        'source_enrollment_id'=>$id,'target_enrollment_id'=>43,'amount'=>sprintf('%d.%02d',intdiv($n,100),$n%100)]);
    $pair=[$id=>$baseline[$id],43=>$baseline[43]];ksort($pair,SORT_NUMERIC);
    return ['scope'=>['origin'=>$id,'destination'=>43,'baseline'=>$pair,'parts'=>$part,'attributions'=>$a,
        'terms'=>['destination_capacity'=>[u(8)=>$cap],'destination'=>['price_cents'=>$price,'payment_cents'=>500]]],
        'plan'=>Scope::prepare($p,$part,[u($root)=>u(8)],$a)];
}
$f=[42=>fresh(42,1000,$baseline,3,5),44=>fresh(44,1200,$baseline,4,6)];
ck(Batch::aggregate($f,$baseline,43)===['cents'=>2200,'retained_by_origin'=>[42=>1000,44=>1200],
    'target_after_cents'=>2700,'invoice_count'=>1,'lot_count'=>2,'origin_count'=>2]);
reject(fn()=>Batch::aggregate([42=>fresh(42,1000,$baseline,3,5,2100),44=>fresh(44,1200,$baseline,4,6,2100)],$baseline,43));
reject(fn()=>Batch::aggregate([42=>fresh(42,1000,$baseline,3,5,2300,2600),44=>fresh(44,1200,$baseline,4,6,2300,2600)],$baseline,43));
reject(fn()=>Batch::aggregate([42=>$f[42],44=>fresh(44,1200,$baseline,3,6)],$baseline,43));
reject(fn()=>Batch::aggregate([42=>$f[42],44=>fresh(44,1200,$baseline,4,5)],$baseline,43));
reject(fn()=>Batch::aggregate([42=>$f[42]+['fiscal_facts'=>[]],44=>$f[44]],$baseline,43));
reject(fn()=>Batch::aggregate($f,array_replace($baseline,[44=>['idpag'=>75,'before_cents'=>2300]]),43));
reject(fn()=>Batch::aggregate([42=>$f[42],44=>array_replace($f[44],['plan'=>$f[42]['plan']])],$baseline,43));
$projection=Projection::plan('TRANSFER',[['movement_uuid'=>u(31),'origin'=>42,'destination'=>43,'cents'=>1000],
    ['movement_uuid'=>u(32),'origin'=>44,'destination'=>43,'cents'=>1200]],$baseline);
ck(count($projection['rows'])===3&&$projection['rows'][1]['after_cents']===2700);
ck(Projection::normalizeStored($projection)===$projection);
ck($projection['movements']===[u(31),u(32)]);
echo "Multi-origin transfer: $n assertions PASS (command, native scope, aggregate caps and shared projection; no physical money writes)\n";
