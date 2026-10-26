<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090: joins a recorded AFTER-payment approval to an entire WEB IDPAG
 * group and the original confirmed SIF CHARGE. Not a settlement calculation.
 * This separate path deliberately does not repurpose UC-116's BEFORE-payment
 * documentary projection as commercial entitlement.
 */
final class LateDiscountPostpaymentGroupEvidenceService
{
    public function __construct(
        private LateDiscountPaymentGroupEvidenceService $group,
        private LateDiscountPostpaymentApprovalEvidenceReader $approval
    ) {}

    /** @return array<string,mixed> */
    public function inspect(
        \PDO $webDb, \PDO $sifDb, int $idInsc, string $uuidPayment,
        string $approvalId, string $sourceRef
    ): array {
        if (!$webDb->inTransaction() || !$sifDb->inTransaction()) {
            throw new \LogicException('UC090 postpay/group inspection requires WEB and SIF caller-owned transactions.');
        }
        // Both SIF readers observe the same caller-owned transaction.
        $group = $this->group->inspect($webDb, $sifDb, $idInsc, $uuidPayment);
        $approval = $this->approval->inspect($sifDb, $approvalId, $sourceRef, $uuidPayment, $idInsc);
        return self::bind($group, $approval, $uuidPayment, $idInsc);
    }

    /** @return array<string,mixed> */
    public static function bind(array $group, array $approval, string $uuidPayment, int $idInsc): array
    {
        if ($idInsc < 1 || !self::uuid($uuidPayment)) {
            throw new \InvalidArgumentException('UC090 group/approval identity required.');
        }
        if (!in_array($group['status'] ?? null, [
            'COMMERCIAL_APPROVAL_REVIEW',
            'PAYMENT_GROUP_ATTRIBUTION_REVIEW',
            'PAYER_IDENTITY_AND_FISCAL_REVIEW',
        ], true)
            || ($approval['status'] ?? null) !== 'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
            || ($group['id_insc'] ?? null) !== $idInsc
            || ($approval['id_insc'] ?? null) !== $idInsc
            || !is_int($group['idpag'] ?? null) || $group['idpag'] < 1
            || ($approval['idpag'] ?? null) !== $group['idpag']
            || !is_string($approval['uuid_payment'] ?? null)
            || !hash_equals(strtolower($uuidPayment), $approval['uuid_payment'])
            || !is_int($group['confirmed_charge_cents'] ?? null)
            || $group['confirmed_charge_cents'] < 1
            || !is_int($approval['candidate_reduction_cents'] ?? null)
            || $approval['candidate_reduction_cents'] < 1
            || !is_string($approval['approval_id'] ?? null)
            || !is_string($approval['source_ref'] ?? null)
            || !is_string($group['fingerprint'] ?? null)
            || !is_string($approval['snapshot_fingerprint'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $group['fingerprint']) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $approval['snapshot_fingerprint']) !== 1
            || ($group['reconciliation_complete'] ?? null) !== false
            || ($approval['reconciliation_complete'] ?? null) !== false
            || ($group['financial_effect_authorized'] ?? null) !== false
            || ($approval['financial_effect_authorized'] ?? null) !== false
            || ($approval['fiscal_effect_authorized'] ?? null) !== false
            || ($approval['bank_payer_verified'] ?? null) !== false
            || !array_key_exists('payer_party_key', $group) || $group['payer_party_key'] !== null
            || !array_key_exists('payer_party_key', $approval) || $approval['payer_party_key'] !== null
            || !array_key_exists('available_surplus_cents', $group) || $group['available_surplus_cents'] !== null
            || !array_key_exists('available_surplus_cents', $approval) || $approval['available_surplus_cents'] !== null) {
            throw new \DomainException('UC090 postpayment group grant cannot certify a liquidable surplus.');
        }
        $digest = hash('sha256', implode(':', [
            $group['fingerprint'], $approval['snapshot_fingerprint'],
            strtolower($uuidPayment), (string)$idInsc, (string)$group['idpag'],
        ]));
        return [
            'status'=>'POSTPAY_COMMERCIAL_APPROVAL_FISCAL_AND_PAYER_REVIEW',
            'id_insc'=>$idInsc,
            'idpag'=>$group['idpag'],
            'uuid_payment'=>strtolower($uuidPayment),
            'approval_id'=>$approval['approval_id'],
            'source_ref'=>$approval['source_ref'],
            'candidate_reduction_cents'=>$approval['candidate_reduction_cents'],
            'target_recorded_allocation_cents'=>$group['target_recorded_allocation_cents'] ?? null,
            'group_status'=>$group['status'],
            'snapshot_fingerprint'=>$digest,
            'bank_payer_verified'=>false,
            'payer_party_key'=>null,
            'available_surplus_cents'=>null,
            'reconciliation_complete'=>false,
            'fiscal_effect_authorized'=>false,
            'financial_effect_authorized'=>false,
        ];
    }

    private static function uuid(string $value): bool
    {
        return preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $value) === 1;
    }
}
