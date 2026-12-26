<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\IndividualSpecialistCancellationPreview as Preview;
function check(bool $c):void{if(!$c)throw new RuntimeException('check failed');}
check(Preview::owner(['TIPUS_INSC'=>'P','TIPUS_DESC'=>0])==='PACK');
check(Preview::owner(['TIPUS_INSC'=>'G','TIPUS_DESC'=>0])==='GRUP');
check(Preview::owner(['TIPUS_INSC'=>'I','TIPUS_DESC'=>4,'USOC_PAYMENT_MODEL'=>'AFFILIATE_DISCOUNT'])==='USOC');
check(Preview::owner(['TIPUS_INSC'=>'I','TIPUS_DESC'=>4,'USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING'])==='USOC');
check(Preview::owner(['TIPUS_INSC'=>'P','TIPUS_DESC'=>4])===null);
check(Preview::owner(['TIPUS_INSC'=>'R','TIPUS_DESC'=>4])===null);
check(Preview::owner(['TIPUS_INSC'=>'I','TIPUS_DESC'=>0])===null);
$summary=Preview::summarize(['partitions'=>[
    'STUDENT'=>['lots'=>['private-lot'=>1000],'invoice_ids'=>['private-invoice']],
    'ENTITY'=>['lots'=>['private-entity-lot'=>6500],'invoice_ids'=>['private-entity-invoice']],
]]);
check($summary===[['payer_role'=>'ALUMNE','receipt_cents'=>1000,'receipt_lots'=>1,'documents'=>1],
    ['payer_role'=>'ENTITAT','receipt_cents'=>6500,'receipt_lots'=>1,'documents'=>1]]);
check(!str_contains(json_encode($summary),'private'));
echo "Specialist individual preview boundary: PASS\n";
