<?php
declare(strict_types=1);
// Pure scope validation only. No database, invoice issuance or payment.
require_once __DIR__.'/../src/Domain/DecimalAmount.php';
require_once __DIR__.'/../src/Service/FiscalCorrectionClassifier.php';
use Prisma\Sif\Service\FiscalCorrectionClassifier;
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
echo "PASS 13 ordinary fiscal scope contracts (pure, no database)\n";
