<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090: read a previously frozen commercial late-discount grant.
 * Both snapshots are locked in the caller's SIF transaction. This does not
 * prove the payer, fiscal suitability, or that any refund/credit is due.
 * HTTP, banking and settlement effects are deliberately absent.
 */
final class LateDiscountPostpaymentApprovalEvidenceReader
{
    /** Read the grant and revalidate the recorded N:M graph without updating it. */
    public function inspectWithCoverage(
        \PDO $db, string $approvalId, string $sourceRef, string $uuidPayment, int $idInsc
    ): array {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 approval coverage requires a caller-owned SIF transaction.');
        }
        (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockInscription($db, $idInsc);
        $approval = $this->inspect($db, $approvalId, $sourceRef, $uuidPayment, $idInsc);
        $approval['sif_coverage'] = (new LateDiscountPostpaymentCoverageJournal())->inspect($db, $approval);
        return $approval;
    }

    /**
     * UC090 consumer path for grants created from a Secretariat intake.
     * Requires immutable 1:1 link alongside the recorded fiscal/fund graph.
     * The request is not entitlement and neither returned object moves money.
     */
    public function inspectWithIntakeCoverage(
        \PDO $db, string $intakeRequestId, string $approvalId,
        string $sourceRef, string $uuidPayment, int $idInsc
    ): array {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 approved intake inspection needs a SIF transaction.');
        }
        (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())
            ->lockInscription($db, $idInsc);
        $intake = (new LateDiscountPostpaymentRequestEvidenceReader())
            ->inspect($db, $intakeRequestId, $idInsc, $uuidPayment);
        if ($intake['source_ref'] !== $sourceRef) {
            throw new \DomainException('UC090 approval source differs from pending request.');
        }
        $approved = $this->inspectWithCoverage(
            $db, $approvalId, $sourceRef, $uuidPayment, $idInsc
        );
        $approved['intake_binding'] = (new LateDiscountGrantIntakeLinkJournal())
            ->inspect($db, $intake, $approved);
        return $approved;
    }

    /** @return array<string,mixed> */
    public function inspect(\PDO $db, string $approvalId, string $sourceRef, string $uuidPayment, int $idInsc): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 approval evidence requires a caller-owned transaction.');
        }
        self::token($approvalId, 100, 8);
        self::token($sourceRef, 120, 8);
        $uuidPayment = self::uuid($uuidPayment);
        if ($idInsc < 1) {
            throw new \InvalidArgumentException('UC090 approval evidence needs an enrollment.');
        }
        $r = $this->one($db,
            'SELECT * FROM uc090_postpayment_commercial_approval WHERE APPROVAL_ID=? LIMIT 2 FOR UPDATE',
            [$approvalId]);
        if ($r === null || ($r['APPROVAL_ID'] ?? null) !== $approvalId
            || ($r['SOURCE_REF'] ?? null) !== $sourceRef
            || ($r['STATUS'] ?? null) !== 'PENDING_FISCAL_REVIEW'
            || self::positive($r['ID_INSC'] ?? null) !== $idInsc
            || self::uuid($r['UUID_PAYMENT'] ?? null) !== $uuidPayment) {
            throw new \DomainException('UC090 frozen postpayment grant is missing or mismatched.');
        }
        $payment = $this->one($db,
            'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT, IDPAG, DATA_MOVIMENT '
                . 'FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE',
            [$uuidPayment]);
        if ($payment === null || self::uuid($payment['UUID_PAYMENT'] ?? null) !== $uuidPayment
            || ($payment['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($payment['ESTAT'] ?? null) !== 'CONFIRMED'
            || self::positiveOrNull($r['IDPAG'] ?? null) !== self::positiveOrNull($payment['IDPAG'] ?? null)) {
            throw new \DomainException('UC090 grant no longer matches a confirmed CHARGE.');
        }
        $approvedAt = self::dateTime($r['APPROVED_AT'] ?? null);
        $chargeAt = self::dateTime($payment['DATA_MOVIMENT'] ?? null);
        if ($approvedAt <= $chargeAt) {
            throw new \DomainException('UC090 approval must follow the external CHARGE.');
        }
        $before = self::cents($r['BEFORE_NET_CENTS'] ?? null);
        $after = self::cents($r['AFTER_NET_CENTS'] ?? null);
        $reduction = self::cents($r['CANDIDATE_REDUCTION_CENTS'] ?? null);
        if ($before <= $after || $before - $after !== $reduction) {
            throw new \DomainException('UC090 frozen commercial amounts are inconsistent.');
        }
        $sourceHash = self::sha256($r['SOURCE_SNAPSHOT_HASH'] ?? null);
        $quoteHash = self::sha256($r['ORIGINAL_QUOTE_HASH'] ?? null);
        $proofHash = self::sha256($r['EVIDENCE_HASH'] ?? null);
        $fingerprint = self::sha256($r['SNAPSHOT_HASH'] ?? null);
        $proofRef = self::privateRef($r['EVIDENCE_REF'] ?? null);
        $payload = [
            'approval_id'=>$approvalId,
            'request_id'=>self::token($r['REQUEST_ID'] ?? null, 120, 8),
            'source_ref'=>$sourceRef,
            'id_insc'=>$idInsc,
            'idpag'=>self::positiveOrNull($r['IDPAG'] ?? null),
            'uuid_payment'=>$uuidPayment,
            'line_ref'=>self::token($r['LINE_REF'] ?? null, 80, 1),
            'rule_ref'=>self::token($r['RULE_REF'] ?? null, 80, 1),
            'rule_version'=>self::token($r['RULE_VERSION'] ?? null, 80, 1),
            'reason_code'=>self::token($r['REASON_CODE'] ?? null, 80, 1),
            'approved_by'=>self::token($r['APPROVED_BY'] ?? null, 100, 8),
            'approved_at'=>$approvedAt->format('Y-m-d H:i:s'),
            'original_quote_hash'=>$quoteHash,
            'evidence_ref'=>$proofRef,
            'evidence_hash'=>$proofHash,
            'source_snapshot_hash'=>$sourceHash,
            'before_net_cents'=>$before,
            'after_net_cents'=>$after,
            'candidate_reduction_cents'=>$reduction,
        ];
        $reconstructed = hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if (!hash_equals($fingerprint, $reconstructed)) {
            throw new \DomainException('UC090 commercial approval immutable fingerprint diverges.');
        }
        return [
            'status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW',
            'approval_id'=>$approvalId,
            'source_ref'=>$sourceRef,
            'request_id'=>$payload['request_id'],
            'id_insc'=>$idInsc,
            'idpag'=>$payload['idpag'],
            'uuid_payment'=>$uuidPayment,
            'line_ref'=>$payload['line_ref'],
            'rule_ref'=>$payload['rule_ref'],
            'approved_at'=>$payload['approved_at'],
            'before_net_cents'=>$before,
            'after_net_cents'=>$after,
            'candidate_reduction_cents'=>$reduction,
            'source_snapshot_hash'=>$sourceHash,
            'snapshot_fingerprint'=>$fingerprint,
            'payer_party_key'=>null,
            'bank_payer_verified'=>false,
            'reconciliation_complete'=>false,
            'available_surplus_cents'=>null,
            'fiscal_effect_authorized'=>false,
            'financial_effect_authorized'=>false,
        ];
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $statement = $db->prepare($sql);
        if (!$statement instanceof \PDOStatement || !$statement->execute($params)) {
            throw new \RuntimeException('UC090 frozen approval source query unavailable.');
        }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 1 || ($rows !== [] && !is_array($rows[0]))) {
            throw new \DomainException('UC090 approval source is ambiguous.');
        }
        return $rows[0] ?? null;
    }

    private static function token(mixed $value, int $max, int $min): string
    {
        if (!is_string($value) || strlen($value) < $min || strlen($value) > $max
            || preg_match('/^[A-Za-z0-9._:-]+$/D', $value) !== 1) {
            throw new \DomainException('UC090 approval identity/rule is invalid.');
        }
        return $value;
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new \DomainException('UC090 invalid payment UUID.');
        }
        return strtolower($value);
    }

    private static function positive(mixed $value): int
    {
        $literal = is_int($value) ? (string)$value : $value;
        if (!is_string($literal) || preg_match('/^[1-9][0-9]{0,15}$/D', $literal) !== 1
            || (strlen($literal) === strlen((string)PHP_INT_MAX) && strcmp($literal, (string)PHP_INT_MAX) > 0)) {
            throw new \DomainException('UC090 invalid frozen enrollment / payment group.');
        }
        return (int)$literal;
    }

    private static function positiveOrNull(mixed $value): ?int
    {
        return $value === null ? null : self::positive($value);
    }

    private static function cents(mixed $value): int
    {
        $literal = is_int($value) ? (string)$value : $value;
        if (!is_string($literal) || preg_match('/^(0|[1-9][0-9]{0,10})$/D', $literal) !== 1
            || strlen($literal) > strlen((string)PHP_INT_MAX)
            || (strlen($literal) === strlen((string)PHP_INT_MAX) && strcmp($literal, (string)PHP_INT_MAX) > 0)
            || strlen($literal) > 11) {
            throw new \DomainException('UC090 invalid bounded exact amount in cents.');
        }
        return (int)$literal;
    }

    private static function dateTime(mixed $value): \DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value) !== 1) {
            throw new \DomainException('UC090 invalid approval timestamp.');
        }
        $time = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));
        if (!$time || $time->format('Y-m-d H:i:s') !== $value) {
            throw new \DomainException('UC090 approval timestamp is not a real UTC instant.');
        }
        return $time;
    }

    private static function sha256(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw new \DomainException('UC090 frozen SHA-256 is missing or invalid.');
        }
        return $value;
    }

    private static function privateRef(mixed $value): string
    {
        if (!is_string($value) || strlen($value) < 8 || strlen($value) > 200
            || preg_match('~^[A-Za-z0-9/_.:-]+$~D', $value) !== 1
            || str_contains($value, '..') || str_contains($value, '://')
            || str_starts_with($value, '/')) {
            throw new \DomainException('UC090 private evidence reference invalid.');
        }
        return $value;
    }
}
