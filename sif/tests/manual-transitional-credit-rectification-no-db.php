<?php
declare(strict_types=1);
require __DIR__.'/manual-historical-consumption-graph-no-db.php';
use Prisma\Sif\Service\ManualHistoricalCreditExit as Credit;
use Prisma\Sif\Service\ManualHistoricalConsumptionGraph as Graph;
use Prisma\Sif\Service\ManualHistoricalReceiptFamily as Family;
use Prisma\Sif\Service\SpecialistRecipientRectificationLines as Specialist;

// A credit creation already debited the WEB balance. A later redemption
// is a receipt context, not a second enrollment debit.
$pay=uuid(200);$creditKey=uuid(55);
$redemption=['record'=>['uuid_payment'=>$pay,'uuid_credit'=>$creditKey,'uuid_factura'=>uuid(21),'amount'=>'4.00','case_id'=>str_repeat('a',64),'source_enrollment_id'=>101],
    'payment'=>['UUID_PAYMENT'=>$pay,'TIPUS_MOVIMENT'=>'REFUND','ESTAT'=>'CONFIRMED','IDPAG'=>15,'IMPORT'=>'4.00','PAYLOAD_HASH'=>str_repeat('b',64)],
    'allocations'=>[['UUID_PAYMENT'=>$pay,'UUID_FACTURA'=>uuid(21),'IMPORT_ASSIGNAT'=>'4.00','TIPUS_ASSIGNACIO'=>'INVOICE_REFUND']],
    'receipt_movements'=>[],'evidence_hash'=>str_repeat('c',64)];
$with=$g4;$with['credit_proof'][$creditKey]['redemptions'][$pay]=$redemption;
assertSameValue(Graph::originalPaid($with,[101=>'20.00']),[101=>'50.00']);
assertSameValue(count(Graph::refundPayments($with,15)),2);
$x=$with;$x['credit_proof'][$creditKey]['redemptions'][$pay]['allocations'][0]['IMPORT_ASSIGNAT']='3.99';
rejects(fn()=>Graph::refundPayments($x,15));
$x=$with;$x['credit_proof'][$creditKey]['redemptions'][$pay]['record']['uuid_factura']=uuid(22);
rejects(fn()=>Graph::refundPayments($x,15));
$x=$with;$x['credit_proof'][$creditKey]['backing']=[uuid(99)=>$credit];
assertSameValue(count(Graph::refundPayments($x,15)),1);
// One refund can contain both a direct exit and a credit consumption.
$mixed=$g4;$key=$return['payment']['UUID_PAYMENT'];
$joined=$return;$joined['payment']['IMPORT']='9.00';$joined['allocations'][0]['IMPORT_ASSIGNAT']='9.00';
$mixed['refunds'][uuid(43)]=$joined;
$redemption['record']['uuid_payment']=$key;
$redemption['payment']=$joined['payment'];$redemption['allocations']=$joined['allocations'];
$redemption['receipt_movements']=$joined['receipt_movements'];
$mixed['credit_proof'][$creditKey]['redemptions'][$key]=$redemption;
assertSameValue(count(Graph::refundPayments($mixed,15)),1);
assertSameValue(Graph::originalPaid($mixed,[101=>'20.00']),[101=>'50.00']);
// Original F1 with an issued correction is closed to further allocation.
$closed=$invoices;$closed[uuid(22)]['rectifications']=[uuid(300)];
$family=Family::reconcile($payments,[$a,$b],$allocated,$original,$lines,$closed);
assertSameValue(Family::route(uuid(11),$family,$lines)['prior_delta'],[uuid(21)=>5000]);
rejects(fn()=>Family::reconcile($payments,[$a,$b],[],$original,$lines,$closed));
// Rectification-backed credit admitted only with proven relation.
$context=$g4;$c=$context['credit_proof'][$creditKey]['credit'];
$c['UUID_FACTURA_RECTIFICATIVA']=uuid(300);$context['credit_proof'][$creditKey]['credit']=$c;
Credit::assertInvoiceContext(uuid(21),[$c],[$movement],$context,[uuid(300)]);
rejects(fn()=>Credit::assertInvoiceContext(uuid(21),[$c],[$movement],$context));
$line=['concept'=>'Quota alumne','detail'=>'Quota original','import_base'=>'60.00','discount_amount'=>'10.00',
    'taxable_base'=>'50.00','iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','total'=>'50.00','exemption_reason'=>'E1'];
$invoice=['TOTAL'=>'50.00','BASE_IMPOSABLE'=>'50.00','IVA_REGIM'=>'EXEMPT','IVA_PCT'=>'0.00','IVA_IMPORT'=>'0.00','ESTAT_FACTURA'=>'ISSUED'];
$aeat=['record'=>['TipoFactura'=>'F1','Desglose'=>['DetalleDesglose'=>[['Impuesto'=>'01','ClaveRegimen'=>'01','OperacionExenta'=>'E1']]]]];
foreach(['PACK','GRUP','REGAL','USOC_ALUMNE','USOC_ENTITAT'] as $kind){
    $frozen=['source_type'=>$kind,'lines'=>[$line]];
    foreach(['DIFERENCIES'=>'-12.00','SUBSTITUCIO'=>'38.00'] as $mode=>$amount){
        $correction=Specialist::forCorrection($invoice,$frozen,$aeat,['mode'=>$mode,'amount'=>$amount,'reference'=>'test']);
        assertSameValue($correction['fiscal']['total'],$amount);
        assertSameValue($correction['fiscal_lines'][0]['concept'],$line['concept']);
        assertSameValue($correction['fiscal_lines'][0]['exemption_reason'],'E1');
        assertSameValue($correction['fiscal_lines'][0]['discount_amount'],'0.00');
    }
    rejects(fn()=>Specialist::forCorrection($invoice,$frozen,$aeat,['mode'=>'DIFERENCIES','amount'=>'-50.01','reference'=>'test']));
}
$multiple=['source_type'=>'PACK','lines'=>[$line,$line]];
rejects(fn()=>Specialist::forCorrection($invoice,$multiple,$aeat,['mode'=>'DIFERENCIES','amount'=>'-12.00','reference'=>'test']));
echo "Historical cash redemption, closed rectification capacity and specialist single-line corrections: OK\n";
$invoice+=['UUID_FACTURA'=>uuid(21),'ID'=>42,'NUM_VISIBLE'=>'A2026/42','DATA_EMISSIO'=>'2026-10-01',
    'BILLING_NOM_RAO'=>'T','BILLING_NIF_CIF'=>'12345678Z','BILLING_PAIS'=>'ES','IMPORT_BASE'=>'120.00','CAUSA_EXEMPCIO_NO_SUBJECTA'=>'E1'];
$invoice['TOTAL']='100.00';$invoice['BASE_IMPOSABLE']='100.00';
$aeat['type']='RegistroAlta';
$aeat['record']['IDFactura']=['IDEmisorFactura'=>'G12345678','NumSerieFactura'=>'A2026/42','FechaExpedicionFactura'=>'01-10-2026'];
$aeat['record']['Desglose']['DetalleDesglose'][0]['BaseImponibleOimporteNoSujeto']='100.00';
$aeat['record']['ImporteTotal']='100.00';
$multiple['lines'][1]['concept']='Quota entitat';
$scoped=Specialist::scopedReduction($invoice,$multiple,$aeat,[['line_index'=>1,'final_amount'=>'38.00']],'DIFERENCIES','R1');
assertSameValue($scoped['amount'],'-12.00');assertSameValue(count($scoped['fiscal_lines']),1);
$scoped=Specialist::scopedReduction($invoice,$multiple,$aeat,[['line_index'=>1,'final_amount'=>'38.00']],'SUBSTITUCIO','R1');
assertSameValue($scoped['amount'],'88.00');assertSameValue($scoped['fiscal_lines'][1]['discount_amount'],'10.00');
$built=(new Prisma\Sif\Service\ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice,$scoped+['type'=>'R1'],$aeat);
assertSameValue($built['totals']['discount'],'10.00');assertSameValue($built['totals']['total'],'88.00');
rejects(fn()=>Specialist::scopedReduction($invoice,$multiple,$aeat,[['line_index'=>3,'final_amount'=>'1.00']],'DIFERENCIES','R1'));
rejects(fn()=>Specialist::scopedReduction($invoice,$multiple,$aeat,[['id_insc'=>1,'final_amount'=>'1.00']],'DIFERENCIES','R1'));
echo "Scoped specialist correction: exact line reduction and unchanged discount PASS\n";

use Prisma\Sif\Service\SpecialistRectificationHistory as Chain;
foreach(['PACK','GRUP','REGAL','USOC_ALUMNE','USOC_ENTITAT'] as $kind){
    $frozen=array_replace($multiple,['source_type'=>$kind]);
    $originalLines=Specialist::copy($frozen,$aeat);
    $history=['original_lines'=>$originalLines,'lines'=>$originalLines,'history'=>[],'documents'=>[
        ['uuid'=>uuid(21),'identity'=>['issuer_nif'=>'G12345678','number'=>'A2026/42','issue_date'=>'01-10-2026'],'base'=>'100.00']
    ],'terminal'=>false];
    $first=Chain::correction($invoice,$frozen,$aeat,$history,[['line_index'=>1,'final_amount'=>'38.00']],'DIFERENCIES','R1');
    assertSameValue($first['amount'],'-12.00');
    $history['lines']=Chain::apply($history['lines'],$first['specialist_line_scope']['scope']);
    $history['history'][uuid(301)]=['hash'=>str_repeat('a',64),'order'=>2,'mode'=>'DIFERENCIES','base'=>'-12.00'];
    $history['documents'][]=['uuid'=>uuid(301),'identity'=>['issuer_nif'=>'G12345678','number'=>'R2026/1','issue_date'=>'02-10-2026'],'base'=>'-12.00'];
    $second=Chain::correction($invoice,$frozen,$aeat,$history,[['line_index'=>1,'final_amount'=>'30.00']],'DIFERENCIES','R1');
    assertSameValue($second['amount'],'-8.00');
    rejects(fn()=>Chain::correction($invoice,$frozen,$aeat,$history,[['line_index'=>1,'final_amount'=>'40.00']],'DIFERENCIES','R1'));
    $members=Chain::members($invoice,$frozen,$aeat,$history);
    assertSameValue($members[0]['current_amount'],'38.00');
    assertSameValue($members[0]['original_amount'],'50.00');
    $s=Chain::correction($invoice,$frozen,$aeat,$history,[['line_index'=>2,'final_amount'=>'35.00']],'SUBSTITUCIO','R1');
    assertSameValue($s['amount'],'73.00');
    $prepared=Chain::attach(['rectification'=>[]],$history,$s);
    assertSameValue($prepared['rectification']['original_amounts']['taxable_base'],'88.00');
    assertSameValue(count($prepared['rectification']['invoices']),2);
    assertSameValue($prepared['specialist_line_correction']['after'],['38.00','35.00']);
    rejects(fn()=>Chain::correction($invoice,$frozen,$aeat,array_replace($history,['terminal'=>true]),[['line_index'=>2,'final_amount'=>'35.00']],'SUBSTITUCIO','R1'));
}
$old=Specialist::scopedReduction($invoice,$multiple,$aeat,[['line_index'=>1,'final_amount'=>'38.00']],'DIFERENCIES','R1');
assertSameValue(Chain::legacyScope($invoice,$multiple,$aeat,$old,'R1'),[['line_index'=>1,'final_amount'=>'38.00']]);
$stale=$old;$stale['reference']='unproven';
rejects(fn()=>Chain::legacyScope($invoice,$multiple,$aeat,$stale,'R1'));
echo "Specialist successive exact line reduction, legacy proof and substitution aggregate: PASS\n";

// Independent R assignment is context, not fiscal capacity; rectified
// original has only partial gross coverage, no fresh lot may use its remainder.
$rId=uuid(300);
$partialInvoices=$invoices;$partialLines=$lines;
$partialInvoices[uuid(22)]['rectifications']=[$rId];
$partialInvoices[uuid(22)]['net_cents']=4000;
$partialLines[202]['net_cents']=4000;
$partialInvoices[$rId]=['context_only'=>true,'net_cents'=>1000,'issue_order'=>3];
$partialLines[203]=['uuid_factura'=>$rId,'id_insc'=>102,'net_cents'=>1000];
$independent=array_replace(movement(90,90,'EXTERNAL_ALLOCATION',null,102,'5.00'),['UUID_PAYMENT'=>uuid(91),'UUID_FACTURA'=>$rId,'ID_FACTURA_LINIA'=>203]);
$extra=array_replace(movement(92,92,'EXTERNAL_ALLOCATION',null,102,'5.00'),['UUID_PAYMENT'=>uuid(93)]);
$partialPayments=$payments+[uuid(91)=>['IMPORT'=>'5.00'],uuid(93)=>['IMPORT'=>'5.00']];
$partialAllocated=$allocated+[uuid(91)=>[['UUID_FACTURA'=>$rId,'IMPORT_ASSIGNAT'=>'5.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']]];
$paid=[101=>'50.00',102=>'40.00',103=>'0.00'];
$proof=Family::reconcile($partialPayments,[$a,$b,$independent,$extra],$partialAllocated,$paid,$partialLines,$partialInvoices);
assertSameValue($proof['fiscal_total'],'90.00');
assertSameValue(Family::route(uuid(11),$proof,$partialLines)['prior_delta'],[uuid(21)=>5000]);
assertSameValue(Family::route(uuid(93),$proof,$partialLines)['uncovered'][0]['amount'],'5.00');
assertSameValue(Family::route(uuid(93),$proof,$partialLines)['prior_complete'],false);
$bad=$partialAllocated;unset($bad[uuid(91)]);rejects(fn()=>Family::reconcile($partialPayments,[$a,$b,$independent,$extra],$bad,$paid,$partialLines,$partialInvoices));
$partialInvoices[uuid(22)]['rectified_recovery']=[uuid(12)=>3000];
$bad=$partialAllocated;unset($bad[uuid(12)]);
$restored=Family::reconcile($partialPayments,[$a,$b,$independent,$extra],$bad,$paid,$partialLines,$partialInvoices);
assertSameValue(Family::route(uuid(12),$restored,$partialLines)['prior_delta'],[uuid(22)=>3000]);
echo "Partial rectified original, independently assigned R and proven pre-correction delta: PASS\n";
