<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090 read-only WEB group + global SIF charge scope, optionally enriched
 * with frozen commercial payer evidence. Never authorizes money or consent.
 */
final class LateDiscountPaymentGroupEvidenceService
{
    public function __construct(
        private LateDiscountWebEnrollmentEvidenceReader $web,
        private LateDiscountPaymentScopeReader $payment,
        private LateDiscountPaymentGroupBinding $binding,
        private ?LateDiscountCommercialPayerEvidenceReader $commercialPayer = null
    ) {}

    public function inspect(\PDO $webDb, \PDO $sifDb, int $idInsc, string $uuidPayment): array
    {
        if (!$webDb->inTransaction() || !$sifDb->inTransaction()) {
            throw new \LogicException('UC090 group scope needs WEB and SIF transactions.');
        }
        $web = $this->web->inspect($webDb, $idInsc);
        $payment = $this->payment->inspect($sifDb, $uuidPayment);
        $result = $this->binding->check($web, $payment);
        $result['discount_source_state'] = $web['status'];
        $result['has_approved_documentary_projection'] = ($web['status'] === 'DOCUMENTARY_APPROVAL_RECORDED');
        if (!$result['has_approved_documentary_projection']) {
            $result['status'] = 'COMMERCIAL_APPROVAL_REVIEW';
        }
        return $result;
    }

    /**
     * Reuses the exact same UUID_PAYMENT for the global payment and for
     * the payer-provenance reader in the same SIF transaction.
     */
    public function inspectWithDeclaredPayer(
        \PDO $webDb, \PDO $sifDb, int $idInsc, string $uuidPayment, string $uuidOperation
    ): array {
        $group = $this->inspect($webDb, $sifDb, $idInsc, $uuidPayment);
        $payer = ($this->commercialPayer ?? new LateDiscountCommercialPayerEvidenceReader())
            ->inspect($sifDb, $uuidPayment, $uuidOperation);
        return self::bindDeclaredPayer($group, $payer, $uuidPayment);
    }

    /** Bind trusted results only; this pure helper is not a public API. */
    public static function bindDeclaredPayer(array $group, array $payer, string $uuidPayment): array
    {
        if (!is_string($payer['uuid_payment'] ?? null)
            || !hash_equals(strtolower($uuidPayment), $payer['uuid_payment'])
            || !is_string($group['fingerprint'] ?? null)
            || !is_string($payer['snapshot_fingerprint'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $group['fingerprint']) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $payer['snapshot_fingerprint']) !== 1
            || !in_array($group['status'] ?? null, [
                'COMMERCIAL_APPROVAL_REVIEW', 'PAYMENT_GROUP_ATTRIBUTION_REVIEW',
                'PAYER_IDENTITY_AND_FISCAL_REVIEW',
            ], true)
            || !is_int($group['idpag'] ?? null) || $group['idpag'] < 1
            || ($group['reconciliation_complete'] ?? null) !== false
            || ($group['financial_effect_authorized'] ?? null) !== false
            || !array_key_exists('payer_party_key', $group) || $group['payer_party_key'] !== null
            || !array_key_exists('available_surplus_cents', $group) || $group['available_surplus_cents'] !== null
            || ($payer['bank_payer_verified'] ?? null) !== false
            || ($payer['reconciliation_complete'] ?? null) !== false
            || ($payer['financial_effect_authorized'] ?? null) !== false
            || !array_key_exists('payer_party_key', $payer) || $payer['payer_party_key'] !== null
            || !array_key_exists('available_surplus_cents', $payer) || $payer['available_surplus_cents'] !== null) {
            throw new \DomainException('UC090 payer/group evidence cannot certify a refund.');
        }
        $declared = ($payer['status'] ?? null) === 'DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED'
            ? ($payer['declared_payer_party_key'] ?? null) : null;
        if ($declared !== null && (!is_string($declared)
            || preg_match('/^[A-Za-z0-9._:-]{1,100}$/D', $declared) !== 1)) {
            throw new \DomainException('UC090 commercial payer key invalid.');
        }
        $readyForReview = $declared !== null
            && ($group['status'] ?? null) === 'PAYER_IDENTITY_AND_FISCAL_REVIEW';
        return [
            'status' => $readyForReview ? 'DECLARED_PAYER_BANK_AND_FISCAL_REVIEW' : 'PAYER_OR_FISCAL_REVIEW',
            'id_insc' => $group['id_insc'] ?? null,
            'idpag' => $group['idpag'],
            'uuid_payment' => strtolower($uuidPayment),
            'uuid_operation' => $payer['uuid_operation'] ?? null,
            'declared_payer_party_key' => $readyForReview ? $declared : null,
            'snapshot_fingerprint' => hash('sha256', $group['fingerprint'] . ':' . $payer['snapshot_fingerprint']),
            'bank_payer_verified' => false,
            'payer_party_key' => null,
            'reconciliation_complete' => false,
            'available_surplus_cents' => null,
            'financial_effect_authorized' => false,
        ];
    }
}
