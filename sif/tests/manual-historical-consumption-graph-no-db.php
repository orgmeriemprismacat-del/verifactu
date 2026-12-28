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


// A completed native refund after an outbound transfer on the same
// original fiscal scope does not subtract the original enrollment twice.
function refund(int $number,int $order,int $source,string $amount,string $invoice):array {
    $m=array_replace(movement($number,$order,'REFUND_EXIT',$source,null,$amount),
        ['UUID_PAYMENT'=>uuid($number+100),'UUID_FACTURA'=>$invoice]);
    $payment=['UUID_PAYMENT'=>$m['UUID_PAYMENT'],'TIPUS_MOVIMENT'=>'REFUND','ESTAT'=>'CONFIRMED','PAYLOAD_HASH'=>str_repeat('a',64),'IMPORT'=>$amount,'IDPAG'=>15];
    return ['movement'=>$m,'payment'=>$payment,'allocations'=>[['UUID_PAYMENT'=>$m['UUID_PAYMENT'],'UUID_FACTURA'=>$invoice,
        'IMPORT_ASSIGNAT'=>$amount,'TIPUS_ASSIGNACIO'=>'INVOICE_REFUND']],'receipt_movements'=>[$m]];
}
$outside=movement(41,41,'INTERNAL_TRANSFER',101,999,'20.00');
$outside2=movement(42,42,'INTERNAL_TRANSFER',999,998,'10.00');
$return=refund(43,43,998,'5.00',uuid(21));
$g3=['roots'=>[uuid(1)=>$a],'transfers'=>[uuid(41)=>$outside,uuid(42)=>$outside2],
    'refunds'=>[uuid(43)=>$return],'reversals'=>[],'edges'=>[edge(41,1,'20.00'),edge(42,41,'10.00'),edge(43,42,'5.00')]];
assertSameValue(Graph::originalPaid($g3,[101=>'30.00']),[101=>'50.00']);
assertSameValue(count(Graph::refundPayments($g3,15)),1);
$x=$g3;$x['refunds'][uuid(43)]=refund(43,43,998,'5.00',uuid(22));
rejects(fn()=>Graph::originalPaid($x,[101=>'30.00']));
$x=$g3;$x['edges'][2]['IMPORT']='11.00';rejects(fn()=>Graph::originalPaid($x,[101=>'30.00']));
// Mixed F1 provenance cannot be attributed to an arbitrary original invoice.
$b2=array_replace($b,['ID_INSC_DESTI'=>101]);
$x=$g3;$x['roots'][uuid(2)]=$b2;$x['edges'][]=edge(41,2,'5.00');$x['edges'][0]['IMPORT']='15.00';
rejects(fn()=>Graph::originalPaid($x,[101=>'60.00']));
$credit=array_replace(movement(44,44,'CREDIT_CREATE',101,null,'10.00'),
    ['UUID_CREDIT'=>uuid(55),'UUID_FACTURA'=>uuid(21)]);
$g4=$g3;$g4['credit_exits']=[uuid(44)=>$credit];$g4['credit_proof']=[uuid(55)=>[
    'credit'=>['UUID_CREDIT'=>uuid(55),'UUID_FACTURA_ORIGEN'=>uuid(21)],'backing'=>[uuid(44)=>$credit]
]];$g4['edges'][]=edge(44,1,'10.00');
assertSameValue(Graph::originalPaid($g4,[101=>'20.00']),[101=>'50.00']);
$x=$g4;unset($x['credit_proof']);rejects(fn()=>Graph::originalPaid($x,[101=>'20.00']));
$x=$g4;$x['edges'][3]['IMPORT']='9.00';rejects(fn()=>Graph::originalPaid($x,[101=>'20.00']));
Prisma\Sif\Service\ManualHistoricalCreditExit::assertBalance(1000,400,600,'ACTIVE');
Prisma\Sif\Service\ManualHistoricalCreditExit::assertBalance(1000,0,1000,'USED');
rejects(fn()=>Prisma\Sif\Service\ManualHistoricalCreditExit::assertBalance(1000,400,700,'ACTIVE'));
rejects(fn()=>Prisma\Sif\Service\ManualHistoricalCreditExit::assertBalance(1000,0,1000,'ACTIVE'));
echo "External native refund and credit conservation: OK\n";



$native=Prisma\Sif\Service\ManualHistoricalCreditExit::class;
$c=$g4['credit_proof'][uuid(55)]['credit'];
$movement=array_intersect_key($credit,array_flip(['UUID_MOVEMENT','MOVEMENT_TYPE','UUID_CREDIT','UUID_FACTURA','UUID_PAYMENT']));
$native::assertInvoiceContext(uuid(21),[$c],[$movement],$g4);
$native::assertInvoiceContext(uuid(22),[],[],$g4);
rejects(fn()=>$native::assertInvoiceContext(uuid(21),[$c],[], $g4));
rejects(fn()=>$native::assertInvoiceContext(uuid(21),[$c],[$movement],null));
rejects(fn()=>$native::assertInvoiceContext(uuid(21),[$c],[$movement,array_replace($movement,['UUID_MOVEMENT'=>uuid(99)])],$g4));
rejects(fn()=>$native::assertInvoiceContext(uuid(21),[array_replace($c,['IMPORT_ORIGINAL'=>'11.00'])],[$movement],$g4));
echo "Native credit historical invoice context: exact context allowed, hidden or changed credit rejected OK\n";

// Two original invoices converge only after separate native fiscal scopes
// have reached the same destination invoice. No inferred scope is accepted.
$t1=array_replace(movement(31,31,'INTERNAL_TRANSFER',101,103,'20.00'),
    ['SOURCE_UUID_FACTURA'=>uuid(21),'DESTINATION_UUID_FACTURA'=>uuid(23)]);
$t2=array_replace(movement(32,32,'INTERNAL_TRANSFER',102,103,'10.00'),
    ['SOURCE_UUID_FACTURA'=>uuid(22),'DESTINATION_UUID_FACTURA'=>uuid(23)]);
$t3=array_replace(movement(33,33,'INTERNAL_TRANSFER',103,104,'25.00'),
    ['SOURCE_UUID_FACTURA'=>uuid(23),'DESTINATION_UUID_FACTURA'=>uuid(24)]);
$graph=['roots'=>[uuid(1)=>$a,uuid(2)=>$b],'transfers'=>[uuid(31)=>$t1,uuid(32)=>$t2,uuid(33)=>$t3],
    'edges'=>[edge(31,1,'20.00'),edge(32,2,'10.00'),edge(33,31,'20.00'),edge(33,32,'5.00')],'reversals'=>[]];
$now=[101=>'30.00',102=>'20.00',103=>'5.00',104=>'25.00'];
// Restore fixtures if an earlier test reused the variable names.
$graph['roots']=[uuid(1)=>array_replace(movement(1,1,'EXTERNAL_ALLOCATION',null,101,'50.00'),['UUID_PAYMENT'=>uuid(11),'UUID_FACTURA'=>uuid(21),'ID_FACTURA_LINIA'=>201]),
    uuid(2)=>array_replace(movement(2,2,'EXTERNAL_ALLOCATION',null,102,'30.00'),['UUID_PAYMENT'=>uuid(12),'UUID_FACTURA'=>uuid(22),'ID_FACTURA_LINIA'=>202])];
assertSameValue(Graph::originalPaid($graph,$now),[101=>'50.00',102=>'30.00',103=>'0.00',104=>'0.00']);
$bad=$graph;$bad['transfers'][uuid(33)]['SOURCE_UUID_FACTURA']=uuid(21);
rejects(fn()=>Graph::originalPaid($bad,$now));
$bad=$graph;$bad['transfers'][uuid(32)]['DESTINATION_UUID_FACTURA']=uuid(25);
rejects(fn()=>Graph::originalPaid($bad,$now));
$comp=array_replace(movement(41,41,'COMPENSATION_ALLOCATION',null,101,'15.00'),
    ['UUID_PAYMENT'=>uuid(51),'UUID_CREDIT'=>uuid(61),'UUID_FACTURA'=>uuid(21),'ID_FACTURA_LINIA'=>201]);
$compPay=['UUID_PAYMENT'=>uuid(51),'TIPUS_MOVIMENT'=>'COMPENSATION','IMPORT'=>'15.00'];
$cp=['credit'=>['UUID_CREDIT'=>uuid(61)],'applications'=>[uuid(51)=>['payment'=>$compPay,'movements'=>[$comp]]]];
$cgraph=['roots'=>[uuid(41)=>$comp],'transfers'=>[],'edges'=>[],'reversals'=>[],
    'incoming_compensations'=>[uuid(41)=>$comp],'credit_proof'=>[uuid(61)=>$cp]];
assertSameValue(Graph::originalPaid($cgraph,[101=>'15.00']),[101=>'15.00']);
$bad=$cgraph;$bad['credit_proof']=[];rejects(fn()=>Graph::originalPaid($bad,[101=>'15.00']));
$line=[201=>['uuid_factura'=>uuid(21),'id_insc'=>101,'net_cents'=>5000]];
$invoice=[uuid(21)=>['net_cents'=>5000,'issue_order'=>1]];
$alloc=[uuid(51)=>[['UUID_FACTURA'=>uuid(21),'IMPORT_ASSIGNAT'=>'15.00','TIPUS_ASSIGNACIO'=>'CREDIT_COMPENSATION']]];
$family=Family::reconcile([uuid(51)=>$compPay],[$comp],$alloc,[101=>'15.00'],$line,$invoice);
assertSameValue($family['allocated'][uuid(51)][uuid(21)],1500);
rejects(fn()=>Family::reconcile([uuid(51)=>$compPay],[$comp],[],[101=>'15.00'],$line,$invoice));
$alloc[uuid(51)][0]['TIPUS_ASSIGNACIO']='INVOICE_PAYMENT';
rejects(fn()=>Family::reconcile([uuid(51)=>$compPay],[$comp],$alloc,[101=>'15.00'],$line,$invoice));
echo "Historical compensation and mixed fiscal scope: OK\n";

// A credit cash return is a fiscal refund, not a second WEB debit.
$native::assertBalance(1000,200,600,'ACTIVE',200);
$native::assertBalance(1000,0,600,'USED',400);
rejects(fn()=>$native::assertBalance(1000,0,600,'USED',399));
rejects(fn()=>$native::assertBalance(1000,0,600,'USED',401));
$cashPayment=['UUID_PAYMENT'=>uuid(188),'TIPUS_MOVIMENT'=>'REFUND','ESTAT'=>'CONFIRMED',
    'PAYLOAD_HASH'=>str_repeat('c',64),'IMPORT'=>'3.00','IDPAG'=>15];
$case=str_repeat('a',64);
$cashRecord=['case_id'=>$case,'uuid_credit'=>uuid(55),'uuid_payment'=>uuid(188),'uuid_factura'=>uuid(21),
    'source_enrollment_id'=>101,'amount'=>'3.00'];
$cashAllocation=['UUID_PAYMENT'=>uuid(188),'UUID_FACTURA'=>uuid(21),'IMPORT_ASSIGNAT'=>'3.00','TIPUS_ASSIGNACIO'=>'INVOICE_REFUND'];
$creditEntry=['record'=>$cashRecord,'payment'=>$cashPayment,'allocations'=>[$cashAllocation],
    'receipt_movements'=>[],'evidence_hash'=>str_repeat('b',64)];
$cg=['credit_exits'=>[uuid(44)=>$credit],'credit_proof'=>[uuid(55)=>['credit'=>['UUID_FACTURA_ORIGEN'=>uuid(21)],'backing'=>[uuid(44)=>$credit],'redemptions'=>[uuid(188)=>$creditEntry]]]];
assertSameValue(array_keys(Graph::refundPayments($cg,15,[101],[uuid(21)])),[uuid(188)]);
rejects(fn()=>Graph::refundPayments($cg,16,[101],[uuid(21)]));
assertSameValue(Graph::refundPayments($cg,16,[102],[uuid(22)]),[]);
$bad=$cg;$bad['credit_proof'][uuid(55)]['redemptions'][uuid(188)]['record']['amount']='2.99';
rejects(fn()=>Graph::refundPayments($bad,15,[101],[uuid(21)]));
// Mixed native return: 3 EUR from credit, 2 EUR from actual lot.
$direct=refund(88,88,101,'2.00',uuid(21));$direct['payment']['IMPORT']='5.00';
$direct['allocations'][0]['IMPORT_ASSIGNAT']='5.00';
$mixed=$cg;$mixed['refunds']=[uuid(88)=>$direct];
$debit=&$mixed['credit_proof'][uuid(55)]['redemptions'][uuid(188)];
$debit['payment']=$direct['payment'];$debit['allocations']=$direct['allocations'];$debit['receipt_movements']=$direct['receipt_movements'];
unset($debit);
assertSameValue(array_keys(Graph::refundPayments($mixed,15,[101],[uuid(21)])),[uuid(188)]);
$missing=$mixed;unset($missing['refunds']);rejects(fn()=>Graph::refundPayments($missing,15,[101],[uuid(21)]));
echo "Credit cash receipt and combined direct/credit receipt conservation (observation only): OK\n";

// A completed UC028 can contain independent purchases in a single external
// bank return. Simulate the already-native-verified scope at the pure graph
// boundary: the production reader obtains it ONLY via verifyCompletedResult.
$foreign=refund(89,89,999,'4.00',uuid(22));
$foreign['movement']['UUID_PAYMENT']=uuid(188);
$nativeDirect=$direct;
$nativeDirect['payment']['IMPORT']='9.00';$nativeDirect['payment']['IDPAG']=null;
$nativeDirect['movement']['CORRELATION_ID']=$case;
$nativeDirect['movement']['IDEMPOTENCY_KEY']='UC028|REFUND_EXIT|local';
$foreign['movement']['CORRELATION_ID']=$case;
$foreign['movement']['IDEMPOTENCY_KEY']='UC028|REFUND_EXIT|foreign';
$nativeDirect['receipt_movements']=[$nativeDirect['movement'],$foreign['movement']];
$foreignAllocation=$cashAllocation;$foreignAllocation['UUID_FACTURA']=uuid(22);$foreignAllocation['IMPORT_ASSIGNAT']='4.00';
$nativeDirect['allocations'][]=$foreignAllocation;
$nativeDirect['receipt_scope']=['case_id'=>$case,'evidence_hash'=>str_repeat('b',64),'uuid_payment'=>uuid(188),'parts'=>[
    ['uuid_factura'=>uuid(21),'source_enrollment_id'=>101,'amount'=>'2.00','uuid_credit'=>null],
    ['uuid_factura'=>uuid(21),'source_enrollment_id'=>101,'amount'=>'3.00','uuid_credit'=>uuid(55)],
    ['uuid_factura'=>uuid(22),'source_enrollment_id'=>999,'amount'=>'4.00','uuid_credit'=>null],
]];
$shared=$mixed;$shared['refunds']=[uuid(88)=>$nativeDirect];
foreach(['payment','receipt_movements','allocations','receipt_scope'] as $field)
    $shared['credit_proof'][uuid(55)]['redemptions'][uuid(188)][$field]=$nativeDirect[$field];
$ret=Graph::refundPayments($shared,15,[101],[uuid(21)])[uuid(188)];
assertSameValue($ret['payment']['IMPORT'],'9.00');
assertSameValue($ret['allocations'],[$nativeDirect['allocations'][0]]);
assertSameValue($ret['complete_allocations'],$nativeDirect['allocations']);
assertSameValue($ret['receipt_movements'],$nativeDirect['receipt_movements']);
$bad=$shared;unset($bad['refunds']);rejects(fn()=>Graph::refundPayments($bad,15,[101],[uuid(21)]));
$bad=$shared;unset($bad['credit_proof']);rejects(fn()=>Graph::refundPayments($bad,15,[101],[uuid(21)]));
rejects(fn()=>Graph::refundPayments($shared,15,[101,999],[uuid(21),uuid(22)])); // hidden local part
rejects(fn()=>Graph::refundPayments($shared,15,[101,999],[uuid(21)])); // member / invoice mismatch
$bad=$shared;$bad['refunds'][uuid(88)]['receipt_scope']['evidence_hash']=str_repeat('d',64);
rejects(fn()=>Graph::refundPayments($bad,15,[101],[uuid(21)]));
$bad=$shared; // modify both copies consistently
$bad['refunds'][uuid(88)]['payment']['IDPAG']=15;
$bad['credit_proof'][uuid(55)]['redemptions'][uuid(188)]['payment']['IDPAG']=15;
rejects(fn()=>Graph::refundPayments($bad,15,[101],[uuid(21)]));
// The independent foreign purchase can observe its own debit, not the
// local credit. The full refund plan still proves all its other parts.
$foreignView=$nativeDirect;$foreignView['movement']=$foreign['movement'];
$ret=Graph::refundPayments(['refunds'=>[uuid(89)=>$foreignView]],99,[999],[uuid(22)])[uuid(188)];
assertSameValue($ret['allocations'],[$foreignAllocation]);
echo "Native mixed-purchase refund: exact local partition, complete receipt, all missing/ambiguous local parts rejected: OK\n";

// Same enrollment, different approved fiscal roots: the full UC028
// receipt remains contextual while only the local invoice is included.
$sameMember=$shared;
$sameMember['refunds'][uuid(88)]['receipt_scope']['parts'][2]['source_enrollment_id']=101;
$sameMember['refunds'][uuid(88)]['receipt_movements'][1]['ID_INSC_ORIGEN']=101;
foreach(['receipt_movements','receipt_scope'] as $field)
    $sameMember['credit_proof'][uuid(55)]['redemptions'][uuid(188)][$field]=$sameMember['refunds'][uuid(88)][$field];
$read=Graph::refundPayments($sameMember,15,[101],[uuid(21)])[uuid(188)];
assertSameValue($read['allocations'],[$nativeDirect['allocations'][0]]);
assertSameValue($read['complete_allocations'],$nativeDirect['allocations']);
assertSameValue(\Prisma\Sif\Service\RefundRegistrationMonetaryLineage::needsReceiptPartition($sameMember['refunds'][uuid(88)]['receipt_scope']),true);
echo "Native mixed return same enrollment / separate fiscal roots: OK\n";

// Old physical consumption without line can be read when its original
// consumer names exactly one of the original immutable fiscal slices.
$physical=uuid(90);$s1=uuid(91);$s2=uuid(92);
$parts=[
 $s1=>array_replace($a,['UUID_MOVEMENT'=>$s1,'ORIGINAL_UUID_MOVEMENT'=>$physical,'IMPORT'=>'20.00']),
 $s2=>array_replace($a,['UUID_MOVEMENT'=>$s2,'ORIGINAL_UUID_MOVEMENT'=>$physical,'UUID_FACTURA'=>uuid(22),'ID_FACTURA_LINIA'=>202,'IMPORT'=>'30.00'])
];
$consumer=array_replace($t,['SOURCE_UUID_FACTURA'=>uuid(21),'DESTINATION_UUID_FACTURA'=>uuid(23)]);
$e=edge(3,90,'20.00');$slices=[201=>$s1,202=>$s2];
assertSameValue(Graph::contextualSourceLine($e,$consumer,$slices,$parts),201);
rejects(fn()=>Graph::contextualSourceLine($e,$t,$slices,$parts));
rejects(fn()=>Graph::contextualSourceLine(array_replace($e,['IMPORT'=>'20.01']),$consumer,$slices,$parts));
$bad=$parts;$bad[$s2]['UUID_FACTURA']=uuid(21);
rejects(fn()=>Graph::contextualSourceLine($e,$consumer,$slices,$bad));
rejects(fn()=>Graph::contextualSourceLine($e,array_replace($consumer,['ID_INSC_ORIGEN'=>999]),$slices,$parts));
echo "Historical missing source line reconciliation: OK\n";
