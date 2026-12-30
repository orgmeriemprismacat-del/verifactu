<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\EnrollmentCancellationApprovalProducer as Producer;

function amountCase(int $paid,int $price,int $keep,string $original,string $delta,
    ?array $expected,string $rootState='RECTIFIED',string $rectState='ISSUED'):void {
    try {
        $balance=Producer::operatorRectificationBalance(
            ['total'=>$original,'estat_factura'=>$rootState],
            ['TOTAL'=>$delta,'ESTAT_FACTURA'=>$rectState],$paid,$price,$keep);
    } catch (DomainException $error) {
        if ($expected===null && in_array($error->getMessage(),['FAC044_OPERATOR_FISCAL_AMOUNT','FAC044_OPERATOR_FISCAL_SCOPE'],true)) return;
        throw $error;
    }
    if ($expected!==$balance) throw new RuntimeException('Unexpected fiscal balance');
}
amountCase(18000,18000,0,'180.00','-180.00',['reduction'=>18000,'protected'=>0]);
amountCase(18000,18000,12000,'180.00','-60.00',['reduction'=>6000,'protected'=>12000]);
amountCase(18000,18000,12000,'180.00','-59.99',null);
amountCase(18000,18000,0,'180.00','-60.00',null);
amountCase(6000,18000,0,'180.00','-60.00',null);
amountCase(6000,18000,0,'180.00','-180.00',['reduction'=>18000,'protected'=>0]);
amountCase(6000,18000,0,'60.00','-60.00',['reduction'=>6000,'protected'=>0]);
amountCase(18000,18000,0,'180.00','-180.01',null);
amountCase(18000,18000,0,'180.00','180.00',null);
amountCase(18000,18000,0,'180.00','-180.00',null,'RECTIFIED','DRAFT');
amountCase(18000,18000,0,'180.00','-180.00',null,'ANNULLED','ISSUED');
amountCase(18000,18000,0,'180.00','-180.00',null,'RECTIFIED','ANNULLED');
echo "PASS 12 native cancellation rectification balance and status cases\n";
