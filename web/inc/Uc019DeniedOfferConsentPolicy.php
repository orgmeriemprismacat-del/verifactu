<?php
declare(strict_types=1);

/**
 * UC-019: human commercial consent is separate from billing confirmation.
 * Browser assent never authorizes money. The WEB preflight and SIF must still
 * re-read WEB+latest COMMITTED decision/price and reconcile the ledger.
 */
final class Uc019DeniedOfferConsentPolicy
{
    /** Returns null for ordinary checkout, a stable offer identity otherwise. */
    public static function identity(array $approved): ?string
    {
        $offer=$approved['uc019_denied_offer']??null;
        if($offer===null){
            if((int)($approved['discount_status']??1)===2
               && in_array((int)($approved['discount_type']??-1),[0,1],true)){
                throw new RuntimeException('UC019_DENIED_OFFER_PREVIEW_MISSING');
            }
            return null;
        }
        if(!is_array($offer)
           || ($offer['source']??null)!=='WEB_DENIAL_PREVIEW_ONLY'
           || !in_array($offer['target_type']??null,[0,1],true)
           || (int)($approved['discount_status']??-1)!==2
           || ($approved['discount_type']??null)!==$offer['target_type']
           || !is_string($offer['request_id']??null)
           || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$offer['request_id'])!==1
           || !is_string($offer['amount']??null)
           || ($offer['amount']??null)!==($approved['total_amount']??null)
           || !preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$offer['amount'])) {
            throw new RuntimeException('UC019_DENIED_OFFER_PREVIEW_CHANGED');
        }
        return implode('|',[
            'UC019-DENIAL-ACCEPTANCE-V1',
            $offer['request_id'],
            (string)$offer['target_type'],
            (string)$approved['enrollment_id'],
            (string)$approved['idpag'],
            $offer['amount'],
        ]);
    }

    public static function assertConfirmed(array $approved, array $post): void
    {
        $identity=self::identity($approved);
        if($identity!==null && ($post['uc019_accept_offer']??null)!=='1'){
            throw new RuntimeException('UC019_DENIED_OFFER_EXPLICIT_ACCEPTANCE_REQUIRED');
        }
        // No POST field is required or trusted for ordinary courses.
    }
}
