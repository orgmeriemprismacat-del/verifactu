<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** Presentation only. Never changes the status/ledger or certifies bank nonpayment from silence. */
final class RedsysReturnOutcome
{
    public static function decorate(\PDO $db,array $payment):array
    {
        if (!RedsysLocalCheckoutRetry::enabled() || !in_array($payment['status']??null,['PENDING','REJECTED','REVIEW'],true)) return $payment;
        try {
            $order=$payment['ds_order'];
            $intent=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order);
            if (!is_array($intent) || ($intent['DS_ORDER']??null)!==$order
                || !in_array($intent['STATUS']??null,['PENDING','SUPERSEDED'],true)) return $payment;
            $code=RedsysLocalCheckoutRetry::signedRefusalCode($db,$intent,false);
            if($code!==null){
                $payment['return_state']=(int)$code===9673?'BANK_CANCELLED':'DENIED_VERIFIED';
            } else {
                RedsysLocalCheckoutRetry::assertNoLocalReceipt($db,$intent,false);
                if ($intent['STATUS']==='SUPERSEDED') {
                    $payment['return_state']='SUPERSEDED';
                } elseif (RedsysLocalCheckoutRetry::expired($intent)) {
                    $payment['return_state']='EXPIRED_LOCAL';
                } elseif ($payment['status']==='PENDING') {
                    $payment['return_state']='PENDING_LOCAL';
                }
            }
        } catch (\Throwable) { /* Presentation remains conservative; no custody failure becomes an outcome. */ }
        return $payment;
    }
}
