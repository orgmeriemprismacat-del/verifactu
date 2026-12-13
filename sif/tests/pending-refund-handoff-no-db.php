<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
require dirname(__DIR__).'/src/autoload.php';

foreach ([['NO_PAYMENT',0,0,null],['KEEP',10000,0,null],['REVIEW',10000,0,true],
          ['REFUND_TOTAL',10000,10000,false],['REFUND_PARTIAL',10000,3500,false]] as [$key,$amount,$requested,$expected]) {
    if (Cases::cancellationDecision($key,$amount,$requested)!==$expected) throw new RuntimeException($key);
}
foreach ([['KEEP',1],['REFUND_PARTIAL',0],['REFUND_PARTIAL',10000],['REFUND_TOTAL',5000],
          ['REVIEW',3500],['NO_PAYMENT',0],['UNKNOWN',0]] as [$key,$requested]) {
    try { Cases::cancellationDecision($key,10000,$requested); }
    catch (DomainException) { continue; }
    throw new RuntimeException('Invalid decision accepted');
}
$cmd=['digest'=>str_repeat('a',64),'method'=>'REDSYS','cents'=>3500,'reference'=>'R1','date'=>'2026-12-10'];
$proof=['source_evidence_sha256'=>$cmd['digest'],'method'=>'REDSYS','amount'=>'35.00','reference'=>'R1',
    'settled_at'=>'2026-12-10 10:00:00'];
Cases::verifyReceiptFields($proof,$cmd);
foreach (['method'=>'TRANSFERENCIA','digest'=>str_repeat('b',64),'cents'=>3499,'reference'=>'R2','date'=>'2026-12-09'] as $field=>$value) {
    try { Cases::verifyReceiptFields($proof,[$field=>$value]+$cmd); }
    catch (DomainException) { continue; }
    throw new RuntimeException('Mismatched receipt accepted');
}
echo "PASS FAC044 cancellation and proof bindings\n";
