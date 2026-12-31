<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Exception/SifException.php';
require_once __DIR__.'/../src/Service/CrossChannelEnrollmentLease.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CrossChannelEnrollmentLease as Lease;

$reject=static function(array $rows,?array $pair):void {
    try { Lease::assertStagedAdmission($rows,$pair); }
    catch (SifException) { return; }
    throw new RuntimeException('Pending change admission unexpectedly permitted');
};
foreach(['MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED'] as $phase){
    $rows=[['source_id'=>'41','target_id'=>'42','phase'=>$phase]];
    $reject($rows,null);
    $reject($rows,[41,42]); // A paid pair cannot authorize a no-money change.
}
foreach(['PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED'] as $phase){
    $rows=[['source_id'=>'41','target_id'=>'42','phase'=>$phase]];
    Lease::assertStagedAdmission($rows,[41,42]);
    $reject($rows,null);
    $reject($rows,[41,43]);
}
Lease::assertStagedAdmission([],null);
echo "PASS unpaid pending admission and original paid scoped admission\n";
