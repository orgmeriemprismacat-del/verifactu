<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\UsocCourseChangeFiscalService as Fiscal;
use Prisma\Sif\Exception\SifException;
$s='11111111-1111-4111-8111-111111111111';
$e='22222222-2222-4222-8222-222222222222';
$case=['UUID_STUDENT_INVOICE'=>$s,'UUID_ENTITY_INVOICE'=>$e,'STUDENT_AMOUNT'=>'10.00','ENTITY_AMOUNT'=>'40.00'];
$docs=['student'=>['UUID_FACTURA'=>$s,'TOTAL'=>'10.00','ESTAT_FACTURA'=>'ISSUED','TIPUS_FACTURA'=>'F1'],
    'entity'=>['UUID_FACTURA'=>$e,'TOTAL'=>'40.00','ESTAT_FACTURA'=>'ISSUED','TIPUS_FACTURA'=>'F1']];
Fiscal::assertPayerIdentity($case,$docs);
$n=1;
foreach([['student'=>$docs['entity'],'entity'=>$docs['student']],['student'=>$docs['student'],'entity'=>$docs['student']],
    array_replace($docs,['entity'=>null]),array_replace($docs,['entity'=>array_replace($docs['entity'],['TOTAL'=>'39.99'])]),
    array_replace($docs,['student'=>array_replace($docs['student'],['ESTAT_FACTURA'=>'RECTIFIED'])])] as $bad){
    try{Fiscal::assertPayerIdentity($case,$bad);}catch(SifException $ex){$n++;continue;}
    throw new RuntimeException('Invalid native USOC obligation accepted');
}
Fiscal::assertPayerIdentity(array_replace($case,['UUID_ENTITY_INVOICE'=>null]),array_replace($docs,['entity'=>null]));$n++;
echo "USOC native student/entity fiscal identity: $n assertions PASS\n";
