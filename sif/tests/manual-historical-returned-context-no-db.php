<?php
declare(strict_types=1);
require __DIR__.'/manual-historical-consumption-graph-no-db.php';

use Prisma\Sif\Service\ManualHistoricalConsumptionGraph as Graph;
use Prisma\Sif\Service\ManualHistoricalReceiptFamily as Family;

// Prior native refund of 10 on the second F1, the selected first CHARGE
// is still missing an allocation. Gross fiscal receipts and current economic
// balance must be kept separate. The native refund is never a new receipt.
$refund=array_replace(movement(9,9,'REFUND_EXIT',102,null,'10.00'),[
    'UUID_PAYMENT'=>uuid(19),'UUID_FACTURA'=>uuid(22)
]);
$entry=['movement'=>$refund,'payment'=>[
    'UUID_PAYMENT'=>uuid(19),'TIPUS_MOVIMENT'=>'REFUND','ESTAT'=>'CONFIRMED',
    'IDPAG'=>123,'PAYLOAD_HASH'=>str_repeat('a',64),'IMPORT'=>'10.00'
], 'allocations'=>[[
    'UUID_PAYMENT'=>uuid(19),'UUID_FACTURA'=>uuid(22),'TIPUS_ASSIGNACIO'=>'INVOICE_REFUND','IMPORT_ASSIGNAT'=>'10.00'
]],'receipt_movements'=>[$refund]];
$returned=['roots'=>[uuid(1)=>$a,uuid(2)=>$b],'transfers'=>[],'edges'=>[edge(9,2,'10.00')],
    'reversals'=>[],'refunds'=>[uuid(9)=>$entry]];
$original=Graph::originalPaid($returned,[101=>'50.00',102=>'20.00']);
assertSameValue($original,[101=>'50.00',102=>'30.00']);
assertSameValue(Graph::refundPayments($returned,123),[uuid(19)=>['payment'=>$entry['payment'],'allocations'=>$entry['allocations'],'receipt_movements'=>[$refund]]]);
$family=Family::reconcile($payments,[$a,$b],$allocated,$original,$lines,$invoices);
$plan=Family::route(uuid(11),$family,$lines);
assertSameValue($plan['prior_delta'],[uuid(21)=>5000]);
assertSameValue($plan['existing'],[]);
assertSameValue($plan['uncovered'],[]);
rejects(fn()=>Graph::refundPayments($returned,124));
rejects(fn()=>Graph::originalPaid($returned,[101=>'50.00',102=>'30.00']));
$x=$returned;$x['refunds'][uuid(9)]['allocations'][0]['TIPUS_ASSIGNACIO']='INVOICE_PAYMENT';
rejects(fn()=>Graph::refundPayments($x,123));
$x=$returned;$x['refunds'][uuid(9)]['payment']['ESTAT']='PENDING';
rejects(fn()=>Graph::originalPaid($x,$original));
$x=$returned;$x['refunds'][uuid(9)]['movement']['UUID_FACTURA']=uuid(21);
$x['refunds'][uuid(9)]['allocations'][0]['UUID_FACTURA']=uuid(21);
rejects(fn()=>Graph::originalPaid($x,$original));
$x=$returned;$x['edges'][0]['IMPORT']='9.00';
rejects(fn()=>Graph::originalPaid($x,$original));
$x=$returned;$x['edges'][0]['UUID_SOURCE_MOVEMENT']=uuid(1);
rejects(fn()=>Graph::originalPaid($x,$original));
// Same root overconsumed by a refund and a transfer cannot pass.
$x=$returned;$x['transfers'][uuid(6)]=movement(6,6,'INTERNAL_TRANSFER',102,101,'25.00');
$x['edges'][]=edge(6,2,'25.00');
rejects(fn()=>Graph::originalPaid($x,[101=>'75.00',102=>'0.00']));
$x=$returned;$x['transfers'][uuid(6)]=movement(6,6,'INTERNAL_TRANSFER',102,101,'15.00');
$x['edges'][]=edge(6,2,'15.00');
assertSameValue(Graph::originalPaid($x,[101=>'65.00',102=>'5.00']),$original);
// A single completed refund receipt can have two exact original F1 exits.
$second=array_replace(movement(10,10,'REFUND_EXIT',101,null,'5.00'),[
    'UUID_PAYMENT'=>uuid(19),'UUID_FACTURA'=>uuid(21)
]);
$multi=$returned;$entry['payment']['IMPORT']='15.00';
array_unshift($entry['allocations'],[
    'UUID_PAYMENT'=>uuid(19),'UUID_FACTURA'=>uuid(21),'TIPUS_ASSIGNACIO'=>'INVOICE_REFUND','IMPORT_ASSIGNAT'=>'5.00'
]);
$entry['receipt_movements']=[$refund,$second];
$multi['refunds'][uuid(9)]=$entry;
$multi['refunds'][uuid(10)]=array_replace($entry,['movement'=>$second]);
$multi['edges'][]=edge(10,1,'5.00');
assertSameValue(Graph::originalPaid($multi,[101=>'45.00',102=>'20.00']),$original);
assertSameValue(count(Graph::refundPayments($multi,123)[uuid(19)]['allocations']),2);
$x=$multi;unset($x['refunds'][uuid(10)]);rejects(fn()=>Graph::refundPayments($x,123));
$x=$multi;$x['refunds'][uuid(10)]['payment']['IMPORT']='14.00';rejects(fn()=>Graph::refundPayments($x,123));
echo "Historical returned context pure graph: OK\n";
