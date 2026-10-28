<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only UC090 grant preview FROM independently sealed human price and
 * private-review records. Every source is locked and verified anew during
 * actual grant; this preview is never a payout, fiscal effect or consent.
 */
final class LateDiscountPostpaymentDocumentaryGrantPreflight
{
    /** @param list<string> $grantRoles Explicit server roles; never HTTP JSON. */
    public function __construct(
        private DiscountEvidencePrivateStorage $storage,
        private array $grantRoles,
        private array $priceRoles,
        private array $attachRoles,
        private array $reviewRoles
    ) {
        if ($grantRoles===[]||$priceRoles===[]||$attachRoles===[]||$reviewRoles===[]) {
            throw new \LogicException('UC090 documentary grant preflight requires all four role policies.');
        }
    }

    /** @param array{actor_id:string,roles:list<string>} $actor Trusted HMAC identity. */
    public function inspect(\PDO $db,array $actor,string $request,int $idInsc,string $payment):array
    {
        if (!$db->inTransaction() || $idInsc<1) {
            throw new \LogicException('UC090 documentary grant preview requires transaction.');
        }
        (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())
            ->lockInscription($db,$idInsc);
        $intake=(new LateDiscountPostpaymentRequestEvidenceReader())
            ->inspect($db,$request,$idInsc,$payment);
        $who=$actor['actor_id']??null;
        if (!is_string($who) || !is_array($actor['roles']??null)
            || !array_is_list($actor['roles'])) {
            throw new \DomainException('UC090 signer does not identify a human reviewer.');
        }
        (new LateDiscountPostpaymentCaseAccess($this->grantRoles,'UC090_APPROVE_POSTPAY'))
            ->allowed($db,$who,$actor['roles'],$intake);
        $rule=(new LateDiscountPostpaymentRuleRegistryReader())->inspect($db,$intake);
        if (($rule['allows_stacking']??null)!==true) {
            throw new \DomainException('UC090 nonstackable discount needs historical provenance.');
        }
        $original=(new LateDiscountPostpaymentOriginalInvoiceQuoteReader())
            ->inspect($db,$intake);
        $priceJournal=new LateDiscountPostpaymentPriceAuthorizationJournal($this->priceRoles);
        $price=$priceJournal->readForPreparation($db,$intake,$rule,$original,$who);
        $before=$original['before_net_cents'];
        $after=$price['after_net_cents']??null;
        if (!is_int($before) || $before<1 || !is_int($after) || $after<0 || $after>=$before
            || ($price['origin']??null)!=='AUTHORIZED_CASE_PRICE_DECISION'
            || ($price['original_quote_hash']??null)!==$original['original_quote_hash']
            || ($price['intake_source_hash']??null)!==$intake['source_fingerprint']) {
            throw new \DomainException('UC090 priced F1 was not independently authorized.');
        }
        $binding=[
            'request_id'=>$intake['request_id'], 'id_insc'=>$intake['id_insc'],
            'uuid_payment'=>$intake['uuid_payment'],
            'intake_source_hash'=>$intake['source_fingerprint'],
            'discount_type'=>$intake['requested_discount_type'],
            'rule_ref'=>$rule['rule_ref'], 'rule_version'=>$rule['rule_version'],
            'original_quote_hash'=>$original['original_quote_hash'],
            'before_net_cents'=>$before, 'reduction_cents'=>$before-$after,
            'after_net_cents'=>$after, 'approved_by'=>$who,
            'approved_at'=>$price['approved_at'], 'currency'=>'EUR', 'status'=>'APPROVED',
        ];
        $digest=LateDiscountPostpaymentApprovedPriceReader::digest($binding);
        $proof=(new LateDiscountPostpaymentProofCaseJournal($this->storage,
            $this->attachRoles,$this->reviewRoles,$priceJournal))
            ->readForPreparation($db,$intake,$rule,$binding,$who,$actor['roles']);
        if (($proof['origin']??null)!=='AUTHORIZED_PRIVATE_CASE_REVIEW'
            || ($proof['approved_price_hash']??null)!==$digest
            || ($proof['eligibility_confirmed']??null)!==true
            || ($proof['retroactivity_confirmed']??null)!==true
            || ($proof['subject_confirmed']??null)!==true
            || ($proof['fiscal_effect_authorized']??null)!==false
            || ($proof['financial_effect_authorized']??null)!==false) {
            throw new \DomainException('UC090 private human review not bound to authorized price.');
        }
        return [
            'request_id'=>$request, 'status'=>'COMMERCIAL_PREVIEW_REVIEW_ONLY',
            'before_net_cents'=>$before, 'after_net_cents'=>$after,
            'candidate_reduction_cents'=>$before-$after,
            'rule_ref'=>$rule['rule_ref'], 'rule_version'=>$rule['rule_version'],
            'private_review_verified'=>true,
            'commercial_approval_granted'=>false,
            'fiscal_effect_authorized'=>false,
            'financial_effect_authorized'=>false,
        ];
    }
}
