<?php

declare(strict_types=1);

// Historical mutable-price regression runner. SUPERADA PER the immutable WEB
// enrollment snapshot. Keep this entrypoint for existing CI invocations, but
// execute the real new reader and the existing commercial USOC policy.
require __DIR__ . '/run-uc019-affiliate-frozen-snapshot-no-db.php';
require_once dirname(__DIR__) . '/src/Service/UsocCheckoutModelPolicy.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocCheckoutModelPolicy;

$policy = new UsocCheckoutModelPolicy();
$reader = new Prisma\Sif\Repository\UsocAffiliateDiscountSnapshotReader();
$insc = ['ID'=>101,'IDPAG'=>201,'ANY'=>2026,'MES'=>'10','CURS'=>'EX',
         'TIPUS_DESC'=>4,'VALID_DESC'=>1,'A_PAGAR'=>'80.00',
         'USOC_PAYMENT_MODEL'=>'AFFILIATE_DISCOUNT'];
$course=['ID_PREU'=>42,'HORES'=>20];
$frozen=['ID_INSC'=>'101','IDPAG'=>'201','ID_PREU'=>'42','COURSE_YEAR'=>'2026',
         'COURSE_MONTH'=>'10','COURSE_CODE'=>'EX','COURSE_HOURS'=>'20',
         'DISCOUNT_REF_ID'=>'77','BASE_AMOUNT'=>'100.00',
         'DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00'];
$result=$reader->load(new Uc019FrozenAffiliatePdo([$frozen]),$insc,$course);
$context=['inscription'=>$insc+['IMPORT_BASE'=>$result['base_amount'],
                                    'DESC_IMPORT'=>$result['discount_amount']],
          'course'=>$course];
if($policy->resolve($context)!=='AFFILIATE_DISCOUNT')
    throw new RuntimeException('USOC affiliation must not become entity financing');
if($policy->affiliateDiscount($context)['amount']!=='20.00')
    throw new RuntimeException('Commercial affiliate amount must remain frozen');
$changed=$context;$changed['inscription']['A_PAGAR']='70.00';
try{$policy->affiliateDiscount($changed);}catch(SifException $e){
    if($e->getCode()===409){echo "UC019 immutable affiliate policy: 3 PASS / 0 FAIL\n";exit(0);}
    throw $e;
}
throw new RuntimeException('Unreconciled affiliate price not rejected');
