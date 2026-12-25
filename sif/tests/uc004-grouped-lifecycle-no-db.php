<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\GroupedUc004Coverage as G;
use Prisma\Sif\Service\OrderedEnrollmentPaymentPlan;
use Prisma\Sif\Exception\SifException;

function check(bool $ok,string $name):void {
    if(!$ok)throw new RuntimeException($name);
    echo "PASS ".$name.PHP_EOL;
}
function rejects(callable $fn,string $name):void {
    try{$fn();}catch(SifException $e){check(true,$name);return;}
    throw new RuntimeException('Expected conflict: '.$name);
}
$members=[10=>['ID'=>50,'TOTAL'=>'100.00','IDPAG'=>1010],
          20=>['ID'=>50,'TOTAL'=>'150.00','IDPAG'=>1020],
          30=>['ID'=>50,'TOTAL'=>'200.00','IDPAG'=>1030]];
function alloc(string $id,string $amount,string $kind='CHARGE',string $state='CONFIRMED'):array{
    return ['UUID_PAYMENT'=>$id,'IMPORT_ASSIGNAT'=>$amount,'TIPUS_MOVIMENT'=>$kind,'ESTAT'=>$state];
}
function lot(string $payment,string $movement,int $id,string $amount,string $kind='EXTERNAL_ALLOCATION',?int $line=50):array{
    return ['UUID_PAYMENT'=>$payment,'UUID_MOVEMENT'=>$movement,'ID_FACTURA_LINIA'=>$line,
        'ID_INSC_DESTI'=>$kind==='REFUND_EXIT'?null:$id,'ID_INSC_ORIGEN'=>$kind==='REFUND_EXIT'?$id:null,
        'MOVEMENT_TYPE'=>$kind,'IMPORT'=>$amount,'CURRENCY'=>'EUR'];
}
check(G::reconcilePaid($members,[],[])===[10=>0,20=>0,30=>0],'unpaid grouped invoice');
$a=[alloc('p1','120.00'),alloc('p2','70.00'),alloc('p3','20.00','REFUND')];
$l=[lot('p1','m1',10,'100.00'),lot('p1','m2',20,'20.00'),lot('p2','m3',30,'70.00'),lot('p3','m4',10,'20.00','REFUND_EXIT',null)];
check(G::reconcilePaid($members,$a,$l)===[10=>8000,20=>2000,30=>7000],'mixed member charge and explicit refund exit');
check(G::reconcilePaid($members,[alloc('p','12.50','COMPENSATION')],[lot('p','m',20,'12.50','COMPENSATION_ALLOCATION')])===[10=>0,20=>1250,30=>0],'confirmed compensation attributed to correct member');
rejects(fn()=>G::reconcilePaid($members,$a,array_slice($l,0,3)),'missing refund provenance fails closed');
rejects(fn()=>G::reconcilePaid($members,$a,array_merge($l,[$l[0]])),'duplicate lot rejected');
rejects(fn()=>G::reconcilePaid($members,$a,array_replace($l,[0=>lot('p1','m1',99,'100.00')])),'foreign participant rejected');
rejects(fn()=>G::reconcilePaid($members,$a,array_replace($l,[0=>lot('p1','m1',10,'100.00','EXTERNAL_ALLOCATION',51)])),'foreign anchor rejected');
rejects(fn()=>G::reconcilePaid($members,[alloc('p','100.01')],[lot('p','m',10,'100.01')]),'cannot allocate whole invoice capacity to one member');
rejects(fn()=>G::reconcilePaid($members,[alloc('p','50.00','REFUND')],[lot('p','m',10,'50.00','REFUND_EXIT',null)]),'negative member net rejected');
rejects(fn()=>G::reconcilePaid($members,[alloc('p','10.00','CHARGE','PENDING')],[lot('p','m',10,'10.00')]),'unconfirmed money rejected');
rejects(fn()=>G::reconcilePaid($members,[alloc('p','10.00')],[lot('p','m',10,'10.00','COMPENSATION_ALLOCATION')]),'movement mismatch rejected');
rejects(fn()=>G::reconcilePaid($members,[alloc('p','10.00'),alloc('p','10.00')],[lot('p','m',10,'20.00')]),'duplicate invoice allocation rejected');
$plan=OrderedEnrollmentPaymentPlan::distribute('invoice',[['id'=>20,'pending'=>13000]],5000);
check(count($plan)===1&&$plan[0]['inscription_id']===20&&$plan[0]['amount']==='50.00','selected member collection never uses earlier member');
rejects(fn()=>OrderedEnrollmentPaymentPlan::distribute('invoice',[['id'=>20,'pending'=>13000]],13001),'selected member overpayment does not spill to other members');
$f=['rectification'=>['mode'=>'DIFERENCIES'],'totals'=>['total'=>'-450.00','iva_regim'=>'EXEMPT','iva_import'=>'0.00','exemption_reason'=>'E1'],'lines'=>[['total'=>'-450.00']]];
G::assertWholeRectification($members,$f);check(true,'whole exact difference accepted');
$partial=$f;$partial['totals']['total']=$partial['lines'][0]['total']='-150.00';
rejects(fn()=>G::assertWholeRectification($members,$partial),'ambiguous partial rectification rejected');
$sub=$f;$sub['rectification']['mode']='SUBSTITUCIO';
rejects(fn()=>G::assertWholeRectification($members,$sub),'substitution needs dedicated member replacement evidence');
$tax=$f;$tax['totals']['exemption_reason']='E2';
rejects(fn()=>G::assertWholeRectification($members,$tax),'changed fiscal classification rejected');
$split=$f;$split['lines']=[['total'=>'-200.00'],['total'=>'-250.00']];
rejects(fn()=>G::assertWholeRectification($members,$split),'multiple correction lines require dedicated attribution');
