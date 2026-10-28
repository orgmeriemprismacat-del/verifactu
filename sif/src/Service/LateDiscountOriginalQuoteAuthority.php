<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090 canonical original commercial price selector.
 *
 * A multi-invoice/INSTALLMENT/PACK/GRUP contract can only enter approval
 * after a separately authorised, immutable family-scope capture. Never
 * reconstruct the original course price from a partial receipt.
 *
 * Once a family is captured there is NO fallback to the single-F1 reader if
 * the frozen family is changed, expired, or the feature gate is unavailable.
 */
final class LateDiscountOriginalQuoteAuthority
{
    public static function inspect(\PDO $db, array $intake): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 original commercial price requires locked SIF transaction.');
        }
        $request=$intake['request_id']??null;
        if (!is_string($request) ||
            preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$request)!==1) {
            throw new \DomainException('UC090 original-price intake identity invalid.');
        }
        // The feature is opt-in: no new DDL may be required for existing
        // single-invoice checkouts while the family feature is disabled.
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED')!=='1') {
            return (new LateDiscountPostpaymentOriginalInvoiceQuoteReader())->inspect($db,$intake);
        }
        $rows=LateDiscountFamilyData::rows($db,
            'SELECT REQUEST_ID FROM uc090_family_contract_scope WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$request],1);
        if ($rows!==[]) {
            if (($rows[0]['REQUEST_ID']??null)!==$request
                || getenv('SIF_ENV')!=='development'
                || getenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED')!=='1') {
                throw new \DomainException('UC090 frozen family source exists but is unavailable for review.');
            }
            $quote=(new LateDiscountFamilyContractScopeJournal())
                ->findCurrentQuote($db,$intake);
            if (!is_array($quote) || ($quote['status']??null)!=='ORIGINAL_PRICE_FROZEN_ONLY'
                || ($quote['intake_source_hash']??null)!==($intake['source_fingerprint']??null)
                || !is_int($quote['before_net_cents']??null)
                || $quote['before_net_cents']<=0
                || ($quote['after_net_cents']??null)!==null
                || ($quote['financial_effect_authorized']??null)!==false
                || ($quote['fiscal_effect_authorized']??null)!==false
                || !is_array($quote['family_source']??null)) {
                throw new \DomainException('UC090 previously captured family contract is incomplete.');
            }
            return $quote;
        }
        return (new LateDiscountPostpaymentOriginalInvoiceQuoteReader())->inspect($db,$intake);
    }
}
