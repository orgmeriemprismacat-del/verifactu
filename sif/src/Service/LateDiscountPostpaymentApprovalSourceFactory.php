<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Internal-only composition of TWO real SIF authorities for postpayment
 * approval: a locked, revocable per-request grant and an approved rule row.
 * Quote and evidence are deliberately separate private, trusted readers.
 * No endpoint may substitute POST price, proof or a hardcoded true callback.
 */
final class LateDiscountPostpaymentApprovalSourceFactory
{
    /**
     * Production composition: the after-price is read from a separately
     * approved SIF quote tied to original issued F1; private review bytes
     * are verified using the canonical UC116 protected storage service.
     * No browser can pass an authorization closure or monetary value here.
     */
    public static function withApprovedPriceAndPrivateReview(
        string $intakeRequestId, array $actor, array $approverRoles,
        DiscountEvidencePrivateStorage $storage
    ): LateDiscountPostpaymentVerifiedDecisionReader {
        $who = $actor['actor_id'] ?? null;
        if (!is_string($who) || $who === '') {
            throw new \DomainException('UC090 signed reviewer missing.');
        }
        $price = new LateDiscountPostpaymentApprovedPriceReader();
        $proof = new LateDiscountPostpaymentReviewedProofReader(
            static fn(string $ref, string $sha, int $size): array =>
                $storage->verifyPrivate($ref, $sha, $size)
        );
        return self::make(
            $intakeRequestId, $actor, $approverRoles,
            static fn(\PDO $db, array $intake, array $rule): array =>
                $price->inspect($db, $intake, $rule, $who),
            static fn(\PDO $db, array $intake, array $rule, array $quote): array =>
                $proof->inspect($db, $intake, $rule, $quote, $who)
        );
    }

    /**
     * @param array{actor_id:string,roles:list<string>} $actor Trusted HMAC identity
     * @param list<string> $approverRoles Explicit server policy, no default
     * @param \Closure(\PDO,array,array):array $trustedQuote Canonical pricing owner
     * @param \Closure(\PDO,array,array,array):array $trustedPrivateProof Verified custody
     */
    public static function make(
        string $intakeRequestId, array $actor, array $approverRoles,
        \Closure $trustedQuote, \Closure $trustedPrivateProof
    ): LateDiscountPostpaymentVerifiedDecisionReader {
        if (!is_string($actor['actor_id'] ?? null)
            || !is_array($actor['roles'] ?? null)
            || !array_is_list($actor['roles'])) {
            throw new \DomainException('UC090 trusted reviewer identity unavailable.');
        }
        $authority = new LateDiscountPostpaymentCaseAccess($approverRoles);
        $rules = new LateDiscountPostpaymentRuleRegistryReader();
        $policy = new LateDiscountPostpaymentCommercialDecisionPolicy($approverRoles);
        $roles = $actor['roles'];
        return LateDiscountPostpaymentVerifiedDecisionReader::withCanonicalIntakeReader(
            $intakeRequestId, $actor, $policy,
            static fn(\PDO $db, array $intake): array => $rules->inspect($db, $intake),
            $trustedQuote, $trustedPrivateProof,
            static fn(\PDO $db, string $id, array $intake): bool =>
                $authority->allowed($db, $id, $roles, $intake)
        );
    }
}
