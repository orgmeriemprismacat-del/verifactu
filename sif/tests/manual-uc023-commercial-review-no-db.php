<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/Uc023ManualCommercialSnapshotProducer.php';

use Prisma\Sif\Service\Uc023ManualCommercialSnapshotProducer as Producer;
function expect(mixed $actual,mixed $expected):void {
    if($actual!==$expected)throw new RuntimeException('Unexpected commercial identity classification');
}
expect(Producer::classifyFirstOperation([]),null);
expect(Producer::classifyFirstOperation([['UUID_FACTURA'=>null,'UUID_PAYMENT'=>'','UUID_INTENT'=>null]]),null);
expect(Producer::classifyFirstOperation([['UUID_FACTURA'=>'invoice','UUID_PAYMENT'=>'payment','UUID_INTENT'=>'intent']]),'PRIOR_INVOICE');
expect(Producer::classifyFirstOperation([['UUID_PAYMENT'=>'payment','UUID_INTENT'=>'intent']]),'PRIOR_PAYMENT');
expect(Producer::classifyFirstOperation([['UUID_INTENT'=>'intent']]),'PRIOR_TPV_INTENT');
expect(Producer::classifyFirstOperation([[],[]]),'COMPETING_OPERATIONS');
echo "PASS UC023 initial commercial identity: unclaimed, existing fiscal/payment/TPV identity, competing history\n";
