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


$before=[10=>'100.00',20=>'150.00',30=>'200.00'];
function scoped(string $amount,string $mode):array {
    $tax=['total'=>$amount,'iva_regim'=>'EXEMPT','iva_import'=>'0.00','exemption_reason'=>'E1'];
    return ['rectification'=>['mode'=>$mode],'totals'=>$tax,'lines'=>[$tax]];
}
$one=[['id_insc'=>20,'final_amount'=>'0.00']];
$proof=G::correctionPlan('original',$before,$one,scoped('-150.00','DIFERENCIES'));
check($proof['after']===[10=>'100.00',20=>'0.00',30=>'200.00'],'partial difference changes only selected member');
check(!G::closesOriginal(['grouped_uc004_correction'=>$proof]),'partial difference does not close original');
$second=G::correctionPlan('original',$proof['after'],[['id_insc'=>10,'final_amount'=>'25.00']],scoped('-75.00','DIFERENCIES'));
check($second['after'][10]==='25.00'&&$second['after'][30]==='200.00','successive differences use remaining fiscal amounts');
rejects(fn()=>G::correctionPlan('original',$proof['after'],$one,scoped('-150.00','DIFERENCIES')),'cannot debit same member twice');
$sub=G::correctionPlan('original',$before,$one,scoped('300.00','SUBSTITUCIO'));
check($sub['after']===$proof['after']&&G::closesOriginal(['grouped_uc004_correction'=>$sub]),'substitution uses corrected whole total and closes original');
rejects(fn()=>G::correctionPlan('original',$before,$one,scoped('150.00','SUBSTITUCIO')),'substitution rejects delta instead of final total');
rejects(fn()=>G::correctionPlan('original',$before,[['id_insc'=>99,'final_amount'=>'0.00']],scoped('-150.00','DIFERENCIES')),'foreign member rejected');
rejects(fn()=>G::correctionPlan('original',$before,[$one[0],$one[0]],scoped('-150.00','DIFERENCIES')),'duplicate correction member rejected');
rejects(fn()=>G::correctionPlan('original',$before,[['id_insc'=>20,'final_amount'=>'150.01']],scoped('-0.01','DIFERENCIES')),'capacity increase rejected');
check(G::sameCorrection($proof,array_reverse($proof,true)),'JSON object key order does not change proof');
check(G::reconcilePaid($members,$a,$l)===[10=>8000,20=>2000,30=>7000],'fiscal reduction does not invent an economic refund');

$netMembers=G::netMembers($members,$proof['after'],'original');
check(G::balances($netMembers,[10=>8000,20=>2000,30=>7000])===['pending'=>15000,'excess'=>2000,'members'=>[10=>2000,20=>0,30=>13000]],'overpaid canceled member does not offset other members');
check($netMembers[20]['ORIGINAL_TOTAL']==='150.00'&&$netMembers[20]['TOTAL']==='0.00','immutable origin and fiscal capacity are distinct');
check(G::reconcilePaid($netMembers,$a,$l)===[10=>8000,20=>2000,30=>7000],'corrected member can retain actual paid funds pending refund');
$charge=['movement_type'=>'CHARGE','source_channel'=>'INTRANET','method'=>'TRANSFERENCIA','allocations'=>[['uuid_factura'=>'original','allocation_type'=>'INVOICE_PAYMENT','amount'=>'50.00']],
'enrollment_allocations'=>[['inscription_id'=>30,'uuid_factura'=>'original','amount'=>'50.00']]];
G::assertCorrectedCharge($charge,'original',$netMembers,[10=>8000,20=>2000,30=>7000],5000);check(true,'remaining member collection allowed after partial rectification');
$wrong=$charge;$wrong['enrollment_allocations'][0]['inscription_id']=20;
rejects(fn()=>G::assertCorrectedCharge($wrong,'original',$netMembers,[10=>8000,20=>2000,30=>7000],5000),'canceled member collection rejected');
$subMembers=G::netMembers($members,$sub['after'],'replacement');
check($subMembers[30]['FISCAL_DOCUMENT']==='replacement'&&$subMembers[30]['ID']===50,'substitution preserves original monetary anchor');
$redsys=['movement_type'=>'CHARGE','source_channel'=>'REDSYS','method'=>'REDSYS','inscription_id'=>30,'idpag'=>1030,'allocations'=>[['uuid_factura'=>'original','allocation_type'=>'INSTALLMENT_PAYMENT','amount'=>'130.00']]];
G::assertCorrectedCharge($redsys,'original',$subMembers,[10=>8000,20=>2000,30=>7000],13000);check(true,'Redsys member collection after substitution');
rejects(fn()=>G::assertCorrectedCharge(array_replace($redsys,['idpag'=>1020]),'original',$subMembers,[10=>8000,20=>2000,30=>7000],13000),'Redsys member identity mismatch');

$docs=[
 ['uuid'=>'original','identity'=>['issuer_nif'=>'G12345678','number'=>'A1','issue_date'=>'25-12-2026'],'base'=>'450.00'],
 ['uuid'=>'difference1','identity'=>['issuer_nif'=>'G12345678','number'=>'R1','issue_date'=>'25-12-2026'],'base'=>'-150.00'],
];
$base=G::substitutionBase($docs,$proof['after']);
check($base['original_amounts']['taxable_base']==='300.00','substituted base is signed F1 + I');
$sub2=G::correctionPlan('original',$proof['after'],[['id_insc'=>10,'final_amount'=>'25.00']],scoped('225.00','SUBSTITUCIO'));
check($sub2['after'][20]==='0.00'&&$sub2['after'][30]==='200.00','substitution preserves previous cancellations and unaffected members');
$docs[]=['uuid'=>'difference2','identity'=>['issuer_nif'=>'G12345678','number'=>'R2','issue_date'=>'26-12-2026'],'base'=>'-75.00'];
check(G::substitutionBase($docs,$second['after'])['original_amounts']['taxable_base']==='225.00','multiple prior differences included');
rejects(fn()=>G::substitutionBase($docs,$proof['after']),'stale member balances rejected');
rejects(fn()=>G::substitutionBase([$docs[0],$docs[1],$docs[1]],$second['after']),'duplicate prior difference rejected');
$foreign=$docs;$foreign[1]['identity']['issuer_nif']='G99999999';
rejects(fn()=>G::substitutionBase($foreign,$second['after']),'foreign issuer rejected');
$positive=$docs;$positive[1]['base']='150.00';
rejects(fn()=>G::substitutionBase($positive,$second['after']),'positive prior correction rejected');
rejects(fn()=>G::correctionPlan('original',$proof['after'],[['id_insc'=>10,'final_amount'=>'0.00'],['id_insc'=>30,'final_amount'=>'0.00']],scoped('0.00','SUBSTITUCIO')),'zero substitution requires difference');
check(G::proposalReference('original',$proof['after'],[['id_insc'=>10,'final_amount'=>'25.00']],'SUBSTITUCIO','R1',['difference1'=>$proof])!==G::proposalReference('original',$proof['after'],[['id_insc'=>10,'final_amount'=>'25.00']],'SUBSTITUCIO','R1',[]),'substitution proposal binds prior correction identity');

$mapper=new \Prisma\Sif\Aeat\FiscalMapper();
$method=new ReflectionMethod($mapper,'rectificationFields');
$mapped=$method->invoke($mapper,'R1',['mode'=>'SUBSTITUCIO','invoices'=>array_column($base['documents'],'identity'),
    'original_amounts'=>$base['original_amounts']],['nif'=>'G12345678'],'26-12-2026');
check($mapped['TipoRectificativa']==='S'&&count($mapped['FacturasRectificadas']['IDFacturaRectificada'])===2
    &&$mapped['ImporteRectificacion']['BaseRectificada']==='300.00','native AEAT mapping retains original and prior difference references');
