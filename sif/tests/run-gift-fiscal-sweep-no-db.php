<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\GiftFiscalDeliverySweep;
use Prisma\Sif\Service\GiftFiscalDeliveryProducer;
use Prisma\Sif\Service\PrivatePaymentNotificationWorker;
use Prisma\Sif\Service\GiftFiscalDeliveryPlanner;
use Prisma\Sif\Exception\SifException;

foreach ([0=>'0',42=>'42'] as $value=>$expected) {
    if (GiftFiscalDeliverySweep::cursor($value)!==$expected) throw new RuntimeException('Invalid numeric cursor');
}
foreach (['0','1','18446744073709551615'] as $value) {
    if (GiftFiscalDeliverySweep::cursor($value)!==$value) throw new RuntimeException('Invalid text cursor');
}
foreach ([null,false,1.0,-1,'','01','-1','1e2',' 1','18446744073709551616','123456789012345678901'] as $value) {
    $denied=false;
    try {GiftFiscalDeliverySweep::cursor($value);}
    catch (SifException) {$denied=true;}
    if (!$denied) throw new RuntimeException('Unsafe cursor accepted');
}
if (PrivatePaymentNotificationWorker::GIFT_FISCAL_CODES!==[GiftFiscalDeliveryPlanner::TEMPLATE]
    || in_array(GiftFiscalDeliveryPlanner::TEMPLATE,PrivatePaymentNotificationWorker::GIFT_RECEIPT_CODES,true)
    || in_array(GiftFiscalDeliveryPlanner::TEMPLATE,PrivatePaymentNotificationWorker::PAYMENT_RECEIPT_CODES,true)) {
    throw new RuntimeException('Fiscal scope must remain independent');
}
$old=getenv(GiftFiscalDeliveryProducer::POLICY_ENV);
try {
    putenv(GiftFiscalDeliveryProducer::POLICY_ENV);
    if (GiftFiscalDeliveryProducer::enabled()) throw new RuntimeException('Default policy not disabled');
} finally {
    putenv($old===false?GiftFiscalDeliveryProducer::POLICY_ENV:GiftFiscalDeliveryProducer::POLICY_ENV.'='.$old);
}
echo "PASS: cursor, policy and exact fiscal scope\n";
