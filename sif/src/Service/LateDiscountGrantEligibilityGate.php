<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/**
 * UC090 binding between real, locked post-payment request, reviewed commercial
 * rule and immutable approved quote. Pure proof checker, no grant or money IO.
 * A producer MUST independently read signed, private rule/evidence history.
 */
final class LateDiscountGrantEligibilityGate
{
    public function assertVerified(array $intake, array $grant, array $proof): void
    {
        if (($intake['status']??null)!=='PENDING_COMMERCIAL_REVIEW'
            || ($intake['commercial_approval_granted']??null)!==false
            || ($grant['status']??null)!=='COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
            || !is_int($intake['id_insc']??null)
            || ($grant['id_insc']??null)!==$intake['id_insc']
            || ($grant['uuid_payment']??null)!==($intake['uuid_payment']??null)
            || ($grant['source_ref']??null)!==($intake['source_ref']??null)
            || !is_int($intake['requested_discount_type']??null)
            || !is_int($grant['before_net_cents']??null)
            || !is_int($grant['after_net_cents']??null)
            || $grant['after_net_cents']<0
            || $grant['before_net_cents']<=$grant['after_net_cents']
            || $grant['candidate_reduction_cents']!==$grant['before_net_cents']-$grant['after_net_cents']
            || ($grant['fiscal_effect_authorized']??null)!==false
            || ($grant['financial_effect_authorized']??null)!==false) {
            throw new \DomainException('UC090 commercial grant source is inconsistent with intake.');
        }
        // These are SERVER-SOURCED review facts; none can come from request
        // parameters, the declaration of the payer or an inferred UC116 quote.
        foreach (['actor_permission_verified','rule_active_verified','eligibility_verified',
                  'stacking_verified','retroactivity_verified','private_evidence_verified',
                  'frozen_quote_verified','fiscal_scope_review_required'] as $flag) {
            if (($proof[$flag]??null)!==true) {
                throw new \DomainException('UC090 verified commercial proof is incomplete: '.$flag);
            }
        }
        foreach (['request_id','source_ref','uuid_payment','source_fingerprint'] as $key) {
            $expected = $key==='source_fingerprint'
                ? ($intake['source_fingerprint']??null) : ($intake[$key]??null);
            if (!is_string($expected) || ($proof[$key]??null)!==$expected) {
                throw new \DomainException('UC090 commercial proof does not bind the frozen request.');
            }
        }
        if (($proof['id_insc']??null)!==$intake['id_insc']
            || ($proof['discount_type']??null)!==$intake['requested_discount_type']
            || ($proof['approved_by']??null)===($intake['created_by']??null)
            || !is_string($proof['approved_by']??null)
            || !is_string($proof['rule_ref']??null)
            || $proof['rule_ref']!==$grant['rule_ref']
            || !is_string($proof['quote_fingerprint']??null)
            || !preg_match('/^[a-f0-9]{64}$/D',$proof['quote_fingerprint'])
            || !is_string($proof['private_evidence_hash']??null)
            || !preg_match('/^[a-f0-9]{64}$/D',$proof['private_evidence_hash'])
            || $proof['before_net_cents']!==$grant['before_net_cents']
            || $proof['after_net_cents']!==$grant['after_net_cents']
            || $proof['approved_at']!==$grant['approved_at']) {
            throw new \DomainException('UC090 trusted rule/price/evidence proof differs from frozen grant.');
        }
    }
}
