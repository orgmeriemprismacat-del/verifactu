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
        private LateDiscountSifLedgerEvidenceReader $sif
    ) {}

    public function inspect(\PDO $webDb, \PDO $sifDb, int $idInsc): array
    {
        if (!$webDb->inTransaction() || !$sifDb->inTransaction()) {
            throw new \LogicException('UC090 bridge requires both read transactions.');
        }
        $web = $this->web->inspect($webDb, $idInsc);
        $sif = $this->sif->inspect($sifDb, $idInsc);
        return self::bindEvidence($web, $sif);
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
