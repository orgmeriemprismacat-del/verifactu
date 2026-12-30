<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use Closure;
use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;

/** UC-028 registers a settled external return. It never instructs a bank or changes fiscal records. */
final class RefundRegistrationWorkflow
{
    private Closure $readEvidence;
    private Closure $queueNotice;
    private PaymentRepository $payments;
    private PaymentService $paymentService;
    private RefundRegistrationJournal $journal;
    private RefundRegistrationSourceResolver $sources;

    public function __construct(private PDO $db, private array $config, ?Closure $readEvidence = null, ?Closure $queueNotice = null,
        private ?RefundRegistrationBaselineProvider $projectionBaseline = null)
    {
        $this->readEvidence = $readEvidence ?? fn (string $id): array => (new RefundRegistrationEvidenceSource($this->config))->load($id);
        $this->queueNotice = $queueNotice ?? fn (PDO $db, array $case, array $context): array => (new RefundRegistrationNotificationService($this->config))->queue($db, $case, $context);
        $this->payments = new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator());
        $this->paymentService = new PaymentService(new TransactionRunner($db), new PaymentPayloadValidator(), $this->payments);
        $this->journal = new RefundRegistrationJournal();
        $this->sources = new RefundRegistrationSourceResolver();
    }

    /** Internal #2182 attestation: the verifier must share the projector's owning SIF transaction. */
    public function usesTransitionalProjectionConnection(PDO $db): bool
    {
        return $this->db === $db
            && $db->inTransaction()
            && $db->getAttribute(PDO::ATTR_ERRMODE) === PDO::ERRMODE_EXCEPTION
            && ($this->config['refund_registration']['transitional_only'] ?? null) === true;
    }

    /** Internal read boundary for the private sender; no new browser action or financial mutation. */
    public function verifyCompletedResult(array $case): array
    {
        if (!$this->db->inTransaction()) throw new \LogicException('Completed refund verification requires a transaction');
        if (($case['state'] ?? null) !== 'COMPLETED') throw SifException::conflict('Only a completed financial refund can be verified');
        return $this->verifyResult($case);
    }


    /**
     * Internal read-only handoff for a future transitional WEB projector.
     * Caller must prove the #2178 settlement binding and durable projection
     * idempotency before applying any delta. Not an HTTP action or a writer.
     */
    public function verifiedTransitionalProjectionPlan(string $caseId): array
    {
        if (!$this->db->inTransaction()) {
            throw new \LogicException('Refund projection verification requires a transaction');
        }
        if (($this->config['refund_registration']['transitional_only'] ?? false) !== true) {
            throw SifException::forbidden('Transitional refund projection is disabled');
        }
        if (!preg_match('/^[a-f0-9]{64}$/D', $caseId)) {
            throw SifException::validation('Invalid refund registration identifier');
        }
        $case = $this->journal->load($this->db, $caseId);
        if ($case === null || ($case['state'] ?? null) !== 'COMPLETED') {
            throw SifException::conflict('Refund projection requires a completed registration');
        }
        $evidence = $case['evidence'];
        $this->assertEvidence($case, $evidence);
        RefundRegistrationTransitionalScope::assertPlan($evidence, $this->sources->receiptPlan($evidence));
        $uuid = $case['result']['uuid_payment'];
        $payment = $this->verifyPayment($evidence, $uuid, true);
        $effects = $this->sources->verifyRecorded($this->db, RefundRegistrationSourceResolver::subset($evidence,false), $uuid, $caseId);
        Uc004MultilinePendingRefund::verifyMixed($this->db,$evidence,$uuid,$case['mixed_entity_proof']??[]);
        Fac044SpecialistReceipt::verify($this->db,$evidence,$uuid,$case['specialist_proof']??[]);
        $this->assertCommittedReservation($case, $effects);
        if ($effects['credit_consumptions'] !== [] || count($effects['provenance']) !== count($effects['funds'])) {
            throw SifException::conflict('Refund projection requires complete non-credit provenance');
        }
        $lineage=[];
        foreach($effects['provenance'] as $proof){
            $identity=null;
            foreach($effects['funds'] as $fund){
                if(!isset($proof['provenance'][$fund['UUID_MOVEMENT']]))continue;
                if($identity!==null)throw SifException::conflict('Refund projection lineage maps to multiple exits');
                $identity=$fund['UUID_FACTURA'].'|'.$fund['ID_INSC_ORIGEN'];
            }
            if($identity===null||isset($lineage[$identity]))throw SifException::conflict('Refund projection lineage identity missing');
            $lineage[$identity]=['lineage'=>$proof];
        }
        RefundRegistrationTransitionalScope::assertSources(['lineage'=>$lineage],$evidence);
        $byEnrollment = []; $seen = []; $total = 0;
        foreach ($effects['funds'] as $row) {
            $id = (int) $row['ID_INSC_ORIGEN'];
            $movement = $row['UUID_MOVEMENT'];
            $cents = RefundRegistrationSourceResolver::cents($row['IMPORT']);
            if ($id < 1 || $cents < 1 || !is_string($movement) || $movement === '' || isset($seen[$movement])
                || $row['UUID_PAYMENT'] !== $uuid || $row['MOVEMENT_TYPE'] !== 'REFUND_EXIT'
                || ($row['UUID_CREDIT'] ?? null) !== null || $row['CURRENCY'] !== 'EUR') {
                throw SifException::conflict('Refund projection contains an invalid or repeated movement');
            }
            $seen[$movement] = true;
            $byEnrollment[$id] ??= ['enrollment_id' => $id, 'refund_cents' => 0, 'movement_uuids' => []];
            $byEnrollment[$id]['refund_cents'] += $cents;
            $byEnrollment[$id]['movement_uuids'][] = $movement;
            $total += $cents;
        }
        if ($total < 1 || $total !== RefundRegistrationSourceResolver::memberCents($evidence)) {
            throw SifException::conflict('Refund projection does not cover the confirmed payment');
        }
        ksort($byEnrollment, SORT_NUMERIC);
        foreach ($byEnrollment as &$entry) {
            sort($entry['movement_uuids'], SORT_STRING);
        }
        unset($entry);
        return ['case_id' => $caseId, 'uuid_payment' => $uuid, 'currency' => 'EUR',
            'refund_cents' => $total, 'enrollments' => array_values($byEnrollment)];
    }


    /**
     * Strict handoff for #1986's WEB projector, separate from the pre-link
     * verifiedTransitionalProjectionPlan consumed by #2181's reconciliation.
     * A confirmed REFUND alone never authorizes a WEB debit.
     */
    public function verifiedSettledTransitionalProjectionPlan(string $caseId): array
    {
        $plan = $this->verifiedTransitionalProjectionPlan($caseId);
        $case = $this->journal->load($this->db, $caseId);
        $proofs=RefundRegistrationReservationScope::proofs($case);
        $settlements=RefundRegistrationSql::rows($this->db,'SELECT s.case_id,s.uuid_payment,s.cents,s.version,e.action_name
            FROM pending_refund_settlement s JOIN pending_refund_event e ON e.case_id=s.case_id AND e.version=s.version
            WHERE s.registration_id=? ORDER BY s.case_id FOR UPDATE',[$caseId]);
        if(isset($case['reservation_proof']['cases']))RefundRegistrationReservationScope::assertReceiptIdentity($this->db,$caseId,$plan['uuid_payment']);
        RefundRegistrationReservationScope::assertSettlements($settlements,$proofs,$plan['uuid_payment']);
        return $plan+['pending_case_id'=>$case['reservation_proof']['case_id']];
    }

    /** Internal read-only proof for FAC044 and the shared projection fence,
     * including the interval before settlement or a durable projection intent.
     * Caller holds shared FLOW locks; no recovery writes and no HTTP action.
     */
    public function verifiedTransitionalSettlementHandoff(string $caseId,?string $pendingCase=null): array
    {
        $plan = $this->verifiedTransitionalProjectionPlan($caseId);
        $case = $this->journal->load($this->db, $caseId);
        $baseline = $this->projectionBaselineFromCase($case, $plan);
        $reservation=RefundRegistrationReservationScope::proof($case,$pendingCase??$case['reservation_proof']['case_id']);
        if(isset($case['reservation_proof']['cases'])){
            // Child settlement only: the canonical projector still sees the
            // complete physical effect. A movement may finance several child
            // slices, so do not claim independent movement identity here.
            $plan['enrollments']=[];
            foreach($reservation['selection'] as $id=>$lots)$plan['enrollments'][]=['enrollment_id'=>$id,'refund_cents'=>array_sum($lots)];
            $plan['refund_cents']=$reservation['cents'];
            $baseline=array_intersect_key($baseline,$reservation['selection']);
        }
        return [
            'plan' => $plan,
            'pending_case_id' => $reservation['case_id'],
            'reservation_version' => $reservation['version'],
            'reserved_selection' => $reservation['selection'],
            'baseline' => $baseline,
        ];
    }

    /** Read only the original, committed pre-return proof. Caller must hold
     * the shared enrollment locks. Old records without it require REVIEW.
     */
    public function verifiedSettledTransitionalProjectionBaseline(string $caseId): array
    {
        $proof = $this->verifiedSettledTransitionalProjectionPlan($caseId);
        $case = $this->journal->load($this->db, $caseId);
        return $this->projectionBaselineFromCase($case, $proof);
    }

    public function verifiedUnlinkedTransitionalProjectionBaseline(string $caseId):array
    {
        $plan=$this->verifiedTransitionalProjectionPlan($caseId);
        return $this->projectionBaselineFromCase($this->journal->load($this->db,$caseId),$plan);
    }

    private function projectionBaselineFromCase(array $case, array $proof): array
    {
        if (!isset($case['reservation_proof'])) {
            throw SifException::conflict('Refund lacks durable reserved-lot proof; review without projecting');
        }
        $stored = $case['projection_baseline'] ?? null;
        if (!is_array($stored)) {
            throw SifException::conflict('Refund lacks durable pre-return WEB baseline; review without projecting');
        }
        $plan = $this->sources->plan(RefundRegistrationSourceResolver::subset($case['evidence'],false));
        $rows = RefundRegistrationProjectionBaseline::normalize($stored, $plan['parts']);
        if(array_filter($rows,static fn(array $r):bool=>isset($r['shared_family'])))RefundRegistrationSharedFamily::assertStored($this->db,$plan['parts'],$rows);
        $expected = [];
        foreach ($plan['parts'] as $part) {
            $id = $part['source_enrollment_id'];
            $expected[$id] = ($expected[$id] ?? 0) + RefundRegistrationSourceResolver::cents($part['amount']);
        }
        $actual = [];
        foreach ($proof['enrollments'] as $entry) $actual[$entry['enrollment_id']] = $entry['refund_cents'];
        ksort($expected, SORT_NUMERIC); ksort($actual, SORT_NUMERIC);
        if ($expected !== $actual || array_sum($expected) !== $proof['refund_cents']) {
            throw SifException::conflict('Refund baseline no longer matches the committed movement scope');
        }
        return $rows;
    }

    /** Candidate handoff to #1986, after FAC044 commits its exact settlement.
     * Never commits or writes WEB. The shared projector owns intent and ACK.
     * Caller must keep the all-channel fence across the registration/link gap.
     */
    public function prepareSettledTransitionalProjection(string $caseId, array $audit): array
    {
        if (!$this->db->inTransaction()) throw new \LogicException('Projection preparation requires owning SIF transaction');
        if (($this->config['refund_registration']['transitional_only'] ?? false) !== true) {
            throw SifException::forbidden('Transitional refund projection is disabled');
        }
        // Reject an incompatible owning connection before journal reads or FLOW locks.
        if (!$this->usesTransitionalProjectionConnection($this->db)) {
            throw new \LogicException('Projection preparation requires owning transitional SIF transaction in exception mode');
        }
        if (!class_exists(TransitionalEnrollmentPaymentProjection::class)) {
            throw SifException::unavailable('Missing shared refund projection dependency');
        }
        if (!preg_match('/^[a-f0-9]{64}$/D', $caseId)) throw SifException::validation('Invalid refund registration identifier');
        // Discover the immutable scope without locking the journal ahead of FLOW.
        $case = $this->journal->load($this->db, $caseId, false);
        if ($case === null || $case['state'] !== 'COMPLETED'
            || ($audit['source_environment'] ?? null) !== $case['environment']
            || !is_array($case['projection_baseline'] ?? null)) {
            throw SifException::conflict('Refund projection requires original committed baseline and audit environment');
        }
        $scope = RefundRegistrationProjectionBaseline::normalize($case['projection_baseline'], $this->sources->plan(RefundRegistrationSourceResolver::subset($case['evidence'],false))['parts']);
        SensitiveDiscountPaymentFence::lockAndAssertIds($this->db, array_keys($scope));
        $baseline = $this->verifiedSettledTransitionalProjectionBaseline($caseId);
        if ($scope !== $baseline) throw SifException::conflict('Refund projection baseline changed');
        return (new TransitionalEnrollmentPaymentProjection())->prepareRefund($this->db, $this, $caseId, $baseline, $audit);
    }

    public function run(array $actor, array $raw, string $channel = 'INTRANET'): array
    {
        if ($this->db->inTransaction()) throw new \LogicException('Refund registration owns its transaction');
        if (!in_array($channel, ['INTRANET', 'CLI'], true)) throw SifException::forbidden('Unsupported refund registration channel');
        // Filter role types before the existing context factory; never cast attacker-supplied objects.
        $actor['roles'] = array_values(array_filter((array) ($actor['roles'] ?? []), 'is_string'));
        $action = is_string($raw['action'] ?? null) ? $raw['action'] : '';
        $auditActor = $actor;
        unset($auditActor['effective_role']);
        $policy = $this->config['refund_registration'] ?? [];
        $auditRoles = (array) ($policy['write_roles'] ?? []);
        if ($action === 'refund_status') $auditRoles = array_merge($auditRoles, (array) ($policy['read_roles'] ?? []));
        $auditRoles = array_map(static fn (string $r) => strtoupper(trim($r)), array_values(array_filter($auditRoles, 'is_string')));
        foreach ($actor['roles'] as $role) {
            if (in_array(strtoupper(trim($role)), $auditRoles, true)) {
                $auditActor['effective_role'] = strtoupper(trim($role)); break;
            }
        }
        $audit = (new PaymentAuditContextFactory())->build($this->config, $auditActor, [],
            $action === 'confirm_refund' ? 'LINK_REFUND' : 'VIEW', $channel, 'UC028_REFUND_REGISTRATION');
        if (is_string($raw['case_id'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $raw['case_id'])) {
            $audit['correlation_id'] = $raw['case_id'];
            if ($action === 'confirm_refund') $audit['payment_idempotency_key'] = $this->paymentKey($raw['case_id']);
        }
        $gateway = new PaymentActionGateway($this->db, new TransactionRunner($this->db), new PaymentActionEventRepository(new UuidGenerator()));
        $attempt = $gateway->begin($audit);
        $locked = false; $lockName = ''; $receiptLock = null; $result = null; $primary = null;
        try {
            $input = RefundRegistrationRequest::normalize($raw);
            $role = $this->authorize($actor, $input['action']);
            $audit['actor_role'] = $role;
            if ($input['action'] === 'preview_pending_refund') {
                $input = $this->resolvePendingPreview($input, $audit);
            }
            $previewEvidence = $input['action'] === 'preview_refund' ? $this->evidence($input['evidence_id'], $audit) : null;
            $caseId = $previewEvidence !== null ? $this->caseId($previewEvidence) : $input['case_id'];
            $lockName = 'sif:uc028:' . substr($caseId, 0, 48);
            if ((string) RefundRegistrationSql::column($this->db, 'SELECT GET_LOCK(?, 5)', [$lockName]) !== '1') {
                throw SifException::conflict('Refund case is being processed; consult its status');
            }
            $locked = true;
            if (($policy['transitional_only'] ?? false) === true
                && in_array($input['action'], ['preview_refund', 'confirm_refund'], true)) {
                $receiptEvidence = $previewEvidence;
                if ($input['action'] === 'confirm_refund') {
                    // The case lock already serializes journal writers. Read only
                    // the identity here; the transaction repeats all validations.
                    $stored = $this->journal->load($this->db, $caseId, false);
                    if ($stored !== null && $stored['state'] === 'PREVIEWED') {
                        $this->assertActor($stored, $audit);
                        $receiptEvidence = $stored['evidence'];
                    }
                }
                if ($receiptEvidence !== null) {
                    $receiptLock = RefundRegistrationReceiptClaim::acquire($this->db,
                        $audit['source_environment'], $receiptEvidence['source_evidence_sha256']);
                }
            }
            $result = $gateway->runStarted($attempt, function (PDO $db) use ($input, $caseId, $audit, $actor): array {
                $context = array_replace($audit, ['correlation_id' => $caseId,'receipt_roles'=>$actor['roles']]);
                return match ($input['action']) {
                    'preview_refund' => $this->preview($input, $caseId, $context),
                    'confirm_refund' => $this->confirm($input, $context),
                    'refund_status' => $this->status($caseId, $context),
                    'queue_refund_notice' => $this->queue($caseId, $context),
                };
            });
        } catch (\Throwable $error) {
            $primary = $error;
            $attempt->fail($error);
        } finally {
            if ($receiptLock !== null) {
                try { RefundRegistrationReceiptClaim::release($this->db, $receiptLock); }
                catch (\Throwable $releaseError) {
                    if ($result !== null) $result['lock_release_state'] = 'REVIEW_REQUIRED';
                    elseif ($primary === null) $primary = $releaseError;
                }
            }
            if ($locked) {
                try {
                    if ((string) RefundRegistrationSql::column($this->db, 'SELECT RELEASE_LOCK(?)', [$lockName]) !== '1') {
                        throw SifException::unavailable('Refund case lock release could not be verified');
                    }
                } catch (\Throwable $releaseError) {
                    if ($result !== null) $result['lock_release_state'] = 'REVIEW_REQUIRED';
                    elseif ($primary === null) $primary = $releaseError;
                }
            }
        }
        if ($primary !== null) throw $primary;
        if ($input['action'] === 'confirm_refund' && $result['state'] === 'COMPLETED'
            && ($result['notification']['state'] ?? null) !== RefundRegistrationNotificationService::INTERNAL_HANDOFF) {
            // Financial commit already succeeded. Communication has its own request/transaction and recovery.
            $noticeActor = $actor;
            $noticeActor['request_id'] = (new UuidGenerator())->generate();
            try {
                $notice = $this->run($noticeActor, ['action' => 'queue_refund_notice', 'case_id' => $result['case_id']], $channel);
                $result['notification'] = $notice['notification'];
            } catch (\Throwable) {
                $result['notification'] = ['status' => 'PENDING', 'state' => 'PENDING', 'recovery_action' => 'queue_refund_notice'];
            }
        }
        // The gateway has consumed the real stored key. A legacy key may contain a bank reference;
        // redact it only at this outward boundary, retaining the actual identity in private audit/journal.
        if (isset($result['payment_idempotency_key'])) $result['payment_idempotency_key'] = $this->paymentKey($result['case_id']);
        return $result;
    }


    /**
     * FAC044 supplies its case and digest of the uploaded receipt; never an
     * amount, payer, technical evidence ID or arbitrary approval reference.
     * Only an already independently verified and imported private attestation
     * can be used. The existing preview/confirm path still verifies all money.
     */
    private function resolvePendingPreview(array $input, array $context): array
    {
        if (($this->config['refund_registration']['transitional_only'] ?? false) !== true) {
            throw SifException::forbidden('Contextual refund registration requires transitional mode');
        }
        $id = $input['pending_case_id'];
        // Preliminary ACL before looking up proof; the transaction rechecks
        // access and the exact reservation before constructing a new preview.
        $access = RefundRegistrationSql::one($this->db, 'SELECT c.case_id FROM pending_refund_case c
            JOIN pending_refund_access a ON c.case_id=a.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1', [$id, $context['actor_id']]);
        if ($access === null) throw SifException::forbidden('Pending refund is not available to this operator');
        $evidenceId = $this->uniqueImportedEvidence($context['source_environment'], $input['source_sha256']);
        $evidence = $this->evidence($evidenceId, $context);
        if (!is_string($evidence['source_evidence_sha256'] ?? null)
            || !hash_equals($input['source_sha256'], $evidence['source_evidence_sha256'])) {
            throw SifException::conflict('Receipt differs from verified private attestation');
        }
        return ['action' => 'preview_refund', 'evidence_id' => $evidenceId,
            'reason_code' => 'FAC044_VERIFIED_RETURN', 'reason' => PendingRefundCases::verifiedReturnReason($input['observation']??''),
            'decision_ref' => 'FAC044:' . $id];
    }

    /** File publication alone is not proof of a committed intake. */
    private function uniqueImportedEvidence(string $environment, string $digest): string
    {
        $id = RefundRegistrationReceiptClaim::imported($this->db, $environment, $digest);
        if ($id === null) throw SifException::conflict('Receipt requires one independently verified private attestation');
        return $id;
    }

    private function authorize(array $actor, string $action): string
    {
        $policy = $this->config['refund_registration'] ?? [];
        if (($policy['enabled'] ?? false) !== true) throw SifException::forbidden('Refund registration workflow is disabled');
        if (!is_string($actor['actor_id'] ?? null) || trim($actor['actor_id']) === '') throw SifException::unauthorized('Authenticated refund operator required');
        $roles = array_map(static fn (string $r) => strtoupper(trim($r)), $actor['roles']);
        $allowed = (array) ($policy['write_roles'] ?? []);
        if ($action === 'refund_status') $allowed = array_merge($allowed, (array) ($policy['read_roles'] ?? []));
        $allowed = array_map(static fn (string $r) => strtoupper(trim($r)), array_values(array_filter($allowed, 'is_string')));
        $granted = array_values(array_intersect($roles, $allowed));
        if ($granted === []) throw SifException::forbidden('Actor cannot perform this refund registration action');
        return $granted[0];
    }

    private function evidence(string $id, array $context): array
    {
        $evidence = ($this->readEvidence)($id);
        if (($evidence['evidence_id'] ?? null) !== $id || !is_string($evidence['environment'] ?? null)
            || strtoupper($evidence['environment']) !== $context['source_environment']) {
            throw SifException::conflict('Refund evidence identity or environment does not match');
        }
        $this->sources->receiptPlan($evidence);
        return $evidence;
    }

    private function caseId(array $evidence): string
    {
        // JSON preserves tuple boundaries even when an independently issued reference contains delimiters.
        return hash('sha256', json_encode(['UC028', $evidence['environment'], $evidence['method'], $evidence['bank'], $evidence['external_refund_id']], JSON_THROW_ON_ERROR));
    }

    private function preview(array $input, string $id, array $context): array
    {
        unset($input['action']);
        $evidence = $this->evidence($input['evidence_id'], $context);
        if ($this->caseId($evidence) !== $id) throw SifException::conflict('Refund evidence changed during preview');
        $old = $this->journal->load($this->db, $id);
        if ($old !== null) {
            $this->assertActor($old, $context);
            $this->assertEvidence($old, $evidence);
            $oldDecision = $old['input']['decision_ref'];
            $newDecision = $input['decision_ref'];
            if ($oldDecision !== $newDecision && (str_starts_with($oldDecision, 'FAC044:')
                || str_starts_with($newDecision, 'FAC044:'))) {
                throw SifException::conflict('Refund evidence already belongs to another decision; review without rebinding');
            }
            if ($old['state'] === 'COMPLETED') {
                if (!hash_equals($this->journal->hash($old['input']), $this->journal->hash($input))) throw SifException::conflict('Refund case already has another approved decision');
                $review = $this->verifyResult($old);
                return $this->view($old, true, 'VERIFIED') + $review;
            }
        }
        $source = $this->sourceSnapshot($evidence, $id, $input['decision_ref'], $context['actor_id'],$context['receipt_roles']??[]);
        $ttl = $this->config['refund_registration']['preview_ttl_seconds'] ?? 1800;
        if (!is_int($ttl) || $ttl < 1 || $ttl > 86400) throw SifException::unavailable('Refund preview lifetime configuration is invalid');
        $case = ['case_id' => $id, 'actor_id' => $context['actor_id'], 'environment' => $context['source_environment'],
            'state' => 'PREVIEWED', 'input' => $input, 'evidence' => $evidence,
            'evidence_hash' => $this->journal->hash($evidence), 'source_hash' => $this->sourceHash($source),
            'source_mode' => $source['mode'], 'expires_at' => time() + $ttl,
            'notification' => ['status' => 'NOT_REQUESTED', 'state' => 'NOT_REQUESTED']];
        $summary=Fac044SpecialistReceipt::summary($source['specialist']??[],$source['mixed_entity']??[]);
        foreach($source['reservation']['summary']??[] as $entry)if($entry['case_id']!==$source['reservation']['case_id'])$summary[]=$entry;
        if($summary!==[])$case['receipt_cases']=$summary;
        $case['preview_hash'] = $this->journal->hash($case);
        $this->journal->append($this->db, $case, 'PREVIEWED', $context);
        return $this->view($case, false, 'VERIFIED');
    }

    private function confirm(array $input, array $context): array
    {
        $case = $this->case($input['case_id'], $context);
        if (!hash_equals($case['preview_hash'], $input['preview_hash'])) throw SifException::conflict('Refund confirmation does not match the preview');
        $evidence = $this->evidence($case['input']['evidence_id'], $context);
        $this->assertEvidence($case, $evidence);
        if ($case['state'] === 'COMPLETED') {
            $review = $this->verifyResult($case);
            return $this->view($case, true, 'VERIFIED') + $review;
        }
        if ($case['expires_at'] < time()) throw SifException::conflict('Refund proposal expired; preview it again');
        $source = $this->sourceSnapshot($evidence, $case['case_id'], $case['input']['decision_ref'], $context['actor_id'],$context['receipt_roles']??[]);
        if (!hash_equals($case['source_hash'], $this->sourceHash($source))) throw SifException::conflict('Refund sources changed; preview the complete plan again');
        $memberEvidence=RefundRegistrationSourceResolver::subset($evidence,false);
        $plan = $this->sources->plan($memberEvidence);
        // A new FAC044 return must be projectable from its pre-effect state.
        // Missing server wiring is a hard stop, not permission to record money
        // without an immutable baseline. Completed replays return above.
        if (isset($source['reservation'])) {
            if ($this->projectionBaseline === null) {
                throw SifException::unavailable('Shared pre-refund WEB projection dependency unavailable; review the external receipt');
            }
            $case['projection_baseline'] = RefundRegistrationProjectionBaseline::normalize(
                $this->projectionBaseline->capture($this->db, $plan['parts']), $plan['parts']
            );
        }
        $payload = $this->payload($evidence, $case['case_id']);
        $bindingHashes = null;
        $specialist=$source['specialist']??[];
        $result = Fac044SpecialistReceipt::write($this->db,$specialist,$evidence,$payload,function()use($payload,$plan,$case,$evidence,$memberEvidence,$context,$source,$specialist,&$bindingHashes):array{
            return Uc004MultilinePaymentOwner::registerMemberRefund($this->db,$this->paymentService,$payload,$plan['parts'],
            function (PDO $db, array $actualPayload, array $payment) use ($case, $evidence, $memberEvidence, $plan, $context, $source, &$bindingHashes): void {
                $this->verifyPayment($evidence, $payment['uuid_payment'], true);
                foreach ($plan['parts'] as $index => $part) {
                    if ($part['uuid_credit'] !== null) {
                        (new RefundRegistrationCreditConsumer())->consume($db, $case['case_id'], $payment['uuid_payment'], $part, $context);
                    } else {
                        // Use precisely the preview-approved lots, not an unrestricted FIFO.
                        $caps = null;
                        if (isset($source['reservation'])) {
                            $caps = [];
                            $selection = $source['sources']['lineage'][$part['uuid_factura'] . '|' . $part['source_enrollment_id']]['selection'];
                            foreach ($selection as $edge) {
                                $caps[$edge['uuid_source_movement']] = RefundRegistrationSourceResolver::cents($edge['amount']);
                            }
                        }
                        (new RefundRegistrationFundWriter())->persist($db, $part, $payment['uuid_payment'], $case['case_id'], $index + 1, $caps);
                    }
                }
                // Repository reuse/repair must not leave partial provenance or an extra unapproved source.
                $effects = $this->sources->verifyRecorded($db, $memberEvidence, $payment['uuid_payment'], $case['case_id']);
                if (isset($source['reservation'])) {
                    RefundRegistrationPendingReservation::assertRecorded($source['reservation'], $source['reserved_selection'], $effects);
                }
                $bindingHashes = $effects['source_binding_hashes'];
            },$source['mixed_entity']['parts']??[],Fac044SpecialistReceipt::amounts($specialist,$evidence));
        });
        if (!is_array($bindingHashes)) throw SifException::unavailable('Refund origin binding verification did not complete');
        $payment = $this->verifyPayment($evidence, $result['uuid_payment'], true);
        $case['state'] = 'COMPLETED';
        if(isset($source['mixed_entity'])){
            $case['mixed_entity_proof']=Uc004MultilinePendingRefund::completeMixed($this->db,$source['mixed_entity'],$evidence,$context['actor_id'],$result['uuid_payment']);
            $case['member_refund_cents']=RefundRegistrationSourceResolver::memberCents($evidence);
            Uc004MultilinePendingRefund::verifyMixed($this->db,$evidence,$result['uuid_payment'],$case['mixed_entity_proof']);
        }
        if($specialist!==[]){
            $case['specialist_proof']=Fac044SpecialistReceipt::complete($this->db,$this->config,$specialist,$evidence,$context['actor_id'],$context['actor_id'],$result['uuid_payment']);
            $case['member_refund_cents']=RefundRegistrationSourceResolver::memberCents($evidence);
        }
        $case['source_binding_hashes'] = $bindingHashes;
        if (isset($source['reservation'])) {
            // Freeze the exact consumed lots, not the mutable remaining reserve.
            $case['reservation_proof'] = [
                'case_id' => $source['reservation']['case_id'],
                'version' => $source['reservation']['version'],
                'selection' => $source['reserved_selection'],
            ];
            if(isset($source['reservation']['cases']))$case['reservation_proof']['cases']=$source['reservation']['cases'];
        }
        $case['completed_by'] = $context['actor_id'];
        $case['completed_at'] = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s');
        $case['result'] = $result + ['payment_idempotency_key' => $payment['IDEMPOTENCY_KEY'],
            'registration_idempotency_key' => $payload['idempotency_key'], 'allocation_count' => count($evidence['allocations']),
            'invoice_count' => count($payload['allocations'])];
        $case['notification'] = RefundRegistrationNotificationService::internalOnly($this->config, $case)
            ? RefundRegistrationNotificationService::internalHandoff()
            : ['status' => 'PENDING', 'state' => 'PENDING', 'recovery_action' => 'queue_refund_notice'];
        $this->journal->append($this->db, $case, 'COMPLETED', $context);
        // A financed V7 student quota is reconciled from its own member
        // attribution after the exact native refund journal is complete.
        // Never reuse the invoice header or create an entity refund here.
        $usocCases=new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new UuidGenerator());
        $nativeUsoc=[];
        foreach($plan['parts'] as $part){
            $uuid=$part['uuid_factura']??null;$id=$part['source_enrollment_id']??null;
            if(!is_string($uuid)||!is_int($id)||$id<1
                ||\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($this->db,$uuid)===null)continue;
            $a=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($this->db,$uuid);
            $idpag=$a['targets']['M:'.$id]['idpag']??null;
            if(!is_int($idpag)||$idpag<1)continue;
            $financing=$usocCases->findByInscriptionAndIdpag($this->db,$id,$idpag,true);
            if($financing===null)continue;
            if($financing['UUID_STUDENT_INVOICE']!==$uuid)throw SifException::conflict('UC004 USOC refund belongs to another student quota');
            if(isset($nativeUsoc[$id]))continue;
            (new UsocCaseReconciler($usocCases))->reconcile($this->db,$id,$idpag);
            $nativeUsoc[$id]=true;
        }
        // Original commercial student intervals are re-read after the
        // completed UC028 journal is visible in this same transaction.
        // This is a SIF state reconciliation only; WEB still uses FAC044 ACK.
        foreach($case['projection_baseline']??[] as $id=>$baseline){
            if(!isset($nativeUsoc[$id])&&($baseline['shared_family']['owner']??null)==='USOC'
                &&ManualUsocStudentInstallment::familyExists($this->db,$id,$baseline['idpag'])){
                (new UsocCaseReconciler(new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new UuidGenerator())))
                    ->reconcileStudentRefund($this->db,$id,$baseline['idpag']);
            }
        }
        (new OperationalEventRepository(new UuidGenerator()))->append($this->db, [
            'operation_type' => 'REFUND_REGISTERED', 'source_type' => 'REFUND_REGISTRATION_CASE', 'source_id' => null,
            'uuid_payment' => $result['uuid_payment'], 'fiscal_impact' => 'NONE', 'economic_impact' => 'REFUND_RECORDED',
            'status' => 'COMPLETED', 'reason_code' => $case['input']['reason_code'], 'actor_type' => $context['actor_type'],
            'actor_id' => $context['actor_id'], 'actor_role' => $context['actor_role'], 'source_channel' => $context['source_channel'],
            'correlation_id' => $case['case_id'], 'occurred_at' => $case['completed_at'],
            'before_snapshot' => ['case_id' => $case['case_id'], 'source_hash' => $case['source_hash']],
            'after_snapshot' => ['case_id' => $case['case_id'], 'uuid_payment' => $result['uuid_payment'], 'amount' => $evidence['amount'],
                'allocation_count' => count($plan['parts']), 'evidence_hash' => $case['evidence_hash']],
        ]);
        foreach ($plan['parts'] as $part) {
            if ($part['uuid_credit'] === null) {
                (new RefundRegistrationFundWriter())->assertSharedCompatibility($this->db, $part, $result['uuid_payment']);
            }
        }
        if (isset($source['reservation'])) {
            // Shared replay can repair provenance; re-check the final persisted
            // effects after it, not just the first write.
            $finalEffects = $this->sources->verifyRecorded($this->db, $memberEvidence, $result['uuid_payment'], $case['case_id']);
            RefundRegistrationPendingReservation::assertRecorded($source['reservation'], $source['reserved_selection'], $finalEffects);
        }
        return $this->view($case, (bool) $result['idempotency_reused'], 'VERIFIED');
    }

    private function sourceSnapshot(array $evidence, string $caseId, string $decision, string $actor,array $roles=[]): array
    {
        $transitional = ($this->config['refund_registration']['transitional_only'] ?? false) === true;
        if(!$transitional&&Fac044OriginalTpvReturn::receiptDestination($evidence['beneficiary']['type']??null))
            throw SifException::forbidden('Direct receipt return is limited to transitional FAC044');
        if (!$transitional && (str_starts_with($decision, 'FAC044:')||RefundRegistrationReservationScope::selectors($evidence['allocations'])['cases']!==[])) {
            throw SifException::forbidden('FAC044 requires the transitional refund boundary');
        }
        $reservation = null;$mixed=[];$specialist=[];
        $memberEvidence=RefundRegistrationSourceResolver::subset($evidence,false);
        $entityEvidence=RefundRegistrationSourceResolver::subset($evidence,true);
        if($memberEvidence['allocations']===[]||(!$transitional&&$entityEvidence['allocations']!==[]))
            throw SifException::conflict('UC004 free-line receipt requires its authorized FAC044 owner');
        if ($transitional) {
            $plan = $this->sources->plan($memberEvidence);
            RefundRegistrationTransitionalScope::assertPlan($evidence, $this->sources->receiptPlan($evidence));
            if($entityEvidence['allocations']!==[]||RefundRegistrationReservationScope::selectors($plan['parts'])['cases']!==[]){
                // Acquire the complete native/member FLOW union before any
                // case or fiscal locks, including all lots reserved by FAC044.
                Uc004MultilinePendingRefund::lockMixedFlow($this->db,$evidence,$decision,$actor);
            }
            // Both the contextual and direct entry points must prove a committed
            // intake; recheck at confirm in case the receipt became ambiguous.
            if (!hash_equals($evidence['evidence_id'], $this->uniqueImportedEvidence(
                strtoupper($evidence['environment']), $evidence['source_evidence_sha256']))) {
                throw SifException::conflict('Private receipt does not match the imported attestation');
            }
            $reservation = RefundRegistrationPendingReservation::lock($this->db, $decision, $actor, $plan,$evidence);
            $mixed=Uc004MultilinePendingRefund::mixedScope($this->db,$this->config,$evidence,$actor);
            $specialist=Fac044SpecialistReceipt::prepare($this->db,$this->config,['actor_id'=>$actor,'roles'=>$roles],$evidence);
        }
        $payload = $this->payload($evidence, $caseId);
        $existing = $this->payments->findByExternalReceipt($this->db, $payload, true);
        $byKey = RefundRegistrationSql::one($this->db, 'SELECT * FROM payment_transaction WHERE IDEMPOTENCY_KEY=? FOR UPDATE', [$payload['idempotency_key']]);
        if ($byKey !== null && $existing !== null && $byKey['UUID_PAYMENT'] !== $existing['UUID_PAYMENT']) throw SifException::conflict('Refund case key and external receipt disagree');
        $existing ??= $byKey;
        if ($existing !== null) {
            // A completed journal is recovered above without debiting again.
            // A previously recorded receipt without that journal is not a new authorized settlement.
            if ($transitional) throw SifException::conflict('Existing refund requires manual reconciliation');
            return ['mode' => 'EXISTING', 'payment' => $this->verifyPayment($evidence, $existing['UUID_PAYMENT']),
                'effects' => $this->sources->verifyRecorded($this->db, $evidence, $existing['UUID_PAYMENT'], $caseId)];
        }
        if($transitional&&$evidence['method']==='REDSYS'&&(isset($evidence['redsys_origin'])
            ||array_filter($evidence['allocations'],static fn($p)=>isset($p['credit_ownership_bindings']))!==[]))
            IndependentInvoiceRefundLedger::assertTpvOrigin($this->db,$evidence);
        $sources = $this->sources->resolve($this->db, $memberEvidence, $reservation['caps'] ?? null,$reservation['part_caps']??[]);
        if ($transitional) {
            RefundRegistrationTransitionalScope::assertSources($sources,$memberEvidence);
            $selection = RefundRegistrationPendingReservation::assertSelection($reservation, $plan, $sources);
            try{Fac044OriginalTpvReturn::assertSelection($this->db,$evidence,$selection);}
            catch(\DomainException $e){throw SifException::conflict('Direct receipt return must use directly allocated original funds');}
            return ['mode' => 'NEW', 'sources' => $sources, 'reservation' => $reservation, 'reserved_selection' => $selection]
                +($mixed===[]?[]:['mixed_entity'=>$mixed])+($specialist===[]?[]:['specialist'=>$specialist]);
        }
        return ['mode' => 'NEW', 'sources' => $sources];
    }

    private function sourceHash(array $source):string
    {
        if(isset($source['specialist']))$source['specialist']=Fac044SpecialistReceipt::snapshot($source['specialist']);
        return $this->journal->hash($source);
    }

    private function payload(array $evidence, string $caseId): array
    {
        $plan = $this->sources->receiptPlan($evidence);
        return ['idempotency_key' => $this->paymentKey($caseId), 'movement_type' => 'REFUND',
            'method' => $evidence['method'], 'source_channel' => 'INTRANET', 'amount' => $evidence['amount'],
            'movement_date' => $evidence['settled_at'], 'provider_ref' => $evidence['external_refund_id'],
            'reference' => $evidence['reference'], 'bank' => $evidence['bank'], 'allocations' => $plan['allocations'],
            'notes' => 'UC028 verified external refund', 'refund_evidence_hash' => $this->journal->hash($evidence),
            'refund_beneficiary_hash' => $this->journal->hash($evidence['beneficiary']), 'refund_plan_hash' => $this->journal->hash($plan)];
    }

    private function verifyPayment(array $evidence, string $uuid, bool $requireClaims = false): array
    {
        $payment = RefundRegistrationSql::one($this->db, 'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE', [$uuid]);
        if ($payment === null || $payment['TIPUS_MOVIMENT'] !== 'REFUND' || $payment['ESTAT'] !== 'CONFIRMED'
            || $payment['METODE'] !== $evidence['method'] || $payment['DATA_MOVIMENT'] !== $evidence['settled_at']
            || $payment['PROVIDER_REF'] !== $evidence['external_refund_id'] || $payment['REFERENCIA_BANCARIA'] !== $evidence['reference']
            || $payment['BANK_NAME'] !== $evidence['bank'] || !empty($payment['DS_ORDER'])
            || RefundRegistrationSourceResolver::cents($payment['IMPORT']) !== RefundRegistrationSourceResolver::cents($evidence['amount'])) {
            throw SifException::conflict('Recorded refund differs from the settled external evidence');
        }
        $rows = RefundRegistrationSql::rows($this->db, 'SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA, ID FOR UPDATE', [$uuid]);
        $actual = array_map(static fn ($r) => ['uuid_factura' => $r['UUID_FACTURA'], 'amount' => $r['IMPORT_ASSIGNAT'], 'allocation_type' => $r['TIPUS_ASSIGNACIO']], $rows);
        if ($actual !== $this->sources->receiptPlan($evidence)['allocations']) throw SifException::conflict('Recorded refund invoice allocations differ from the complete approved plan');
        if ($requireClaims) {
            // Shared writers may run under PDO silent mode. Prove the receipt claims before committing this workflow.
            foreach ([['PROVIDER_REF|' . $evidence['external_refund_id']],
                ['BANK_REFERENCE|' . $evidence['reference'], 'BANK_REF|' . $evidence['reference']]] as $keys) {
                $marks = implode(',', array_fill(0, count($keys), '?'));
                $claims = RefundRegistrationSql::rows($this->db, "SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN ({$marks}) FOR UPDATE", $keys);
                if ($claims === []) throw SifException::unavailable('Refund external receipt claim was not persisted');
                foreach ($claims as $claim) {
                    if ($claim['UUID_PAYMENT'] !== $uuid) throw SifException::conflict('Refund external receipt has another owner');
                }
            }
        }
        return $payment;
    }

    private function status(string $id, array $context): array
    {
        $case = $this->case($id, $context);
        $review = $case['state'] === 'COMPLETED' ? $this->verifyResult($case) : [];
        $externalState = 'VERIFIED';
        try { $this->assertEvidence($case, $this->evidence($case['input']['evidence_id'], $context)); }
        catch (SifException $error) { $externalState = $error->getCode() === 503 ? 'UNAVAILABLE' : 'REVIEW'; }
        catch (\Throwable) { $externalState = 'UNAVAILABLE'; }
        return $this->view($case, $case['state'] === 'COMPLETED', $externalState) + $review;
    }

    private function queue(string $id, array $context): array
    {
        $case = $this->case($id, $context);
        if ($case['state'] !== 'COMPLETED') throw SifException::conflict('Only a completed financial refund can be notified');
        $this->assertEvidence($case, $this->evidence($case['input']['evidence_id'], $context));
        $review = $this->verifyResult($case);
        if (RefundRegistrationNotificationService::internalOnly($this->config, $case)) {
            // FAC044 queues the internal notices only after settlement reconciliation.
            // Do not call the legacy beneficiary queue even on explicit recovery.
            return $this->view($case, true, 'VERIFIED') + $review;
        }
        $notice = ($this->queueNotice)($this->db, $case, $context);
        if (!is_array($notice) || !in_array($notice['state'] ?? null, ['CONTACT_REQUIRED', 'QUEUED', 'SENT', 'REVIEW_REQUIRED'], true)) {
            throw SifException::unavailable('Refund notification queue returned an invalid state');
        }
        $case['notification'] = $notice + ['status' => $notice['state']];
        $this->journal->append($this->db, $case, 'NOTICE', $context);
        $response = $this->view($case, (bool) ($notice['idempotency_reused'] ?? false), 'VERIFIED');
        $response['payment_audit_changeset']['notification_state'] = $notice['state'];
        return $response + $review;
    }

    private function verifyResult(array $case): array
    {
        $this->verifyPayment($case['evidence'], $case['result']['uuid_payment'], true);
        $effects = $this->sources->verifyRecorded($this->db, RefundRegistrationSourceResolver::subset($case['evidence'],false), $case['result']['uuid_payment'], $case['case_id']);
        Uc004MultilinePendingRefund::verifyMixed($this->db,$case['evidence'],$case['result']['uuid_payment'],$case['mixed_entity_proof']??[]);
        Fac044SpecialistReceipt::verify($this->db,$case['evidence'],$case['result']['uuid_payment'],$case['specialist_proof']??[]);
        $this->assertCommittedReservation($case, $effects);
        $states = []; $review = false;
        foreach ($effects['credit_consumptions'] as $credit) {
            $states[] = ['uuid_credit' => $credit['uuid_credit'], 'state' => $credit['current_credit_state']];
            $review = $review || $credit['current_credit_state_review_required'];
        }
        return ['credit_states' => $states, 'credit_review_required' => $review];
    }

    /** Recheck committed provenance against the immutable FAC044 approval.
     * Legacy completions can still be consulted; the strict WEB handoff
     * additionally requires a durable reservation proof and baseline.
     */
    private function assertCommittedReservation(array $case, array $effects): void
    {
        if (!array_key_exists('reservation_proof', $case)) return;
        $proofs=RefundRegistrationReservationScope::proofs($case);
        if($effects['credit_consumptions']!==[])throw SifException::conflict('Invalid reserved refund credit consumption');
        $merged=RefundRegistrationReservationScope::merge(array_column($proofs,'selection'));
        RefundRegistrationPendingReservation::assertRecorded(['caps'=>$merged],$merged,$effects);
        $scope=RefundRegistrationReservationScope::selectors($case['evidence']['allocations']??[]);
        if($scope['parts']!==[]){
            $actual=[];
            foreach($effects['funds'] as $fund){
                $key=$fund['UUID_FACTURA'].'|'.$fund['ID_INSC_ORIGEN'];
                if(isset($actual[$key]))throw SifException::conflict('Duplicated reserved refund part');
                $lots=[];
                foreach($effects['provenance'] as $provenance)
                    foreach($provenance['provenance'][$fund['UUID_MOVEMENT']]??[] as $edge){
                        $lot=$edge['UUID_SOURCE_MOVEMENT'];
                        $lots[$lot]=($lots[$lot]??0)+RefundRegistrationSourceResolver::cents($edge['IMPORT']);
                    }
                ksort($lots,SORT_STRING);$actual[$key]=$lots;
            }
            ksort($actual,SORT_STRING);
            if($actual!==$scope['parts'])throw SifException::conflict('Committed refund differs from its signed per-part reserve selectors');
        }
    }

    private function case(string $id, array $context): array
    {
        $case = $this->journal->load($this->db, $id);
        if ($case === null) throw SifException::validation('Refund registration case not found');
        $this->assertActor($case, $context);
        return $case;
    }

    private function assertActor(array $case, array $context): void
    {
        if ($case['actor_id'] !== $context['actor_id'] || $case['environment'] !== $context['source_environment']) {
            throw SifException::forbidden('Refund case belongs to another operator or environment');
        }
    }

    private function assertEvidence(array $case, array $evidence): void
    {
        if (!hash_equals($case['evidence_hash'], $this->journal->hash($evidence)) || $this->caseId($evidence) !== $case['case_id']) {
            throw SifException::conflict('Refund external identity, destination or evidence changed; review the existing case');
        }
    }

    private function view(array $case, bool $reused, string $externalState): array
    {
        $evidence = $case['evidence'];
        $plan = $this->sources->receiptPlan($evidence);
        $response = ['ok' => true, 'case_id' => $case['case_id'], 'state' => $case['state'],
            'preview_hash' => $case['preview_hash'], 'expires_at' => $case['expires_at'], 'idempotency_reused' => $reused,
            'external_evidence_state' => $externalState,
            'proposal' => ['amount' => $evidence['amount'], 'currency' => 'EUR', 'method' => $evidence['method'],
                'bank' => $evidence['bank'], 'settled_at' => $evidence['settled_at'], 'reference_masked' => $this->mask($evidence['reference']),
                'beneficiary' => ['type' => $evidence['beneficiary']['type'], 'name' => $evidence['beneficiary']['name'],
                    'ref_masked' => $this->mask($evidence['beneficiary']['ref']), 'destination_verified' => $externalState === 'VERIFIED'],
                'allocations' => array_map(static fn ($p) => array_intersect_key($p, array_flip(['uuid_factura', 'source_enrollment_id', 'amount', 'uuid_credit','uc004_entity_line','usoc_entity_account','uuid_application'])), $plan['parts']),
                'reason_code' => $case['input']['reason_code'], 'reason' => $case['input']['reason'], 'decision_ref' => $case['input']['decision_ref']],
            'notification' => $case['state'] === 'COMPLETED' && RefundRegistrationNotificationService::internalOnly($this->config, $case)
                ? RefundRegistrationNotificationService::internalHandoff() : $case['notification'],
            'payment_audit_changeset' => ['operation' => 'UC028_REFUND_REGISTRATION', 'case_id' => $case['case_id'], 'state' => $case['state']]];
        if(isset($case['receipt_cases']))$response['proposal']['receipt_cases']=$case['receipt_cases'];
        if ($case['state'] === 'COMPLETED') {
            $response['uuid_payment'] = $case['result']['uuid_payment'];
            $response['result'] = array_intersect_key($case['result'], array_flip([
                'uuid_payment', 'allocation_count', 'invoice_count', 'idempotency_reused', 'registration_idempotency_key',
            ]));
            $response['payment_idempotency_key'] = $case['result']['payment_idempotency_key'];
            $response['payment_audit_changeset']['uuid_payment'] = $case['result']['uuid_payment'];
        }
        return $response;
    }

    private function mask(string $value): string
    {
        return mb_strlen($value, 'UTF-8') > 4 ? '••••' . mb_substr($value, -4, null, 'UTF-8') : '••••';
    }

    private function paymentKey(string $caseId): string { return 'UC028|REFUND|' . $caseId; }
}

