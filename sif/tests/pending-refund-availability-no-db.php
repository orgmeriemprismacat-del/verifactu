<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases;
require dirname(__DIR__).'/src/autoload.php';

// Run with the shared policy from #2182.
$source=['ledger_cents'=>10000,'web_cents'=>10000,'protected_cents'=>1500,
    'receipts_verified'=>true,'owner_verified'=>true,'eligible_lots'=>['A'=>6000,'B'=>4000]];
$view=static fn(array $change)=>PendingRefundCases::availabilityForLots($change+$source,['A'=>3500]);
$valid=$view([]);
if ($valid['available_cents']!==5000 || $valid['available_by_lot']!==['A'=>2500,'B'=>4000]) {
    throw new RuntimeException('Reservation counted incorrectly');
}
foreach ([['eligible_lots'=>['A'=>6001,'B'=>4000]],['eligible_lots'=>['B'=>4000]],['eligible_lots'=>['A'=>3499,'B'=>4000]],
          ['web_cents'=>9500],['protected_cents'=>null],['receipts_verified'=>false],
          ['owner_verified'=>false],['protected_cents'=>6501]] as $change) {
    $invalid=$view($change);
    if ($invalid['status']!=='REVIEW' || $invalid['available_cents']!==0 || $invalid['available_by_lot']!==[]) {
        throw new RuntimeException('Inconsistent snapshot must block every lot');
    }
}
echo "PASS FAC044 shared availability\n";
