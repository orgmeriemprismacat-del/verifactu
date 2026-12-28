<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\InvoiceBeforePaymentLegacyPreparationService as Preparation;
use Prisma\Sif\Exception\SifException;
function rejects(array $row,array $context):void {
    try { Preparation::assertSpecialistContract([$row],$context); }
    catch(SifException $e){if($e->getCode()===409)return;throw $e;}
    throw new RuntimeException('Unexpected acceptance of commercial type');
}
$normal=['TIPUS_INSC'=>'I','TIPUS_DESC'=>0,'VALID_DESC'=>1,'USOC_PAYMENT_MODEL'=>null];
$v7=['multiline'=>['course_discount'=>'0.00','free_lines'=>[]]];
Preparation::assertSpecialistContract([$normal],[]);
Preparation::assertSpecialistContract([array_replace($normal,['TIPUS_INSC'=>null])],[]);
Preparation::assertSpecialistContract([array_replace($normal,['TIPUS_DESC'=>4,'USOC_PAYMENT_MODEL'=>'AFFILIATE_DISCOUNT'])],[]);
foreach([
    array_replace($normal,['TIPUS_INSC'=>'P']),
    array_replace($normal,['TIPUS_INSC'=>'G']),
    array_replace($normal,['TIPUS_DESC'=>4,'USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING'])
] as $special){
    rejects($special,[]);
    Preparation::assertSpecialistContract([$special],$v7);
}
foreach([
    ['TIPUS_INSC'=>'X'],
    ['DATA_BAIXA'=>'2026-12-27'],
    ['TIPUS_DESC'=>4],
    ['TIPUS_DESC'=>4,'VALID_DESC'=>0,'USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING'],
    ['USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING'],
    ['USOC_PAYMENT_MODEL'=>'UNKNOWN']
] as $invalid)rejects(array_replace($normal,$invalid),$v7);
echo "PASS UC004 authoritative ordinary/specialist routing; no fiscal or banking side effects\n";
