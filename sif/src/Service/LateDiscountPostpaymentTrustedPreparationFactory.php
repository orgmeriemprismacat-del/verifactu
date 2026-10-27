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
