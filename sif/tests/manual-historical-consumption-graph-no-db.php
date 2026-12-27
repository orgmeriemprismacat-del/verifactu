<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\ManualHistoricalConsumptionGraph as Graph;
use Prisma\Sif\Service\ManualHistoricalReceiptFamily as Family;
use Prisma\Sif\Exception\SifException;
function assertSameValue(mixed $actual,mixed $expected):void {
    if($actual!==$expected)throw new RuntimeException('Unexpected result: '.json_encode($actual));
}
function rejects(callable $fn):void {
    try{$fn();}catch(SifException){return;}
    throw new RuntimeException('Expected graph rejection');
}
function uuid(int $n):string{return sprintf('%08d-1111-2222-3333-444444444444',$n);}
function movement(int $n,int $order,string $type,?int $origin,?int $dest,string $amount):array{
    return ['UUID_MOVEMENT'=>uuid($n),'ID'=>$order,'MOVEMENT_TYPE'=>$type,'ID_INSC_ORIGEN'=>$origin,'ID_INSC_DESTI'=>$dest,'IMPORT'=>$amount,
        'CURRENCY'=>'EUR','UUID_PAYMENT'=>null,'UUID_CREDIT'=>null,'UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null,
        'SOURCE_UUID_FACTURA'=>null,'DESTINATION_UUID_FACTURA'=>null,'REVERSES_UUID_MOVEMENT'=>null];
}
function edge(int $to,int $from,string $amount):array{return ['UUID_MOVEMENT'=>uuid($to),'UUID_SOURCE_MOVEMENT'=>uuid($from),'RELATION_TYPE'=>'CONSUMES','IMPORT'=>$amount];}
$a=array_replace(movement(1,1,'EXTERNAL_ALLOCATION',null,101,'50.00'),['UUID_PAYMENT'=>uuid(11),'UUID_FACTURA'=>uuid(21),'ID_FACTURA_LINIA'=>201]);
$b=array_replace(movement(2,2,'EXTERNAL_ALLOCATION',null,102,'30.00'),['UUID_PAYMENT'=>uuid(12),'UUID_FACTURA'=>uuid(22),'ID_FACTURA_LINIA'=>202]);
$t=movement(3,3,'INTERNAL_TRANSFER',101,102,'20.00');
$u=movement(4,4,'INTERNAL_TRANSFER',102,103,'25.00');
$g=['roots'=>[uuid(1)=>$a,uuid(2)=>$b],'transfers'=>[uuid(3)=>$t,uuid(4)=>$u],
    'edges'=>[edge(3,1,'20.00'),edge(4,3,'20.00'),edge(4,2,'5.00')],'reversals'=>[]];
$original=[101=>'50.00',102=>'30.00',103=>'0.00'];
assertSameValue(Graph::originalPaid($g,[101=>'30.00',102=>'25.00',103=>'25.00']),$original);
$payments=[uuid(11)=>['IMPORT'=>'50.00'],uuid(12)=>['IMPORT'=>'30.00']];
$lines=[201=>['uuid_factura'=>uuid(21),'id_insc'=>101,'net_cents'=>5000],202=>['uuid_factura'=>uuid(22),'id_insc'=>102,'net_cents'=>3000]];
$invoices=[uuid(21)=>['net_cents'=>5000,'issue_order'=>1],uuid(22)=>['net_cents'=>3000,'issue_order'=>2]];
$allocated=[uuid(12)=>[['UUID_FACTURA'=>uuid(22),'IMPORT_ASSIGNAT'=>'30.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']]];
$f=Family::reconcile($payments,[$a,$b],$allocated,$original,$lines,$invoices);
$plan=Family::route(uuid(11),$f,$lines);
assertSameValue($plan['existing'],[]);
assertSameValue($plan['uncovered'],[]);
assertSameValue($plan['prior_delta'],[uuid(21)=>5000]);
$x=$g;$x['edges'][2]['IMPORT']='6.00';rejects(fn()=>Graph::originalPaid($x,$original));
$x=$g;$x['edges'][1]['UUID_SOURCE_MOVEMENT']=uuid(4);rejects(fn()=>Graph::originalPaid($x,$original));
$x=$g;$x['transfers'][uuid(4)]['ID_INSC_DESTI']=999;
assertSameValue(Graph::originalPaid($x,[101=>'30.00',102=>'25.00',103=>'0.00']),$original);
// External descendant, then part of the original funds return to the family.
$x['transfers'][uuid(7)]=movement(7,7,'INTERNAL_TRANSFER',999,998,'15.00');
$x['transfers'][uuid(8)]=movement(8,8,'INTERNAL_TRANSFER',998,103,'5.00');
$x['edges'][]=edge(7,4,'15.00');$x['edges'][]=edge(8,7,'5.00');
assertSameValue(Graph::originalPaid($x,[101=>'30.00',102=>'25.00',103=>'5.00']),$original);
$y=$x;$y['edges'][]=edge(8,123,'1.00');rejects(fn()=>Graph::originalPaid($y,$original));
$y=$x;$y['edges'][3]['IMPORT']='26.00';$y['transfers'][uuid(7)]['IMPORT']='26.00';
rejects(fn()=>Graph::originalPaid($y,$original));
$y=$x;$y['transfers'][uuid(7)]['DESTINATION_UUID_FACTURA']=uuid(99);
rejects(fn()=>Graph::originalPaid($y,$original));
$y=$x;$y['transfers'][uuid(7)]['ID_INSC_ORIGEN']=777;
rejects(fn()=>Graph::originalPaid($y,$original));
$x=$g;$x['roots'][uuid(1)]['UUID_FACTURA']=null;rejects(fn()=>Graph::originalPaid($x,$original));
$x=$g;$x['transfers'][uuid(3)]['SOURCE_UUID_FACTURA']=uuid(21);rejects(fn()=>Graph::originalPaid($x,$original));
rejects(fn()=>Graph::originalPaid($g,$original));
$g2=$g;unset($g2['transfers'][uuid(4)]);$g2['edges']=[edge(3,1,'20.00')];
$r=array_replace(movement(5,5,'REVERSAL',null,null,'20.00'),['REVERSES_UUID_MOVEMENT'=>uuid(3)]);
$g2['reversals']=[uuid(3)=>$r];assertSameValue(Graph::originalPaid($g2,$original),$original);
$x=$g2;$x['transfers'][uuid(3)]['ID_INSC_DESTI']=999;
assertSameValue(Graph::originalPaid($x,$original),$original);
$x=$g2;$x['reversals'][uuid(3)]['IMPORT']='19.00';rejects(fn()=>Graph::originalPaid($x,$original));
$x=$g2;$x['transfers'][uuid(6)]=movement(6,4,'INTERNAL_TRANSFER',101,103,'40.00');$x['edges'][]=edge(6,1,'40.00');
rejects(fn()=>Graph::originalPaid($x,[101=>'10.00',102=>'30.00',103=>'40.00']));
// A prior transfer graph must not block a different unconsumed receipt.
$isolated=array_replace(movement(9,9,'EXTERNAL_ALLOCATION',null,101,'12.00'),['UUID_PAYMENT'=>uuid(19)]);
$z=$g;$z['roots'][uuid(9)]=$isolated;
$prior=[101=>'62.00',102=>'30.00',103=>'0.00'];
assertSameValue(Graph::originalPaid($z,[101=>'42.00',102=>'25.00',103=>'25.00']),$prior);
$family=Family::reconcile($payments+[uuid(19)=>['IMPORT'=>'12.00']],[$a,$b,$isolated],$allocated,$prior,$lines,$invoices);
Graph::assertUnlinkedRootsUntouched($z,$family['unlinked']);
assertSameValue(Family::route(uuid(19),$family,$lines)['uncovered'],[['uuid_movement'=>uuid(9),'id_insc'=>101,'amount'=>'12.00']]);
$z['edges'][]=edge(3,9,'1.00');
rejects(fn()=>Graph::assertUnlinkedRootsUntouched($z,$family['unlinked']));
rejects(fn()=>Graph::originalPaid($z,$prior));
echo "Historical consumed receipt graph: OK\n";
