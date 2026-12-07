<?php

declare(strict_types=1);

// Legacy tariff-scope runner kept as an executable alias; the new immutable
// enrollment snapshot binds COURSE_YEAR/MONTH/CODE/HOURS/PRICE_ID and rejects
// zero/multiple rows, without querying today's mutable tariff catalogue.
require __DIR__ . '/run-uc019-affiliate-frozen-snapshot-no-db.php';
$reader = new Prisma\Sif\Repository\UsocAffiliateDiscountSnapshotReader();
$insc = ['ID'=>101,'IDPAG'=>201,'ANY'=>2026,'MES'=>'10','CURS'=>'EX',
         'TIPUS_DESC'=>4,'VALID_DESC'=>1,'USOC_PAYMENT_MODEL'=>'AFFILIATE_DISCOUNT',
         'A_PAGAR'=>'80.00'];
$course = ['ID_PREU'=>42,'HORES'=>20];
$row = ['ID_INSC'=>'101','IDPAG'=>'201','ID_PREU'=>'42','COURSE_YEAR'=>'2026',
         'COURSE_MONTH'=>'10','COURSE_CODE'=>'EX','COURSE_HOURS'=>'20',
         'DISCOUNT_REF_ID'=>'77','BASE_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'20.00',
         'NET_AMOUNT'=>'80.00'];
$pass=0;
foreach (['COURSE_YEAR'=>'2025','COURSE_MONTH'=>'11','COURSE_CODE'=>'OTHER',
          'COURSE_HOURS'=>'21','ID_PREU'=>'43'] as $field=>$value){
    $bad=$row;$bad[$field]=$value;
    try{$reader->load(new Uc019FrozenAffiliatePdo([$bad]),$insc,$course);}
    catch(Prisma\Sif\Exception\SifException $e){
        if($e->getCode()!==409)throw $e;
        ++$pass;continue;
    }
    throw new RuntimeException('Frozen edition/price collision allowed: '.$field);
}
echo "UC019 immutable affiliate scope: {$pass} PASS / 0 FAIL\n";
