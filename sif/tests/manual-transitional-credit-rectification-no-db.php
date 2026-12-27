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
