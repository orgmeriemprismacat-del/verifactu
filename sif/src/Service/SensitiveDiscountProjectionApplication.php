<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * UC-020b signed-actor application boundary. No financial proposal, reviewer,
 * case, role, operation, time or payment flag comes from the HTTP payload.
 *
 * The quote is ALWAYS freshly rebuilt by the existing SIF/WEB preflight, not
 * from the browser or an HMAC client's commercial values. Stage services
 * independently recheck locked grants, ledger/payment fences and quote.
 */
final class SensitiveDiscountProjectionApplication
{
    public function __construct(
        private SensitiveDiscountProjectionCaseAuthority $authority,
        private SensitiveDiscountProjectionPreflight $preflight,
        private SensitiveDiscountAuthorizedProjectionAdapter $actions,
        private ?SensitiveDiscountApprovedAmountBinder $approvedAmountBinder=null
    ) {}

    /**
     * @param array<string,mixed> $signedActor from InternalApiAuthenticator
     * @param array<string,mixed> $request validated signed JSON only
     */
    public function handle(\PDO $sif, \PDO $web, array $signedActor, array $request): array
    {
        $actor = $signedActor['actor_id'] ?? null;
        $roles = $signedActor['roles'] ?? null;
        if (($signedActor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_string($actor)
            || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor) !== 1
            || !is_array($roles) || !array_is_list($roles) || $roles === []) {
            throw SifException::unauthorized('UC020b requires a signed current internal actor.');
        }
        $action = $request['action'] ?? null;
        $validation = $request['uuid_validation'] ?? null;
        $businessId = $request['request_id'] ?? null;
        if (!is_string($action) || !is_string($validation) || !is_string($businessId)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $validation) !== 1
            || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $businessId) !== 1) {
            throw SifException::validation('UC020b signed projection request identity invalid.');
        }
        $expected = $action === 'acknowledge'
            ? ['action','proof','request_id','uuid_validation']
            : ['action','request_id','uuid_validation'];
        $keys = array_keys($request);
        sort($keys);
        if ($keys !== $expected) {
            throw SifException::validation('UC020b signed projection request shape not allowlisted.');
        }
        if (!in_array($action, [
            'inspect','bind-approved-amount','prepare','acknowledge','complete','reconcile','reconcile-notification'
        ], true)) {
            throw SifException::validation('UC020b projection action not supported.');
        }
        if ($sif->inTransaction() || $web->inTransaction()) {
            throw SifException::conflict('UC020b application refuses borrowed transactions.');
        }

        $this->authority->assertAllowed(
            $sif, $actor, $roles, $validation, $businessId, $action
        );
        if ($action==='bind-approved-amount') {
            if ($this->approvedAmountBinder===null) {
                throw SifException::unavailable('UC020b approved amount binder not configured.');
            }
            $bound=$this->approvedAmountBinder->bind($sif,$actor,$validation);
            if (($bound['uuid_validation'] ?? null)!==$validation
                || !is_bool($bound['idempotency_reused'] ?? null)
                || ($bound['commercial_applied'] ?? null)!==false
                || ($bound['payment_enabled'] ?? null)!==false) {
                throw SifException::conflict('UC020b approved amount binding not confirmed.');
            }
            return ['request_id'=>$businessId,'status'=>'APPROVED_AMOUNT_BOUND']+$bound;
        }
        if ($action === 'reconcile' || $action === 'reconcile-notification') {
            // A possible committed WEB CAS is not a fresh PENDING enrollment.
            // Never try to recompute an old proposal or repeat its WEB write.
            return $this->actions->dispatch($sif, $web, $actor, $businessId, $action);
        }

        // These service rows are obtained from SIF+WEB, not from POST.
        $proposal = $this->preflight->inspect($sif, $web, $actor, $validation);
        self::assertFreshProposal($proposal, $validation);
        if ($action === 'inspect') {
            // Whitelist public commercial fields; no reviewer, internal proof,
            // rule snapshot, subject key or documentary category is serialized.
            return [
                'uuid_validation' => $validation,
                'status' => 'QUOTE_PREVIEW',
                'proposed_net' => $proposal['proposed_net'],
                'quote_revision' => $proposal['quote_revision'],
                'requires_reconfirmation' => true,
                'commercial_applied' => false,
                'payment_enabled' => false,
            ];
        }
        if ($action === 'acknowledge') {
            $proof = $request['proof'] ?? null;
            if (!is_string($proof) || strlen($proof) < 16 || strlen($proof) > 4096
                || strpbrk($proof, "\0\r\n") !== false) {
                throw SifException::validation('UC020b signed confirmation proof invalid.');
            }
            return $this->actions->dispatch($sif, $web, $actor, $businessId, $action, [
                'proposal' => $proposal,
                'proof' => $proof,
                'now' => new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            ]);
        }
        return $this->actions->dispatch($sif, $web, $actor, $businessId, $action, [
            'proposal' => $proposal,
        ]);
    }

    /** Strict result contract, independent of any submitted values. */
    private static function assertFreshProposal(mixed $proposal, string $validation): void
    {
        if (!is_array($proposal)) {
            throw SifException::unavailable('UC020b authoritative quote unavailable.');
        }
        $keys = array_keys($proposal);
        sort($keys);
        if ($keys !== [
            'decision','expected_valid_desc','id_insc','needs_reconfirmation',
            'new_discount_type','payment_enabled','price_applied',
            'proposal_fingerprint','proposed_net','quote_revision',
            'uuid_operation','uuid_validation',
        ] || ($proposal['uuid_validation'] ?? null) !== $validation
            || !is_string($proposal['uuid_operation'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $proposal['uuid_operation']) !== 1
            || !is_int($proposal['id_insc']) || $proposal['id_insc'] < 1
            || $proposal['id_insc'] > 2147483647
            || !in_array($proposal['decision'], ['APPROVED','REJECTED'], true)
            || !is_int($proposal['new_discount_type'])
            || !in_array($proposal['new_discount_type'], [0,1,5,6,7,8], true)
            || !is_int($proposal['expected_valid_desc'])
            || $proposal['expected_valid_desc'] !==
                ($proposal['decision'] === 'APPROVED' ? 1 : 2)
            || ($proposal['decision'] === 'REJECTED'
                && !in_array($proposal['new_discount_type'], [0,1], true))
            || ($proposal['decision'] === 'APPROVED'
                && !in_array($proposal['new_discount_type'], [5,6,7,8], true))
            || !is_string($proposal['quote_revision'])
            || preg_match('/^[A-Za-z0-9._:-]{2,80}$/D', $proposal['quote_revision']) !== 1
            || !is_string($proposal['proposal_fingerprint'])
            || preg_match('/^[a-f0-9]{64}$/D', $proposal['proposal_fingerprint']) !== 1
            || ($proposal['needs_reconfirmation'] ?? null) !== true
            || ($proposal['price_applied'] ?? null) !== false
            || ($proposal['payment_enabled'] ?? null) !== false) {
            throw SifException::conflict('UC020b backend proposal is not an exact nonbillable offer.');
        }
        try {
            $cents = DecimalAmount::cents($proposal['proposed_net'] ?? null);
        } catch (\InvalidArgumentException) {
            throw SifException::conflict('UC020b backend offer amount is not exact.');
        }
        if ($cents <= 0) {
            throw SifException::conflict('UC020b backend offer requires positive net amount.');
        }
    }
}
