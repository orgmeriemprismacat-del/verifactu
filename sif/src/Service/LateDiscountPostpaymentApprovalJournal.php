<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090: immutable, commercial-only evidence of a discount APPROVED after
 * a confirmed payment. This does NOT modify a bill, payment, credit or price.
 *
 * The callback must be a server-owned, authorization-checked, locked
 * commercial decision reader. Never pass browser/Secretaria form fields
 * directly as its return value. The caller owns the SIF transaction and
 * must roll it back on any exception. No HTTP route is connected here.
 */
final class LateDiscountPostpaymentApprovalJournal
{
    /**
     * @param \Closure(\PDO,string,string,string,int,string):array<string,mixed> $readLockedApproval
     *   The supplier must independently verify actor permissions, eligibility,
     *   stacking, retroactivity, frozen before/after amounts, rule and private
     *   evidence. None of these are inferred from UC-116's prepay projection.
     */
    public function __construct(private \Closure $readLockedApproval) {}

    /**
     * UC090 commercial owner transaction: seal the authorized exact price and
     * private review, then create the grant, fiscal-review coverage and 1:1
     * intake link in the SAME SIF transaction. On any failure the caller must
     * roll back all writes; neither phase is an AEAT or monetary executor.
     *
     * The evidence preparation service must be constructed exclusively from
     * signed authenticated reviewers and independent trusted case sources.
     */
    public function prepareAndRecordFromIntakeWithCoverage(
        \PDO $db,
        LateDiscountPostpaymentEvidencePreparationService $preparation,
        string $intakeRequestId,
        string $approvalId,
        string $approvalRequestId,
        int $idInsc,
        string $uuidPayment
    ): array {
        if (!$db->inTransaction()) {
            throw new \LogicException(
                'UC090 preparation and grant require one caller-owned SIF transaction.'
            );
        }
        $prepared = $preparation->prepare(
            $db, $intakeRequestId, $idInsc, $uuidPayment
        );
        if (($prepared['status'] ?? null) !== 'PRICE_AND_PROOF_FROZEN_PENDING_COMMERCIAL_GRANT'
            || ($prepared['request_id'] ?? null) !== $intakeRequestId
            || ($prepared['fiscal_effect_authorized'] ?? null) !== false
            || ($prepared['financial_effect_authorized'] ?? null) !== false
            || ($prepared['commercial_grant_recorded'] ?? null) !== false
            || !is_string($prepared['price_hash'] ?? null)
            || !is_string($prepared['proof_hash'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $prepared['price_hash']) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $prepared['proof_hash']) !== 1) {
            throw new \DomainException('UC090 prepared price and review are not frozen.');
        }
        $result = $this->recordFromIntakeWithCoverage(
            $db, $intakeRequestId, $approvalId, $approvalRequestId,
            $idInsc, $uuidPayment
        );
        if (($result['status'] ?? null) !== 'PENDING_FISCAL_REVIEW'
            || ($result['intake_binding']['status'] ?? null) !== 'BOUND_PENDING_FISCAL'
            || ($result['fiscal_effect_authorized'] ?? null) !== false
            || ($result['financial_effect_authorized'] ?? null) !== false) {
            throw new \DomainException('UC090 prepared grant or intake link unconfirmed.');
        }
        $result['prepared_evidence'] = [
            'status' => $prepared['status'],
            'price_hash' => $prepared['price_hash'],
            'proof_hash' => $prepared['proof_hash'],
            'reused' => $prepared['reused'] ?? false,
            'commercial_grant_recorded' => true,
            'fiscal_effect_authorized' => false,
            'financial_effect_authorized' => false,
        ];
        return $result;
    }

    /**
     * UC090 pending intake -> independently verified commercial approval.
     * A saved request never becomes an approval by itself. The existing
     * readLockedApproval callback must still authenticate the approver,
     * rule, eligibility, stacking, retroactivity and frozen quote.
     *
     * All mutations (grant, N:M coverage, intake binding) must commit or
     * roll back in one caller-owned SIF transaction.
     */
    public function recordFromIntakeWithCoverage(
        \PDO $db, string $intakeRequestId, string $approvalId,
        string $approvalRequestId, int $idInsc, string $uuidPayment
    ): array {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 intake/grant handoff requires a transaction.');
        }
        // Every intake writer locks the enrollment before CHARGE and request.
        // Preserve that order; the read below never changes the initial case.
        (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())
            ->lockInscription($db, $idInsc);
        $intake = (new LateDiscountPostpaymentRequestEvidenceReader())
            ->inspect($db, $intakeRequestId, $idInsc, $uuidPayment);
        $result = $this->recordWithCoverage(
            $db, $approvalId, $approvalRequestId,
            $intake['source_ref'], $idInsc, $intake['uuid_payment']
        );
        $approved = (new LateDiscountPostpaymentApprovalEvidenceReader())
            ->inspect($db, $approvalId, $intake['source_ref'], $uuidPayment, $idInsc);
        $result['intake_binding'] = (new LateDiscountGrantIntakeLinkJournal())
            ->record($db, $intake, $approved, $result['reused']);
        return $result;
    }

    /**
     * Create the commercial approval and its immutable N:M SIF attachment in
     * one caller-owned transaction. On failure the caller MUST roll back both.
     * A legacy approval without coverage cannot be silently upgraded on retry.
     */
    public function recordWithCoverage(
        \PDO $db, string $approvalId, string $requestId, string $sourceRef,
        int $idInsc, string $uuidPayment
    ): array {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 approval and coverage require a caller-owned SIF transaction.');
        }
        // Reuse the coordination lock used by the canonical enrollment writers.
        // This does not claim atomicity with WEB or with uncoordinated writers.
        (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockInscription($db, $idInsc);
        $result = $this->record($db, $approvalId, $requestId, $sourceRef, $idInsc, $uuidPayment);
        $approval = (new LateDiscountPostpaymentApprovalEvidenceReader())->inspect(
            $db, $approvalId, $sourceRef, $uuidPayment, $idInsc
        );
        $result['sif_coverage'] = (new LateDiscountPostpaymentCoverageJournal())->record(
            $db, $approval, $result['reused']
        );
        return $result;
    }

    /**
     * @return array{approval_id:string,source_ref:string,status:string,candidate_reduction_cents:int,reused:bool,fiscal_effect_authorized:bool,financial_effect_authorized:bool}
     */
    public function record(
        \PDO $db, string $approvalId, string $requestId, string $sourceRef,
        int $idInsc, string $uuidPayment
    ): array {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 postpayment approval requires a caller-owned SIF transaction.');
        }
        self::token($approvalId, 100, 'approval');
        self::token($requestId, 120, 'request');
        self::token($sourceRef, 120, 'source');
        if ($idInsc < 1) {
            throw new \InvalidArgumentException('UC090 requires a positive enrollment ID.');
        }
        $uuidPayment = self::uuid($uuidPayment);
        $charge = $this->one($db,
            'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT, IDPAG, DATA_MOVIMENT '
            . 'FROM payment_transaction WHERE UUID_PAYMENT = ? LIMIT 2 FOR UPDATE',
            [$uuidPayment]);
        if ($charge === null || self::uuid($charge['UUID_PAYMENT'] ?? null) !== $uuidPayment
            || ($charge['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($charge['ESTAT'] ?? null) !== 'CONFIRMED') {
            throw new \DomainException('UC090 postpayment approval requires a confirmed original CHARGE.');
        }

        $decision = ($this->readLockedApproval)(
            $db, $approvalId, $requestId, $sourceRef, $idInsc, $uuidPayment
        );
        if (!is_array($decision) || ($decision['approval_id'] ?? null) !== $approvalId
            || ($decision['request_id'] ?? null) !== $requestId
            || ($decision['source_ref'] ?? null) !== $sourceRef
            || ($decision['id_insc'] ?? null) !== $idInsc
            || ($decision['uuid_payment'] ?? null) !== $uuidPayment
            || ($decision['approval_stage'] ?? null) !== 'AFTER_CONFIRMED_CHARGE'
            || ($decision['commercial_permission_verified'] ?? null) !== true
            || ($decision['eligibility_verified'] ?? null) !== true
            || ($decision['retroactivity_verified'] ?? null) !== true
            || ($decision['stacking_verified'] ?? null) !== true) {
            throw new \DomainException('UC090 requires a verified postpayment commercial decision.');
        }
        // An absent IDPAG on a separately registered manual charge is valid;
        // never invent one or use a fiscal recipient as the payer.
        if (!array_key_exists('idpag', $decision)) {
            throw new \DomainException('UC090 decision must explicitly bind the payment IDPAG.');
        }
        $decisionIdpag = self::positiveOrNull($decision['idpag']);
        $chargeIdpag = self::positiveOrNull($charge['IDPAG'] ?? null);
        if ($decisionIdpag !== $chargeIdpag) {
            throw new \DomainException('UC090 commercial approval belongs to another payment group.');
        }
        $approvedAt = self::utcDateTime($decision['approved_at'] ?? null);
        $chargedAt = self::utcDateTime($charge['DATA_MOVIMENT'] ?? null);
        if ($approvedAt <= $chargedAt) {
            throw new \DomainException('UC090 approval must be later than the confirmed charge.');
        }
        $before = self::cents($decision['before_net_cents'] ?? null);
        $after = self::cents($decision['after_net_cents'] ?? null);
        if ($after >= $before) {
            throw new \DomainException('UC090 discount must lower the frozen commercial amount.');
        }
        $lineRef = self::shortToken($decision['line_ref'] ?? null, 80, 'line');
        $ruleRef = self::shortToken($decision['rule_ref'] ?? null, 80, 'rule');
        $ruleVersion = self::shortToken($decision['rule_version'] ?? null, 80, 'rule version');
        $reasonCode = self::shortToken($decision['reason_code'] ?? null, 80, 'reason code');
        $approver = self::tokenValue($decision['approved_by'] ?? null, 100, 'approver');
        $quoteHash = self::sha256($decision['original_quote_hash'] ?? null);
        $proofRef = self::privateRef($decision['evidence_ref'] ?? null);
        $proofHash = self::sha256($decision['evidence_hash'] ?? null);
        $sourceHash = self::sha256($decision['source_snapshot_hash'] ?? null);
        $reduction = $before - $after;

        $payload = [
            'approval_id' => $approvalId, 'request_id' => $requestId,
            'source_ref' => $sourceRef, 'id_insc' => $idInsc,
            'idpag' => $decisionIdpag, 'uuid_payment' => $uuidPayment,
            'line_ref' => $lineRef, 'rule_ref' => $ruleRef,
            'rule_version' => $ruleVersion, 'reason_code' => $reasonCode,
            'approved_by' => $approver,
            'approved_at' => $approvedAt->format('Y-m-d H:i:s'),
            'original_quote_hash' => $quoteHash,
            'evidence_ref' => $proofRef, 'evidence_hash' => $proofHash,
            'source_snapshot_hash' => $sourceHash,
            'before_net_cents' => $before, 'after_net_cents' => $after,
            'candidate_reduction_cents' => $reduction,
        ];
        $fingerprint = hash('sha256', json_encode($payload,
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $existing = $this->one($db,
            'SELECT APPROVAL_ID, SOURCE_REF, REQUEST_ID, SNAPSHOT_HASH, STATUS '
            . 'FROM uc090_postpayment_commercial_approval WHERE APPROVAL_ID = ? LIMIT 2 FOR UPDATE',
            [$approvalId]);
        if ($existing !== null) {
            if (($existing['SOURCE_REF'] ?? null) !== $sourceRef
                || ($existing['REQUEST_ID'] ?? null) !== $requestId
                || !is_string($existing['SNAPSHOT_HASH'] ?? null)
                || !hash_equals($existing['SNAPSHOT_HASH'], $fingerprint)
                || ($existing['STATUS'] ?? null) !== 'PENDING_FISCAL_REVIEW') {
                throw new \DomainException('UC090 commercial approval replay conflicts with its frozen source.');
            }
            return self::result($approvalId, $sourceRef, $reduction, true);
        }
        // This check is informational under the transaction. DB UNIQUE keys
        // also prevent concurrent requests from claiming one source/request.
        $collision = $this->one($db,
            'SELECT APPROVAL_ID FROM uc090_postpayment_commercial_approval '
            . 'WHERE SOURCE_REF = ? OR REQUEST_ID = ? LIMIT 2 FOR UPDATE',
            [$sourceRef, $requestId]);
        if ($collision !== null) {
            throw new \DomainException('UC090 approval source or request is already claimed.');
        }
        $stmt = $db->prepare('INSERT INTO uc090_postpayment_commercial_approval '
            . '(APPROVAL_ID,REQUEST_ID,SOURCE_REF,ID_INSC,IDPAG,UUID_PAYMENT,LINE_REF,'
            . 'RULE_REF,RULE_VERSION,REASON_CODE,APPROVED_BY,APPROVED_AT,ORIGINAL_QUOTE_HASH,'
            . 'EVIDENCE_REF,EVIDENCE_HASH,SOURCE_SNAPSHOT_HASH,BEFORE_NET_CENTS,AFTER_NET_CENTS,'
            . "CANDIDATE_REDUCTION_CENTS,SNAPSHOT_HASH,STATUS) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'PENDING_FISCAL_REVIEW')");
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([
            $approvalId, $requestId, $sourceRef, $idInsc, $decisionIdpag, $uuidPayment,
            $lineRef, $ruleRef, $ruleVersion, $reasonCode, $approver,
            $approvedAt->format('Y-m-d H:i:s'), $quoteHash, $proofRef, $proofHash,
            $sourceHash, $before, $after, $reduction, $fingerprint,
        ])) {
            throw new \RuntimeException('UC090 commercial approval insert failed.');
        }
        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('UC090 approval insert was not persisted.');
        }
        return self::result($approvalId, $sourceRef, $reduction, false);
    }

    private static function result(string $id, string $source, int $amount, bool $reused): array
    {
        return [
            'approval_id' => $id, 'source_ref' => $source,
            'status' => 'PENDING_FISCAL_REVIEW',
            'candidate_reduction_cents' => $amount,
            'reused' => $reused,
            'fiscal_effect_authorized' => false,
            'financial_effect_authorized' => false,
        ];
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw new \RuntimeException('UC090 locked approval evidence read failed.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 1 || ($rows !== [] && !is_array($rows[0]))) {
            throw new \DomainException('UC090 ambiguous commercial approval evidence.');
        }
        return $rows[0] ?? null;
    }

    private static function positiveOrNull(mixed $value): ?int
    {
        if ($value === null) return null;
        $v = is_int($value) ? (string)$value : $value;
        if (!is_string($v) || preg_match('/^[1-9][0-9]{0,15}$/D', $v) !== 1
            || (strlen($v) === strlen((string)PHP_INT_MAX) && strcmp($v, (string)PHP_INT_MAX) > 0)) {
            throw new \DomainException('UC090 invalid payment group ID.');
        }
        return (int)$v;
    }

    private static function cents(mixed $value): int
    {
        if (!is_int($value) || $value < 0 || $value > 99999999999) {
            throw new \DomainException('UC090 commercial cents must be an exact bounded integer.');
        }
        return $value;
    }

    private static function utcDateTime(mixed $raw): \DateTimeImmutable
    {
        if (!is_string($raw) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $raw) !== 1) {
            throw new \DomainException('UC090 requires a frozen UTC timestamp.');
        }
        $t = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, new \DateTimeZone('UTC'));
        if (!$t || $t->format('Y-m-d H:i:s') !== $raw) {
            throw new \DomainException('UC090 invalid frozen UTC timestamp.');
        }
        return $t;
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new \DomainException('UC090 invalid payment UUID.');
        }
        return strtolower($value);
    }

    private static function tokenValue(mixed $value, int $max, string $name): string
    {
        if (!is_string($value)) {
            throw new \DomainException('UC090 invalid ' . $name . '.');
        }
        self::token($value, $max, $name);
        return $value;
    }

    private static function shortToken(mixed $value, int $max, string $name): string
    {
        if (!is_string($value) || strlen($value) < 1 || strlen($value) > $max
            || preg_match('/^[A-Za-z0-9._:-]+$/D', $value) !== 1) {
            throw new \DomainException('UC090 invalid ' . $name . '.');
        }
        return $value;
    }

    private static function token(string $value, int $max, string $name): void
    {
        if (strlen($value) < 8 || strlen($value) > $max
            || preg_match('/^[A-Za-z0-9._:-]+$/D', $value) !== 1) {
            throw new \InvalidArgumentException('UC090 invalid ' . $name . ' token.');
        }
    }

    private static function sha256(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw new \DomainException('UC090 evidence requires a SHA-256 digest.');
        }
        return $value;
    }

    private static function privateRef(mixed $value): string
    {
        if (!is_string($value) || strlen($value) < 8 || strlen($value) > 200
            || preg_match('~^[A-Za-z0-9/_.:-]+$~D', $value) !== 1
            || str_contains($value, '..') || str_contains($value, '://')
            || str_starts_with($value, '/')) {
            throw new \DomainException('UC090 private commercial approval evidence ref is invalid.');
        }
        return $value;
    }
}
