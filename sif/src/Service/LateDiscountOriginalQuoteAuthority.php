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
        // The family DDL is additive and may be absent from old installs.
        // Once a case was captured, flag-off must NOT downgrade it to an F1.
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED')!=='1') {
            self::rejectFrozenFamilyDowngrade($db,$request);
            return (new LateDiscountPostpaymentOriginalInvoiceQuoteReader())->inspect($db,$intake);
        }
        $rows=LateDiscountFamilyData::rows($db,
            'SELECT REQUEST_ID FROM uc090_family_contract_scope WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$request],1);
        if ($rows!==[]) {
            if (($rows[0]['REQUEST_ID']??null)!==$request
                || !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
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

    /**
     * Schema introspection works before the additive UC090 migration exists.
     * An unavailable metadata query is never evidence of a missing frozen case.
     * Caller already owns the locked case transaction.
     */
    private static function rejectFrozenFamilyDowngrade(\PDO $db,string $request):void
    {
        $statement=$db->prepare('SELECT TABLE_NAME FROM information_schema.TABLES '
            ."WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='uc090_family_contract_scope' LIMIT 2");
        if(!$statement instanceof \PDOStatement || $statement->execute()!==true) {
            throw new \RuntimeException('UC090 family scope metadata unavailable; legacy fallback denied.');
        }
        $tables=$statement->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($tables)||count($tables)>1) {
            throw new \DomainException('UC090 family scope schema is ambiguous.');
        }
        if($tables===[])return; // Older deployment: no family DDL.
        $frozen=LateDiscountFamilyData::rows($db,
            'SELECT REQUEST_ID FROM uc090_family_contract_scope WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$request],1);
        if($frozen!==[]) {
            throw new \DomainException('UC090 frozen family contract cannot downgrade while feature disabled.');
        }
    }
}
