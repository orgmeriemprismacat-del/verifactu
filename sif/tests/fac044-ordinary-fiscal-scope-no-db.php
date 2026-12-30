<?php
declare(strict_types=1);
// Pure scope validation only. No database, invoice issuance or payment.
require_once __DIR__.'/../src/Domain/DecimalAmount.php';
require_once __DIR__.'/../src/Service/FiscalCorrectionClassifier.php';
require_once __DIR__.'/../src/Service/EnrollmentCancellationReservation.php';
use Prisma\Sif\Service\FiscalCorrectionClassifier;
use Prisma\Sif\Service\EnrollmentCancellationReservation as Scope;
$invoice=['TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED','SOURCE_CHANNEL'=>'REDSYS',
    'IVA_REGIM'=>'EXEMPT','IVA_PCT'=>'0.00','IVA_IMPORT'=>'0.00','TOTAL'=>'180.00'];
$aeat=['record'=>['Desglose'=>['DetalleDesglose'=>[['CalificacionOperacion'=>'E1']]]]];
$line=['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'1240','TOTAL'=>'180.00'];
$positive=array_replace($line,['TOTAL'=>'200.00']);
$discount=['SOURCE_TYPE'=>'DESCOMPTE','SOURCE_ID'=>null,'TOTAL'=>'-20.00'];
function check(mixed $actual,mixed $expected,string $label):void{
    if($actual!==$expected)throw new RuntimeException($label.': '.var_export($actual,true));
}
check(FiscalCorrectionClassifier::ordinaryDirectTotal($invoice,[$line],$aeat),18000,'single direct source');
check(FiscalCorrectionClassifier::ordinaryDirectTotal($invoice,[$positive,$discount],$aeat),18000,'direct discount');
check(FiscalCorrectionClassifier::ordinaryDirectTotal($invoice,[$discount,$positive],$aeat),18000,'order independent');
foreach ([
    [array_replace($invoice,['ESTAT_FACTURA'=>'RECTIFIED']),[$line],$aeat],
    [array_replace($invoice,['SOURCE_CHANNEL'=>'MIGRACIO']),[$line],$aeat],
    [array_replace($invoice,['IVA_PCT'=>'21.00']),[$line],$aeat],
    [$invoice,[$positive,array_replace($discount,['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'1241'])],$aeat],
    [$invoice,[$positive,array_replace($discount,['TOTAL'=>'-19.00'])],$aeat],
    [$invoice,[array_replace($line,['SOURCE_TYPE'=>'CURS'])],$aeat],
    [$invoice,[array_replace($line,['TOTAL'=>'100.00']),array_replace($line,['TOTAL'=>'80.00','SOURCE_ID'=>'1241'])],$aeat],
    [$invoice,[$line],['record'=>['Desglose'=>['DetalleDesglose'=>[[],[]]]]]],
    [$invoice,[$line],[]],
    [$invoice,[array_replace($line,['TOTAL'=>'NaN'])],$aeat],
] as $i=>$args)check(FiscalCorrectionClassifier::ordinaryDirectTotal(...$args),null,'reject '.$i);
// The new read-only reconciliation accepts only the existing canonical policy.
$rectified=array_replace($invoice,['ESTAT_FACTURA'=>'RECTIFIED']);
check(FiscalCorrectionClassifier::ordinaryDirectTotal($rectified,[$positive,$discount],$aeat),null,'no new emission on rectified original');
check(FiscalCorrectionClassifier::ordinaryDirectReconciledTotal($rectified,[$positive,$discount],$aeat),18000,'read corrected original');
check(Scope::discountedOriginalShape($invoice,[$positive,$discount],$aeat,1240),true,'exclusive discounted issued original');
check(Scope::discountedOriginalShape($rectified,[$positive,$discount],$aeat,1240),true,'exclusive discounted rectified original');
check(Scope::discountedOriginalShape($rectified,[$discount,$positive],$aeat,1240),true,'order independent');
foreach ([
    [$rectified,[$positive,$discount],$aeat,1241],
    [$rectified,[$positive,array_replace($discount,['SOURCE_ID'=>'1241'])],$aeat,1240],
    [$rectified,[$positive,array_replace($discount,['TOTAL'=>'-19.00'])],$aeat,1240],
    [$rectified,[$positive,array_replace($discount,['SOURCE_TYPE'=>'CURS'])],$aeat,1240],
    [array_replace($rectified,['SOURCE_CHANNEL'=>'MIGRATION']),[$positive,$discount],$aeat,1240],
    [array_replace($rectified,['ESTAT_FACTURA'=>'HISTORICAL']),[$positive,$discount],$aeat,1240],
    [array_replace($rectified,['IVA_PCT'=>'21.00']),[$positive,$discount],$aeat,1240],
    [$rectified,[$positive,$discount],[],1240],
    [$rectified,[$line],$aeat,1240],
    [$rectified,[$positive,array_replace($discount,['TOTAL'=>'0.00'])],$aeat,1240],
] as $i=>$args)check(Scope::discountedOriginalShape(...$args),false,'reject reconciliation '.$i);
$service=file_get_contents(__DIR__.'/../src/Service/EnrollmentCancellationExecutionService.php');
$reservation=file_get_contents(__DIR__.'/../src/Service/EnrollmentCancellationReservation.php');
if(!str_contains($service,'!$noEffect&&$document===$original')||
    !str_contains($reservation,'findRectificationExecutionByDecisionEvent($db,$event)')||
    !str_contains($reservation,"'RESOURCE_ID'")||
    !str_contains($reservation,'findLatestFiscalRecordByUuid($db,$original,true)'))
    throw new RuntimeException('missing existing execution/locked original guards');
echo "PASS 28 ordinary emission/reconciliation scope contracts (pure, no database)\n";
