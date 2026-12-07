<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090: wire the stored, separately authorized human price decision into the
 * existing atomic price/proof preparation writer. This class NEVER chooses
 * the new price, authorizes a private proof, issues a rectification or moves
 * money. The proof reader must independently bind real private custody to
 * the exact intake, rule, quote and reviewed beneficiary.
 *
 * Current approved-quote journal contract requires the same authorized
 * reviewer identity at price preparation. Do not silently change that scope
 * to a different actor without an explicit provenance/role model.
 */
final class LateDiscountPostpaymentTrustedPreparationFactory
{
    /**
     * Complete backend composition for a reviewed documentary UC090 case.
     * The upload, attachment, and explicit human review MUST already be
     * durably confirmed in SIF under separate grants. No synthetic callback
     * is accepted and no POST flags establish eligibility.
     *
     * @param array{actor_id:string,roles:list<string>} $reviewer Signed HMAC actor.
     * @param list<string> $approvalRoles @param list<string> $priceRoles
     * @param list<string> $attachRoles @param list<string> $reviewRoles
     */
    public static function withStoredHumanReview(
        array $reviewer, array $approvalRoles, array $priceRoles,
        array $attachRoles, array $reviewRoles,
        DiscountEvidencePrivateStorage $storage
    ): LateDiscountPostpaymentEvidencePreparationService {
        if (!is_array($reviewer['roles'] ?? null)
            || !array_is_list($reviewer['roles']) || $reviewRoles === []
            || $attachRoles === []) {
            throw new \DomainException('UC090 signed reviewer or documentary roles unavailable.');
        }
        $journal = new LateDiscountPostpaymentProofCaseJournal(
            $storage, $attachRoles, $reviewRoles,
            new LateDiscountPostpaymentPriceAuthorizationJournal($priceRoles)
        );
        $roles = $reviewer['roles'];
        return self::make(
            $reviewer, $approvalRoles, $priceRoles,
            static fn(\PDO $db,array $intake,array $rule,array $price,string $actor):array =>
                $journal->readForPreparation($db,$intake,$rule,$price,$actor,$roles),
            $storage
        );
    }

    /**
     * @param array{actor_id:string,roles:list<string>} $reviewer Signed HMAC actor.
     * @param list<string> $approvalRoles Current case-grant role policy.
     * @param list<string> $priceRoles Explicit historical price-authorizer roles.
     * @param \Closure(\PDO,array,array,array,string):array $reviewDecision Independent review authority
     */
    public static function make(
        array $reviewer, array $approvalRoles, array $priceRoles,
        \Closure $reviewDecision, DiscountEvidencePrivateStorage $storage
    ): LateDiscountPostpaymentEvidencePreparationService {
        if (!is_string($reviewer['actor_id'] ?? null)
            || !is_array($reviewer['roles'] ?? null) || !array_is_list($reviewer['roles'])
            || $approvalRoles === [] || $priceRoles === []) {
            throw new \DomainException('UC090 trusted price/proof preparation policy incomplete.');
        }
        $price = new LateDiscountPostpaymentPriceAuthorizationJournal($priceRoles);
        return new LateDiscountPostpaymentEvidencePreparationService(
            $reviewer, $approvalRoles,
            static fn(\PDO $db, array $intake, array $rule, array $original, string $actor): array =>
                $price->readForPreparation($db, $intake, $rule, $original, $actor),
            $reviewDecision,
            $storage
        );
    }
}
