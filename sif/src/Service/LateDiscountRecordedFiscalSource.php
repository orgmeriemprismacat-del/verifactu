<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * Concrete SIF source for UC090 -> UC074 -> UC005, not a browser attestation.
 * Resolves the recorded intake, live case ACL, immutable commercial grant,
 * invoice scope and an actual human UC074 approval. Does not issue or pay.
 */
final class LateDiscountRecordedFiscalSource
{
    public function __construct(
        private \PDO $db,
        private array $actor,
        private array $allowedRoles,
        private string $intakeRequestId,
        private string $decisionEventUuid,
        private array $correction,
        private FiscalCorrectionDecisionResolver $decisions,
        private string $environment,
        private ?LateDiscountPayerAuthority $externalPayerAuthority = null
    ) {
        self::uuid($intakeRequestId);
        self::uuid($decisionEventUuid);
        if ($environment === '' || !is_string($actor['actor_id'] ?? null)
            || !is_array($actor['roles'] ?? null) || $correction === []) {
            throw new \InvalidArgumentException('UC090 fiscal source context missing.');
        }
    }

    /** Callable accepted by the existing handoff, with exclusively SIF-owned readers. */
    public function __invoke(string $approvalId, string $invoiceUuid): array
    {
        return $this->locked($approvalId, $invoiceUuid, true);
    }

    /** Historical ACK recovery must not require an original still marked ISSUED. */
    public function historical(string $approvalId, string $invoiceUuid): array
    {
        return $this->locked($approvalId, $invoiceUuid, false);
    }

    /** Internal settlement reader: retain ACL, enrollment and fiscal locks until caller commit. */
    public function historicalInTransaction(string $approvalId, string $invoiceUuid): array
    {
        return $this->locked($approvalId, $invoiceUuid, false, true);
    }

    private function locked(string $approvalId, string $invoiceUuid, bool $current, bool $borrowed = false): array
    {
        $invoiceUuid = self::uuid($invoiceUuid);
        if (preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $approvalId) !== 1) {
            throw new \InvalidArgumentException('UC090 fiscal grant ID invalid.');
        }
        if ($this->db->inTransaction() !== $borrowed) {
            throw new \LogicException('UC090 fiscal source transaction ownership mismatch.');
        }
        // Locate only. Authoritative data is read again after the flow mutex.
        $located = $this->one('SELECT REQUEST_ID,ID_INSC,UUID_PAYMENT FROM uc090_postpayment_request '
            . 'WHERE REQUEST_ID=? LIMIT 2', [$this->intakeRequestId]);
        if (($located['REQUEST_ID'] ?? null) !== $this->intakeRequestId
            || preg_match('/^[1-9][0-9]{0,11}$/D', (string)($located['ID_INSC'] ?? '')) !== 1) {
            throw new \DomainException('UC090 fiscal case scope missing.');
        }
        $id = (int)$located['ID_INSC'];
        $payment = self::uuid($located['UUID_PAYMENT'] ?? null);
        try {
            if (!$borrowed && ($this->db->beginTransaction() !== true || !$this->db->inTransaction())) {
                throw new \RuntimeException('UC090 fiscal source transaction not started.');
            }
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db, $id);
            $intake = (new LateDiscountPostpaymentRequestEvidenceReader())
                ->inspect($this->db, $this->intakeRequestId, $id, $payment);
            if ($this->externalPayerAuthority !== null) {
                if ($current) throw new \DomainException('UC090 external payer cannot request a fiscal change.');
                $this->externalPayerAuthority->assertCase($this->db, $approvalId, $intake);
            } elseif ((new LateDiscountPostpaymentCaseAccess($this->allowedRoles))->allowed(
                $this->db, $this->actor['actor_id'], $this->actor['roles'], $intake
            ) !== true) {
                throw new \DomainException('UC090 fiscal case permission was not verified.');
            }
            $reader = new LateDiscountPostpaymentApprovalEvidenceReader();
            $grant = $current
                ? $reader->inspectWithIntakeCoverage($this->db, $this->intakeRequestId,
                    $approvalId, $intake['source_ref'], $payment, $id)
                : $reader->inspect($this->db, $approvalId, $intake['source_ref'], $payment, $id);
            $link = $current ? ($grant['intake_binding'] ?? [])
                : (new LateDiscountGrantIntakeLinkJournal())->inspect($this->db, $intake, $grant);
            if (($grant['status'] ?? null) !== 'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
                || ($link['status'] ?? null) !== 'BOUND_PENDING_FISCAL'
                || ($grant['source_snapshot_hash'] ?? null) !== ($intake['source_fingerprint'] ?? null)
                || !self::hash($grant['snapshot_fingerprint'] ?? null)
                || !is_int($grant['candidate_reduction_cents'] ?? null)
                || $grant['candidate_reduction_cents'] <= 0
                || !is_int($grant['before_net_cents'] ?? null)
                || !is_int($grant['after_net_cents'] ?? null)
                || $grant['after_net_cents'] < 0
                || $grant['before_net_cents'] - $grant['after_net_cents'] !== $grant['candidate_reduction_cents']) {
                throw new \DomainException('UC090 fiscal source is not a complete immutable commercial grant.');
            }
            if ($current && (($grant['sif_coverage']['status'] ?? null) !== 'SIF_COVERAGE_RECORDED_REVIEW'
                || ($grant['sif_coverage']['approval_id'] ?? null) !== $approvalId
                || ($grant['sif_coverage']['current_matches_recorded'] ?? null) !== true)) {
                throw new \DomainException('UC090 frozen fiscal/fund coverage changed; re-review before correction.');
            }
            $funds = $intake['snapshot']['funds'] ?? null;
            if (!is_array($funds) || $funds === []) {
                throw new \DomainException('UC090 fiscal original not linked to intake.');
            }
            $line = null;
            foreach ($funds as $fund) {
                if (!is_array($fund) || self::uuid($fund['uuid_factura'] ?? null) !== $invoiceUuid
                    || !is_int($fund['invoice_line_id'] ?? null) || $fund['invoice_line_id'] < 1
                    || ($line !== null && $line !== $fund['invoice_line_id'])) {
                    throw new \DomainException('UC090 fiscal multi-invoice/line scope requires a separate approved plan.');
                }
                $line = $fund['invoice_line_id'];
            }
            if (($grant['line_ref'] ?? null) !== 'UC090.LINIA.' . $line) {
                throw new \DomainException('UC090 grant concerns another fiscal line.');
            }
            if ($current) {
                $quote = (new LateDiscountPostpaymentOriginalInvoiceQuoteReader())->inspect($this->db, $intake);
                if (($quote['invoice_uuid'] ?? null) !== $invoiceUuid
                    || ($quote['line_ref'] ?? null) !== $grant['line_ref']
                    || ($quote['before_net_cents'] ?? null) !== $grant['before_net_cents']) {
                    throw new \DomainException('UC090 original F1 price changed.');
                }
            }
            // A first instalment F1 is not the full commercial course price.
            // Require the actual immutable operation-line materialisation;
            // neither current WEB price nor invoice TOTAL alone establishes it.
            $operation = $this->one('SELECT o.UUID_OPERATION,o.SOURCE_TYPE,o.SOURCE_ID,o.CURRENCY,'
                . 'o.NET_AMOUNT,o.PRICE_SNAPSHOT_JSON '
                . 'FROM operation_line_invoice_link l '
                . 'JOIN commercial_operation_line cl ON cl.UUID_LINE=l.UUID_LINE '
                . 'JOIN commercial_operation o ON o.UUID_OPERATION=cl.UUID_OPERATION '
                . "WHERE l.FACTURA_LINE_ID=? AND l.LINK_TYPE='MATERIALISED_AS' LIMIT 2 FOR UPDATE", [$line]);
            $idpag = $intake['idpag'] ?? null;
            $receipt = $intake['frozen_payment_cents'] ?? null;
            if (!is_int($idpag) || $idpag < 1 || !is_int($receipt) || $receipt < 1
                || !is_string($operation['NET_AMOUNT'] ?? null)
                || preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $operation['NET_AMOUNT']) !== 1) {
                throw new \DomainException('UC090 full commercial course price is not verified.');
            }
            $scope = (new CourseCommercialReceiptScope())->resolve($operation, $id, $idpag,
                intdiv($receipt, 100) . '.' . str_pad((string)($receipt % 100), 2, '0', STR_PAD_LEFT));
            $full = $scope['contract_total'] ?? null;
            if (!is_string($full) || preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $full, $parts) !== 1
                || (int)$parts[1] * 100 + (int)$parts[2] !== $grant['before_net_cents']) {
                throw new \DomainException('UC090 partial invoice must not replace full course price; a fraction-aware plan is required.');
            }
            // A business discount or a supplied classification array is not
            // a fiscal approval. Require the canonical persisted human event.
            $event = $this->one('SELECT UUID_EVENT,ACTION,RESULT,RESOURCE_TYPE,RESOURCE_ID,'
                . 'SOURCE_ENVIRONMENT,ACTOR_TYPE,ACTOR_ID,ACTOR_ROLE,CHANGESET_JSON '
                . 'FROM sif_audit_event WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE', [$this->decisionEventUuid]);
            $change = self::json($event['CHANGESET_JSON'] ?? null);
            $evidence = $change['approval_evidence'] ?? null;
            if (($event['UUID_EVENT'] ?? null) !== $this->decisionEventUuid
                || ($event['ACTION'] ?? null) !== 'FISCAL_CORRECTION_CLASSIFIED'
                || ($event['RESULT'] ?? null) !== 'SUCCEEDED'
                || ($event['RESOURCE_TYPE'] ?? null) !== 'FACTURA'
                || ($event['RESOURCE_ID'] ?? null) !== $invoiceUuid
                || strtoupper((string)($event['SOURCE_ENVIRONMENT'] ?? '')) !== strtoupper($this->environment)
                || ($event['ACTOR_TYPE'] ?? null) !== 'INTERNAL_USER'
                || !is_string($event['ACTOR_ID'] ?? null) || trim($event['ACTOR_ID']) === ''
                || !is_string($event['ACTOR_ROLE'] ?? null) || trim($event['ACTOR_ROLE']) === ''
                || !is_array($evidence)
                || !is_string($evidence['legal_basis'] ?? null) || strlen(trim($evidence['legal_basis'])) < 12
                || !is_string($evidence['business_facts'] ?? null) || strlen(trim($evidence['business_facts'])) < 12
                || !self::hash($change['source_fingerprint'] ?? null)
                || !self::hash($change['correction_fingerprint'] ?? null)
                || !hash_equals($change['correction_fingerprint'],
                    (new RectificationDecisionFingerprint())->calculate($this->correction))) {
                throw new \DomainException('UC090 requires the recorded human UC074 approval for this correction.');
            }
            // Strict resolver verifies policy version, environment, original
            // ALTA/hash, correction fingerprint, fiscal compatibility and reason.
            $classification = $current
                ? $this->decisions->resolve($this->db, $this->decisionEventUuid, $invoiceUuid, $this->correction)
                : ($change['classification'] ?? []);
            if (!is_array($classification)) {
                throw new \DomainException('UC090 recorded classification missing.');
            }
            if ($current && (($classification['source_fingerprint'] ?? null) !== $change['source_fingerprint']
                || ($classification['correction_fingerprint'] ?? null) !== $change['correction_fingerprint']
                || ($classification['decision_event_uuid'] ?? null) !== $this->decisionEventUuid)) {
                throw new \DomainException('UC090 strict fiscal resolver lost its approved source.');
            }
            $result = [
                'status'=>$current ? 'HUMAN_FISCAL_CLASSIFICATION_APPROVED' : 'HISTORICAL_FISCAL_BINDING_ONLY',
                'case_id'=>$approvalId, 'intake_request_id'=>$this->intakeRequestId,
                'invoice_uuid'=>$invoiceUuid, 'commercial_grant_status'=>$grant['status'],
                'approved_reduction_cents'=>$grant['candidate_reduction_cents'],
                'before_net_cents'=>$grant['before_net_cents'], 'after_net_cents'=>$grant['after_net_cents'],
                'grant_fingerprint'=>$grant['snapshot_fingerprint'],
                'fiscal_approval_fingerprint'=>hash('sha256', $this->decisionEventUuid . '|'
                    . $change['source_fingerprint'] . '|' . $change['correction_fingerprint']),
                'human_fiscal_approval_verified'=>true, 'fiscal_effect_authorized'=>$current,
                'financial_effect_authorized'=>false, 'correction'=>$this->correction,
                'classification'=>$classification, 'decision_event_uuid'=>$this->decisionEventUuid,
                'source_environment'=>strtoupper($this->environment),
            ];
            if ($borrowed) {
                // Internal evidence only. Never forward these private objects to HTTP.
                $result['locked_intake'] = $intake;
                $result['locked_grant'] = $grant;
            }
            if (!$borrowed && ($this->db->commit() !== true || $this->db->inTransaction())) {
                throw new \RuntimeException('UC090 fiscal source commit ACK unknown; do not execute.');
            }
            return $result;
        } catch (\Throwable $error) {
            if (!$borrowed && $this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function one(string $sql, array $args): array
    {
        $stmt = $this->db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($args)) {
            throw new \RuntimeException('UC090 fiscal source query unavailable.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
            throw new \DomainException('UC090 fiscal source missing or ambiguous.');
        }
        return $rows[0];
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $value) !== 1) {
            throw new \InvalidArgumentException('UC090 fiscal identifier must be a canonical lowercase UUID.');
        }
        return $value;
    }

    private static function hash(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }

    private static function json(mixed $value): array
    {
        if (!is_string($value) || strlen($value) > 65536) {
            throw new \DomainException('UC090 fiscal evidence JSON unavailable.');
        }
        $result = json_decode($value, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($result) || array_is_list($result)) {
            throw new \DomainException('UC090 fiscal evidence must be an object.');
        }
        return $result;
    }
}
