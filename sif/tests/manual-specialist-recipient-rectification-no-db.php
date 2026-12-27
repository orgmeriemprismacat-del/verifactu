<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SpecialistRecipientRectificationLines as Original;
use Prisma\Sif\Service\NormalizedRectificationLinesBuilder;

function verify(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $fn):void{try{$fn();}catch(SifException){return;}throw new RuntimeException('Expected rectification rejection');}
$line=static function(string $concept,string $gross,string $discount,string $net):array{
    return ['concept'=>$concept,'detail'=>'Original participant','quantity'=>'1.00','unit_price'=>$gross,'base'=>$gross,'import_base'=>$gross,
        'discount_amount'=>$discount,'taxable_base'=>$net,'iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00',
        'total'=>$net,'exemption_reason'=>'E1','uuid_operation_line'=>'commercial-owner-not-copied','source_type'=>'INSCRIPCIO','source_id'=>123];
};
$frozen=['source_type'=>'PACK','lines'=>[$line('Course A','100.00','20.00','80.00'),$line('Course B','75.00','5.00','70.00')]];
$aeat=['record'=>['TipoFactura'=>'F1','Desglose'=>['DetalleDesglose'=>[['Impuesto'=>'01','ClaveRegimen'=>'01','OperacionExenta'=>'E1']]]]];
$header=['import_base'=>'175.00','discount'=>'25.00','taxable_base'=>'150.00','iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','total'=>'150.00','exemption_reason'=>'E1'];
foreach(['PACK','GRUP','REGAL','USOC_ALUMNE','USOC_ENTITAT'] as $kind)
    verify(Original::isSpecialist(array_replace($frozen,['source_type'=>$kind]),[]),'specialist source identification');
verify(Original::isSpecialist([],['IDEMPOTENCY_KEY'=>'REDSYS|USOC_STUDENT_PART|abc']),'older student installment key');
verify(!Original::isSpecialist(['source_type'=>'CURS'],['IDEMPOTENCY_KEY'=>'INTRANET|CURS|1']),'ordinary correction remains unchanged');
$normalized=Original::copy($frozen,$aeat);
$builder=new NormalizedRectificationLinesBuilder();
$built=$builder->build($normalized,$header,42,$header);
verify(count($built)===2&&$built[0]['concept']==='Course A'&&$built[1]['concept']==='Course B','native concepts preserved');
verify($built[0]['import_base']==='100.00'&&$built[0]['discount_amount']==='20.00'&&$built[0]['taxable_base']==='80.00','native discounted amount preserved');
verify($built[0]['source_type']==='RECTIFICATIVA'&&$built[0]['source_id']===42&&!isset($built[0]['uuid_operation_line']),'no mutation of native commercial operation');
reject(fn()=>$builder->build($normalized,array_replace($header,['discount'=>'20.00']),42,$header));
$bad=$normalized;$bad[1]['discount_amount']='4.00';reject(fn()=>$builder->build($bad,$header,42,$header));
$bad=$frozen;$bad['lines'][0]['exemption_reason']='E2';reject(fn()=>Original::copy($bad,$aeat));
$invoice=['ID'=>42,'UUID_FACTURA'=>'12345678-1234-4234-8234-123456789012','NUM_VISIBLE'=>'A2026/42','DATA_EMISSIO'=>'2026-10-01',
    'BILLING_NOM_RAO'=>'Original name','BILLING_NIF_CIF'=>'12345678Z','BILLING_PAIS'=>'ES','IMPORT_BASE'=>'175.00',
    'BASE_IMPOSABLE'=>'150.00','IVA_IMPORT'=>'0.00','TOTAL'=>'150.00','IVA_REGIM'=>'EXEMPT','IVA_PCT'=>'0.00','CAUSA_EXEMPCIO_NO_SUBJECTA'=>'E1'];
$aeat['type']='RegistroAlta';
$aeat['record']['IDFactura']=['IDEmisorFactura'=>'G12345678','NumSerieFactura'=>'A2026/42','FechaExpedicionFactura'=>'01-10-2026'];
$aeat['record']['Desglose']['DetalleDesglose'][0]['BaseImponibleOimporteNoSujeto']='150.00';
$aeat['record']['ImporteTotal']='150.00';
$input=['mode'=>'SUBSTITUCIO','reason'=>'RECIPIENT_CORRECTION','type'=>'R4','amount'=>'150.00','reference'=>'test',
    'billing'=>['name'=>'Corrected name'],'fiscal'=>array_diff_key($header,['discount'=>true]),'fiscal_lines'=>$normalized];
$payload=(new \Prisma\Sif\Service\ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice,$input,$aeat);
verify($payload['totals']['discount']==='25.00'&&$payload['billing']['name']==='Corrected name'
    &&$payload['lines']===$built&&!isset($payload['payment'])&&!isset($payload['uuid_operation']),'canonical full R4 payload');
echo "Specialist recipient-only R4/S: original lines, discount, tax and non-commercial identity PASS\n";


$diff=['mode'=>'DIFERENCIES','reason'=>'FULL_CANCELLATION','amount'=>'-150.00','reference'=>'test-full'];
foreach(['PACK','GRUP','REGAL','USOC_ALUMNE','USOC_ENTITAT'] as $kind){
    $correction=Original::fullDifference($invoice,array_replace($frozen,['source_type'=>$kind]),$aeat,$diff);
    $inverse=(new \Prisma\Sif\Service\ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice,$correction+['type'=>'R1'],$aeat);
    verify(count($inverse['lines'])===2&&$inverse['totals']['total']==='-150.00'
        &&$inverse['lines'][0]['total']==='-80.00'&&$inverse['lines'][1]['total']==='-70.00'
        &&$inverse['lines'][0]['discount_amount']==='0.00'&&!isset($inverse['payment'])&&!isset($inverse['uuid_operation']),'specialist exact net difference '.$kind);
}
verify(Original::fullDifference($invoice,$frozen,$aeat,array_replace($diff,['amount'=>'-20.00']))===array_replace($diff,['amount'=>'-20.00']),'partial fiscal amount not inferred');
reject(fn()=>Original::fullDifference($invoice,$frozen,$aeat,$diff+['fiscal'=>['total'=>'-149.99']]));
$bad=$frozen;$bad['lines'][0]['total']='79.00';reject(fn()=>Original::fullDifference($invoice,$bad,$aeat,$diff));
echo "Specialist full difference: net lines, original tax, no commercial/payment identity, no inferred partial split PASS\n";
