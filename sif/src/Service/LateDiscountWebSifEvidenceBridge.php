<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only cross-system evidence composition for UC-090.
 *
 * WEB and SIF use separate transactions/databases; a composite hash does not
 * turn them into a single atomic snapshot. No payer, fiscal correction,
 * refund or credit may be inferred here. The caller must independently
 * establish versions/freshness and rerun these checks before execution.
 */
final class LateDiscountWebSifEvidenceBridge
{
    public function __construct(
        private LateDiscountWebEnrollmentEvidenceReader $web,
        private LateDiscountSifLedgerEvidenceReader $sif,
        private ?LateDiscountFundLineageReader $fundLineage = null
    ) {
        $this->fundLineage ??= new LateDiscountFundLineageReader();
    }

    public function inspect(\PDO $webDb, \PDO $sifDb, int $idInsc): array
    {
        if (!$webDb->inTransaction() || !$sifDb->inTransaction()) {
            throw new \LogicException('UC090 bridge requires both read transactions.');
        }
        $web = $this->web->inspect($webDb, $idInsc);
        $sif = $this->sif->inspect($sifDb, $idInsc);
        // Read the enrollment-fund lineage under the same SIF transaction,
        // rather than treating invoice-wide allocations as person-level cash.
        $fund = $this->fundLineage->inspect($sifDb, $idInsc);
        return self::bindFundEvidence(self::bindEvidence($web, $sif), $fund, $idInsc);
    }

    /**
     * Strict advisory attachment. A ledger movement is never a proof of
     * a legitimate payee or a successful external bank refund.
     */
    public static function bindFundEvidence(array $result, array $fund, int $idInsc): array
    {
        if ($idInsc < 1 || ($result['id_insc'] ?? null) !== $idInsc
            || ($fund['id_insc'] ?? null) !== $idInsc
            || !self::isHash($fund['snapshot_fingerprint'] ?? null)
            || ($fund['status'] ?? null) !== 'REVIEW_REQUIRED'
            || ($fund['reconciliation_complete'] ?? null) !== false
            || ($fund['financial_effect_authorized'] ?? null) !== false
            || ($fund['bank_refund_verified'] ?? null) !== false
            || !array_key_exists('payer_party_key', $fund)
            || $fund['payer_party_key'] !== null
            || !array_key_exists('available_surplus_cents', $fund)
            || $fund['available_surplus_cents'] !== null
            || ($result['financial_effect_authorized'] ?? null) !== false
            || ($result['reconciliation_complete'] ?? null) !== false
            || !self::isHash($result['composite_fingerprint'] ?? null)) {
            throw new \DomainException('UC090 SIF fund evidence cannot authorize settlement.');
        }
        foreach (['external_allocated_cents','refund_exit_recorded_cents','credit_created_cents'] as $amount) {
            if (!is_int($fund[$amount] ?? null) || $fund[$amount] < 0) {
                throw new \DomainException('UC090 fund movement amount is not verified.');
            }
        }
        if (!is_int($fund['net_internal_transfer_cents'] ?? null)
            || !is_bool($fund['contains_unclassified_movement'] ?? null)) {
            throw new \DomainException('UC090 transfer evidence is malformed.');
        }
        $result['fund_snapshot_fingerprint'] = $fund['snapshot_fingerprint'];
        $result['funds_review'] = [
            'external_allocated_cents' => $fund['external_allocated_cents'],
            'refund_exit_recorded_cents' => $fund['refund_exit_recorded_cents'],
            'credit_created_cents' => $fund['credit_created_cents'],
            'net_internal_transfer_cents' => $fund['net_internal_transfer_cents'],
            'contains_unclassified_movement' => $fund['contains_unclassified_movement'],
        ];
        $result['composite_fingerprint'] = hash('sha256',
            $result['composite_fingerprint'] . ':' . $fund['snapshot_fingerprint']);
        return $result;
    }

    /**
     * This pure binding is useful for testing; caller-supplied arrays are
     * never in themselves trusted evidence for creating a case or payment.
     */
    public static function bindEvidence(array $web, array $sif): array
    {
        $idWeb = $web['id_insc'] ?? null;
        if (!is_int($idWeb) || $idWeb < 1 || ($sif['id_insc'] ?? null) !== $idWeb) {
            throw new \DomainException('UC090 WEB/SIF enrollment identity mismatch.');
        }
        $idpag = $web['idpag'] ?? null;
        if (!is_int($idpag) || $idpag < 1) {
            throw new \DomainException('UC090 WEB payment group identity is unverified.');
        }
        $webHash = $web['snapshot_fingerprint'] ?? null;
        $sifHash = $sif['snapshot_fingerprint'] ?? null;
        if (!self::isHash($webHash) || !self::isHash($sifHash)) {
            throw new \DomainException('UC090 evidence fingerprints are unavailable.');
        }
        if (($web['reconciliation_complete'] ?? null) !== false
            || ($sif['reconciliation_complete'] ?? null) !== false
            || ($web['financial_effect_authorized'] ?? null) !== false
            || ($sif['financial_effect_authorized'] ?? null) !== false
            || !array_key_exists('payer_party_key', $web) || $web['payer_party_key'] !== null
            || !array_key_exists('payer_party_key', $sif) || $sif['payer_party_key'] !== null
            || !array_key_exists('available_surplus_cents', $web) || $web['available_surplus_cents'] !== null
            || !array_key_exists('available_surplus_cents', $sif) || $sif['available_surplus_cents'] !== null) {
            throw new \DomainException('UC090 input evidence must be non-settled, payer-neutral.');
        }
        $members = $web['group_enrollment_ids'] ?? null;
        if (!is_array($members) || $members === [] || count($members) > 200
            || !in_array($idWeb, $members, true)
            || count($members) !== count(array_unique($members, SORT_REGULAR))) {
            throw new \DomainException('UC090 IDPAG membership is inconsistent.');
        }
        $invoiceCount = $sif['invoice_count'] ?? null;
        if (!is_int($invoiceCount) || $invoiceCount < 0) {
            throw new \DomainException('UC090 SIF invoice evidence is incomplete.');
        }
        $shared = count($members) > 1
            || ($sif['has_shared_invoice'] ?? false) === true
            || ($sif['has_ambiguous_relation'] ?? false) === true;
        $approval = ($web['status'] ?? '') === 'DOCUMENTARY_APPROVAL_RECORDED';
        $state = !$approval
            ? 'COMMERCIAL_APPROVAL_REVIEW'
            : ($shared ? 'SHARED_SOURCE_REVIEW' : ($invoiceCount === 0
                ? 'FISCAL_COVERAGE_REVIEW'
                : 'PAYER_AND_FISCAL_REVIEW'));
        $context = [
            'id_insc'=>$idWeb,'idpag'=>$idpag,
            'web_fingerprint'=>$webHash,
            'sif_fingerprint'=>$sifHash,
            'source_state'=>$state,
        ];
        return [
            'status'=>$state,
            'id_insc'=>$idWeb,
            'idpag'=>$idpag,
            'web_snapshot_fingerprint'=>$webHash,
            'sif_snapshot_fingerprint'=>$sifHash,
            'composite_fingerprint'=>hash('sha256', json_encode($context,
                JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
            'shared_commercial_source'=>$shared,
            'invoice_count'=>$invoiceCount,
            'commercial_approval_recorded'=>$approval,
            'reconciliation_complete'=>false,
            'payer_party_key'=>null,
            'available_surplus_cents'=>null,
            'financial_effect_authorized'=>false,
        ];
    }

    private static function isHash(mixed $hash): bool
    {
        return is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash) === 1;
    }
}
