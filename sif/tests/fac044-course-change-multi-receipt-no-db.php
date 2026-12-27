<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeFiscalProducer as Fiscal;
require dirname(__DIR__).'/src/autoload.php';
function u(int $id):string {return sprintf('11111111-1111-4111-8111-%012d',$id);}
$p=u(1);$f1=u(2);$f2=u(3);
$lots=[['UUID_MOVEMENT'=>u(4),'UUID_PAYMENT'=>$p,'UUID_FACTURA'=>$f1,'IMPORT'=>'20.00'],
    ['UUID_MOVEMENT'=>u(5),'UUID_PAYMENT'=>$p,'UUID_FACTURA'=>$f2,'IMPORT'=>'30.00']];
$receipt=['UUID_PAYMENT'=>$p,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT',
    'IDPAG'=>'73','IMPORT'=>'50.00'];
$alloc=[$receipt+['UUID_FACTURA'=>$f1,'IMPORT_ASSIGNAT'=>'20.00'],$receipt+['UUID_FACTURA'=>$f2,'IMPORT_ASSIGNAT'=>'30.00']];
$integrity=['uuid_payment'=>$p,'amount'=>'50.00','invoice_count'=>2,'lot_count'=>2];
Fiscal::receiptPartition($p,73,$lots,$alloc,$integrity);
Fiscal::receiptPartition($p,73,array_reverse($lots),array_reverse($alloc),$integrity);
$n=2;
foreach ([
    [$lots,[$alloc[0]],$integrity],
    [[$lots[0],$lots[0]],$alloc,$integrity],
    [$lots,[$alloc[0],array_replace($alloc[1],['UUID_FACTURA'=>$f1])],$integrity],
    [$lots,[$alloc[0],array_replace($alloc[1],['ESTAT'=>'PENDING'])],$integrity],
    [$lots,[$alloc[0],array_replace($alloc[1],['TIPUS_ASSIGNACIO'=>'CREDIT'])],$integrity],
    [$lots,[$alloc[0],array_replace($alloc[1],['IDPAG'=>'74'])],$integrity],
    [$lots,[$alloc[0],array_replace($alloc[1],['IMPORT'=>'60.00'])],$integrity],
    [$lots,[$alloc[0],array_replace($alloc[1],['IMPORT_ASSIGNAT'=>'29.99'])],$integrity],
    [$lots,$alloc,array_replace($integrity,['lot_count'=>3])],
    [$lots,$alloc,array_replace($integrity,['invoice_count'=>1])],
    [$lots,$alloc,array_replace($integrity,['amount'=>'49.99'])],
    [$lots,$alloc,array_replace($integrity,['uuid_payment'=>u(99)])],
] as [$l,$a,$i]) {
    try {Fiscal::receiptPartition($p,73,$l,$a,$i);} catch (DomainException $e) {$n++;continue;}
    throw new RuntimeException('Unexpected acceptance of a divergent fiscal receipt partition');
}
echo "UC071 fiscal receipt partition: $n assertions PASS (no fiscal emission)\n";
