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
        private LateDiscountPostpaymentApprovalEvidenceReader $approval,
        private ?LateDiscountSifLedgerEvidenceReader $ledger = null
    ) {}

    /** Bind the existing WEB/group readers to a frozen, re-read N:M approval. */
    public function inspectWithRecordedCoverage(
        \PDO $webDb, \PDO $sifDb, int $idInsc, string $uuidPayment,
        string $approvalId, string $sourceRef
    ): array {
        if (!$webDb->inTransaction() || !$sifDb->inTransaction()) {
            throw new \LogicException('UC090 postpayment coverage requires WEB and SIF caller-owned transactions.');
        }
        $group = $this->group->inspectWithEnrollmentLock($webDb, $sifDb, $idInsc, $uuidPayment);
        $approval = $this->approval->inspectWithCoverage($sifDb, $approvalId, $sourceRef, $uuidPayment, $idInsc);
        $result = self::bind($group, $approval, $uuidPayment, $idInsc);
        $coverage = $approval['sif_coverage'];
        $result['sif_coverage'] = $coverage;
        $result['status'] = $coverage['current_matches_recorded'] === true
            ? 'POSTPAY_RECORDED_COVERAGE_PAYER_FISCAL_REVIEW'
            : 'POSTPAY_RECORDED_COVERAGE_CHANGED_REVIEW';
        $result['snapshot_fingerprint'] = hash('sha256', $result['snapshot_fingerprint'] . ':'
            . $coverage['coverage_fingerprint'] . ':' . $coverage['current_evidence_hash']);
        return $result;
    }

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

    /**
     * Inspects ALL SIF invoice-linked payments for an enrollment, not only the
     * approved CHARGE. Cross-DB reads are NOT atomic or permission to refund.
     */
    public function inspectWithLedger(
        \PDO $webDb, \PDO $sifDb, int $idInsc, string $uuidPayment,
        string $approvalId, string $sourceRef
    ): array {
        $result = $this->inspect($webDb, $sifDb, $idInsc, $uuidPayment, $approvalId, $sourceRef);
        $ledger = ($this->ledger ?? new LateDiscountSifLedgerEvidenceReader())->inspect($sifDb, $idInsc);
        return self::bindLedgerCoverage($result, $ledger);
    }

    /**
     * Group/approval/fund snapshots alone never establish spendable surplus.
     * This pure join identifies multi-charge/refund/cross-source cases that
     * need an N:M settlement plan and immutable authorization evidence.
     */
    public static function bindLedgerCoverage(array $postpay, array $ledger): array
    {
        $idInsc = $postpay['id_insc'] ?? null;
        $anchor = $postpay['uuid_payment'] ?? null;
        $charges = $ledger['original_charge_payment_uuids'] ?? null;
        $refunds = $ledger['registered_refund_payment_uuids'] ?? null;
        $credits = $ledger['compensation_payment_uuids'] ?? null;
        $missing = $ledger['unmatched_fund_payment_uuids'] ?? null;
        if (!is_int($idInsc) || $idInsc < 1 || !is_string($anchor) || !self::uuid($anchor)
            || ($postpay['status'] ?? null) !== 'POSTPAY_COMMERCIAL_APPROVAL_FISCAL_AND_PAYER_REVIEW'
            || ($ledger['status'] ?? null) !== 'REVIEW_REQUIRED'
            || ($ledger['id_insc'] ?? null) !== $idInsc
            || !is_int($ledger['invoice_count'] ?? null) || $ledger['invoice_count'] < 0
            || !is_int($ledger['payment_count'] ?? null) || $ledger['payment_count'] < 0
            || !is_array($charges) || !is_array($refunds) || !is_array($credits) || !is_array($missing)
            || ($ledger['has_multi_charge_scope'] ?? null) !== (count($charges) > 1)
            || !is_bool($ledger['has_unconfirmed_payment_sources'] ?? null)
            || !is_bool($ledger['has_unclassified_payment_sources'] ?? null)
            || ($postpay['financial_effect_authorized'] ?? null) !== false
            || ($postpay['fiscal_effect_authorized'] ?? null) !== false
            || ($ledger['reconciliation_complete'] ?? null) !== false
            || ($ledger['financial_effect_authorized'] ?? null) !== false
            || !array_key_exists('available_surplus_cents', $ledger) || $ledger['available_surplus_cents'] !== null
            || !array_key_exists('payer_party_key', $ledger) || $ledger['payer_party_key'] !== null
            || !is_string($postpay['snapshot_fingerprint'] ?? null)
            || !is_string($ledger['snapshot_fingerprint'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $postpay['snapshot_fingerprint']) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $ledger['snapshot_fingerprint']) !== 1) {
            throw new \DomainException('UC090 postpayment multi-source evidence is inconsistent.');
        }
        $seen = [];
        foreach ([$charges, $refunds, $credits] as $rows) {
            foreach ($rows as $paymentId) {
                if (!is_string($paymentId) || !self::uuid($paymentId) || isset($seen[$paymentId])) {
                    throw new \DomainException('UC090 duplicate or invalid payment classification.');
                }
                $seen[$paymentId] = true;
            }
        }
        $unmatched = [];
        foreach ($missing as $paymentId) {
            if (!is_string($paymentId) || !self::uuid($paymentId) || isset($unmatched[$paymentId])) {
                throw new \DomainException('UC090 invalid fund-only payment source.');
            }
            $unmatched[$paymentId] = true;
        }
        if (count($seen) > $ledger['payment_count']) {
            throw new \DomainException('UC090 ledger count contradicts classified payments.');
        }
        if (count($seen) < $ledger['payment_count']
            && $ledger['has_unclassified_payment_sources'] !== true) {
            throw new \DomainException('UC090 classified ledger count is incomplete.');
        }
        $anchorRecorded = isset($seen[$anchor]) && in_array($anchor, $charges, true);
        $historyReview = $refunds !== [] || $credits !== [];
        $sourceReview = $missing !== [] || $ledger['has_unconfirmed_payment_sources']
            || $ledger['has_unclassified_payment_sources']
            || ($ledger['has_ambiguous_relation'] ?? false) === true
            || ($ledger['has_shared_invoice'] ?? false) === true;
        $status = !$anchorRecorded || $ledger['invoice_count'] === 0
            ? 'POSTPAY_INVOICE_COVERAGE_REVIEW'
            : ($sourceReview ? 'POSTPAY_FUND_SOURCE_REVIEW'
            : (count($charges) > 1 ? 'POSTPAY_MULTI_CHARGE_SCOPE_REVIEW'
            : ($historyReview ? 'POSTPAY_REFUND_CREDIT_HISTORY_REVIEW'
            : 'POSTPAY_PAYER_FISCAL_SETTLEMENT_REVIEW')));
        $postpay['status'] = $status;
        $postpay['invoice_count'] = $ledger['invoice_count'];
        $postpay['payment_count'] = $ledger['payment_count'];
        $postpay['original_charge_payment_uuids'] = $charges;
        $postpay['registered_refund_payment_uuids'] = $refunds;
        $postpay['compensation_payment_uuids'] = $credits;
        $postpay['unmatched_fund_payment_uuids'] = array_keys($unmatched);
        $postpay['approved_charge_present_in_invoice_coverage'] = $anchorRecorded;
        $postpay['requires_full_multi_payment_reconciliation'] = count($charges) > 1 || $historyReview || $sourceReview || !$anchorRecorded;
        $postpay['snapshot_fingerprint'] = hash('sha256',
            $postpay['snapshot_fingerprint'] . ':' . $ledger['snapshot_fingerprint']);
        $postpay['bank_payer_verified'] = false;
        $postpay['payer_party_key'] = null;
        $postpay['available_surplus_cents'] = null;
        $postpay['reconciliation_complete'] = false;
        $postpay['fiscal_effect_authorized'] = false;
        $postpay['financial_effect_authorized'] = false;
        return $postpay;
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
