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
        return $this->inspectGroup($webDb, $sifDb, $idInsc, $uuidPayment, false);
    }

    /** WEB first, then canonical SIF enrollment locks, then payment evidence. */
    public function inspectWithEnrollmentLock(\PDO $webDb, \PDO $sifDb, int $idInsc, string $uuidPayment): array
    {
        return $this->inspectGroup($webDb, $sifDb, $idInsc, $uuidPayment, true);
    }

    private function inspectGroup(\PDO $webDb, \PDO $sifDb, int $idInsc, string $uuidPayment, bool $lockEnrollments): array
    {
        if (!$webDb->inTransaction() || !$sifDb->inTransaction()) {
            throw new \LogicException('UC090 group scope needs WEB and SIF transactions.');
        }
        $web = $this->web->inspect($webDb, $idInsc);
        if ($lockEnrollments) {
            $relations = [];
            foreach ($web['group_enrollment_ids'] as $member) {
                $relations[] = ['source_type' => 'INSCRIPCIO', 'source_id' => $member];
            }
            (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockRelations($sifDb, $relations);
        }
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
        $operational = $payer['operational_payer'] ?? null;
        if ($operational !== null) {
            if (!is_array($operational) || count($operational) !== 2
                || !in_array($operational['type'] ?? null, ['PERSON', 'ENTITY'], true)
                || !is_string($operational['ref'] ?? null)
                || preg_match('/^DOC-SHA256:[a-f0-9]{64}$/D', $operational['ref']) !== 1
                || ($payer['operational_payer_source'] ?? null) !== 'PAY_CHECKOUT_DECLARED'
                || ($payer['payment_operation_link_source'] ?? null) !== 'FROZEN_RECEIPT_INTENT') {
                throw new \DomainException('UC090 operational payer requires immutable checkout provenance.');
            }
            $operational = ['type' => $operational['type'], 'ref' => $operational['ref']];
        } elseif (($payer['operational_payer_source'] ?? null) !== null) {
            throw new \DomainException('UC090 payer provenance has no corresponding identity.');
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
            'operational_payer' => $operational,
            'operational_payer_source' => $operational === null ? null : 'PAY_CHECKOUT_DECLARED',
            'snapshot_fingerprint' => hash('sha256', $group['fingerprint'] . ':' . $payer['snapshot_fingerprint']),
            'bank_payer_verified' => false,
            'payer_party_key' => null,
            'reconciliation_complete' => false,
            'available_surplus_cents' => null,
            'financial_effect_authorized' => false,
        ];
    }
}
