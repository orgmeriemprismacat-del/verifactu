<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalQueueSchedulingHead;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Explicit human review, independent of cancellation creation and of AEAT retries. */
final class AeatRejectedHeadReviewService
{
    private array $context;

    public function __construct(private TransactionRunner $transactions,
        private AeatRejectedHeadPolicy $policy, array $context = [])
    {
        $this->context = AeatRejectedHeadPolicy::context($context);
    }

    public function handle(array $actor, array $request): array
    {
        // No database access before the current feature gate and reviewer ACL.
        $reviewer = $this->policy->authorize($actor);
        $request = self::normalize($request);
        $lockedDb = null;
        $lockName = null;
        $primaryError = null;
        try {
            return $this->transactions->run(function (\PDO $db) use ($reviewer, $request, &$lockedDb, &$lockName): array {
                // The same issuer lock as SerialWorker serializes review with
                // transmission and other reviews; retain it through COMMIT.
                $name = 'prisma-aeat-' . substr(hash('sha256', (string) $db->query('SELECT DATABASE()')->fetchColumn()), 0, 40);
                $stmt = $db->prepare('SELECT GET_LOCK(?, 0)');
                if ($stmt === false || $stmt->execute([$name]) !== true) {
                    throw SifException::unavailable('AEAT review coordination lock is unavailable');
                }
                if ((int) $stmt->fetchColumn() !== 1) throw SifException::conflict('AEAT worker or review is busy');
                $lockedDb = $db;
                $lockName = $name;
                if ($request['action'] === 'discover') {
                    return $this->discover($db);
                }
                $receipts = new AeatReviewedHeadReceipt();
                if (isset($request['command_id'])) {
                    $sameCommand = $receipts->findByCommand($db, $request['command_id']);
                    if ($sameCommand !== null && $sameCommand['data']['head_queue_id'] !== $request['head_queue_id']) {
                        throw SifException::conflict('Review command already belongs to another queue head');
                    }
                }
                $stmt = $db->prepare('SELECT * FROM fiscal_queue WHERE ID = ? FOR UPDATE');
                if ($stmt === false || $stmt->execute([$request['head_queue_id']]) !== true) {
                    throw SifException::unavailable('Rejected queue head lookup failed');
                }
                $head = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($head)) throw SifException::notFound('Rejected queue head not found');
                $receipt = $receipts->find($db, $request['head_queue_id']);
                if ($request['action'] === 'status') {
                    if ($receipt === null) return ['ok' => true, 'state' => 'NOT_REVIEWED',
                        'head_queue_id' => $request['head_queue_id'], 'receipt_event_uuid' => null];
                    if (isset($request['command_id']) && $request['command_id'] !== $receipt['data']['command_id']) {
                        throw SifException::conflict('Review command identity does not match the recorded receipt');
                    }
                    $receipts->verify($db, $head, $receipt, $this->context);
                    return $this->response($db, $receipt, true);
                }
                if ($receipt !== null) {
                    $receipts->verify($db, $head, $receipt, $this->context);
                    if ($request['successor_queue_id'] !== $receipt['data']['successor_queue_id']
                        || $request['attempt_uuid'] !== $receipt['data']['attempt_uuid']) {
                        throw SifException::conflict('Requested review identities differ from the existing receipt');
                    }
                    if ($request['action'] === 'confirm'
                        && !hash_equals($receipt['data']['request_fingerprint'], self::requestHash($request, $reviewer['actor_id']))) {
                        throw SifException::conflict('Head was already reviewed with a different command');
                    }
                    return $this->response($db, $receipt, true);
                }

                $effective = (new AeatEffectiveQueueHead($this->policy))->select($db, $this->context, true);
                if (!is_array($effective) || (int) $effective['ID'] !== $request['head_queue_id']) {
                    throw SifException::conflict('Only the first unresolved queue head can be reviewed');
                }
                $proof = (new AeatRejectedHeadProof())->inspect($db, $head,
                    $request['successor_queue_id'], $request['attempt_uuid'], $this->context, true);
                $fingerprint = AeatReviewedHeadReceipt::proofHash($proof);
                if ($request['action'] === 'preview') {
                    return $this->previewResponse($db, $proof);
                }
                if (!hash_equals($request['expected_fingerprint'], $fingerprint)) {
                    throw SifException::conflict('Review evidence changed after preview');
                }
                $data = ['contract_version' => AeatRejectedHeadPolicy::VERSION,
                    'command_id' => $request['command_id'], 'head_queue_id' => $request['head_queue_id'],
                    'successor_queue_id' => $request['successor_queue_id'], 'attempt_uuid' => $request['attempt_uuid'],
                    'reason' => $request['reason'], 'reviewer' => $reviewer, 'proof' => $proof,
                    'proof_fingerprint' => $fingerprint,
                    'request_fingerprint' => self::requestHash($request, $reviewer['actor_id'])];
                (new SifAuditEventRepository())->append($db, [
                    'request_id' => $request['command_id'], 'correlation_id' => 'AEAT-HEAD:' . $request['head_queue_id'],
                    'causation_id' => $request['attempt_uuid'], 'action' => AeatReviewedHeadReceipt::ACTION,
                    'result' => 'SUCCEEDED', 'resource_type' => 'FISCAL_QUEUE', 'resource_id' => (string) $request['head_queue_id'],
                    'source_environment' => $this->context['source_environment'], 'source_channel' => 'INTERNAL_API',
                    'actor_type' => 'HUMAN', 'actor_id' => $reviewer['actor_id'], 'actor_role' => $reviewer['actor_role'],
                    'reason_code' => 'REJECTED_WITH_APPROVED_CANCELLATION', 'before_hash' => $fingerprint,
                    'after_hash' => AeatReviewedHeadReceipt::receiptHash($data), 'changeset' => $data,
                ]);
                $saved = $receipts->find($db, $request['head_queue_id']);
                if ($saved === null) throw SifException::unavailable('Rejected-head review was not persisted');
                return $this->response($db, $saved, false);
            });
        } catch (\Throwable $error) {
            $primaryError = $error;
            throw $error;
        } finally {
            if ($lockedDb instanceof \PDO && is_string($lockName)) {
                try {
                    $release = $lockedDb->prepare('SELECT RELEASE_LOCK(?)');
                    if ($release === false || $release->execute([$lockName]) !== true
                        || (int) $release->fetchColumn() !== 1) {
                        throw SifException::unavailable('Review lock release unconfirmed; query status before repeating');
                    }
                } catch (\Throwable) {
                    // Never mask the original transaction/COMMIT failure. A
                    // completed commit with uncertain cleanup is recoverable
                    // through its durable receipt, not a new command identity.
                    if ($primaryError === null) {
                        throw SifException::unavailable('Review lock release unconfirmed; query status before repeating');
                    }
                }
            }
        }
    }

    public static function requestHash(array $request, string $actorId): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash(['review_command' => $request, 'reviewer_id' => $actorId]);
    }

    /** Derive the review references from canonical state; never require manual SQL. */
    private function discover(\PDO $db): array
    {
        $head = (new AeatEffectiveQueueHead($this->policy))->select($db, $this->context, true);
        if ($head === null) return $this->noDiscovery($db, null, 'EMPTY');
        if (($head['STATUS'] ?? null) !== 'DEAD_LETTER') {
            return $this->noDiscovery($db, $head, 'HEAD_NOT_TERMINAL');
        }
        $headId = $this->discoveryId($head['ID'] ?? null);
        $invoice = $head['UUID_FACTURA'] ?? null;
        if (!is_string($invoice)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $invoice) !== 1) {
            throw SifException::conflict('Rejected head has no valid invoice identity');
        }
        $latest = $db->prepare('SELECT * FROM aeat_submission_attempt
            WHERE FISCAL_QUEUE_ID = ? ORDER BY ATTEMPT_NO DESC, ID DESC LIMIT 2 FOR UPDATE');
        if ($latest === false || $latest->execute([$headId]) !== true) {
            throw SifException::unavailable('Rejected-head discovery attempt lookup failed');
        }
        $attempts = $latest->fetchAll(\PDO::FETCH_ASSOC);
        if ($attempts === [] || !is_array($attempts[0])
            || ($attempts[0]['STATUS'] ?? null) !== 'REJECTED') {
            throw SifException::conflict('Rejected-head discovery requires a known rejected terminal attempt');
        }
        $attempt = $attempts[0];
        $number = $this->discoveryId($attempt['ATTEMPT_NO'] ?? null);
        if (isset($attempts[1]) && $this->discoveryId($attempts[1]['ATTEMPT_NO'] ?? null) === $number) {
            throw SifException::conflict('Rejected-head discovery attempt is ambiguous');
        }
        $attemptUuid = $attempt['UUID_ATTEMPT'] ?? null;
        if (!is_string($attemptUuid)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $attemptUuid) !== 1) {
            throw SifException::conflict('Rejected-head discovery attempt identity is invalid');
        }
        $recordId = $this->discoveryId($attempt['FACTURA_REGISTRE_ID'] ?? null);
        $pending = $db->prepare("SELECT ID, PAYLOAD_JSON FROM fiscal_queue
            WHERE UUID_FACTURA = ? AND ID > ? AND STATUS = 'PENDING' AND ATTEMPTS = 0
            ORDER BY ID LIMIT 51 FOR UPDATE");
        if ($pending === false || $pending->execute([$invoice, $headId]) !== true) {
            throw SifException::unavailable('Rejected-head discovery successor lookup failed');
        }
        $rows = $pending->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) > 50) {
            throw SifException::conflict('Rejected-head discovery exceeds the bounded candidate limit');
        }
        $successorId = null;
        foreach ($rows as $row) {
            try { $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true, 128, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { throw SifException::conflict('Rejected-head discovery found an invalid pending payload'); }
            if (!is_array($payload) || array_is_list($payload)) {
                throw SifException::conflict('Rejected-head discovery found an invalid pending payload');
            }
            if (($payload['record_type'] ?? null) !== 'ANULACIO'
                || ($payload['cancellation_mode'] ?? null) !== 'RECHAZO_PREVIO') continue;
            $parent = $payload['previous_record'] ?? null;
            if (!is_array($parent) || $this->discoveryId($parent['id'] ?? null) !== $recordId) continue;
            if ($successorId !== null) {
                // Do not choose one of multiple correlated candidates by ID or
                // by ignoring another candidate's broken approval/evidence.
                throw SifException::conflict('Rejected-head discovery successor is ambiguous');
            }
            $successorId = $this->discoveryId($row['ID'] ?? null);
        }
        if ($successorId === null) return $this->noDiscovery($db, $head, 'NO_APPROVED_SUCCESSOR');
        $proof = (new AeatRejectedHeadProof())->inspect($db, $head,
            $successorId, strtolower($attemptUuid), $this->context, true);
        return $this->previewResponse($db, $proof);
    }

    private function discoveryId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw SifException::conflict('Rejected-head discovery found an invalid stored identity');
        }
        return (int) $value;
    }

    private function noDiscovery(\PDO $db, ?array $head, string $reason): array
    {
        return ['ok' => true, 'state' => 'NO_REVIEWABLE_HEAD', 'reason_code' => $reason,
            'head_queue_id' => $head === null ? null : $this->discoveryId($head['ID'] ?? null),
            'head_status' => $head === null ? null : (string) $head['STATUS'],
            'queue_observation' => $this->observation($db)];
    }

    private function previewResponse(\PDO $db, array $proof): array
    {
        return ['ok' => true, 'state' => 'READY_FOR_REVIEW',
            'proof_fingerprint' => AeatReviewedHeadReceipt::proofHash($proof),
            'head_queue_id' => $proof['head_queue_id'], 'successor_queue_id' => $proof['successor_queue_id'],
            'attempt_uuid' => $proof['attempt_uuid'], 'review' => $this->reviewProjection($proof),
            'queue_observation' => $this->observation($db)];
    }

    private function response(\PDO $db, array $receipt, bool $reused): array
    {
        $data = $receipt['data'];
        return ['ok' => true, 'state' => 'REVIEWED_FOR_CONTINUATION',
            'receipt_event_uuid' => $receipt['event']['UUID_EVENT'], 'command_id' => $data['command_id'],
            'head_queue_id' => $data['head_queue_id'], 'successor_queue_id' => $data['successor_queue_id'],
            'attempt_uuid' => $data['attempt_uuid'], 'idempotency_reused' => $reused,
            'review' => $this->reviewProjection($data['proof']),
            'queue_observation' => $this->observation($db)];
    }

    private function reviewProjection(array $proof): array
    {
        // Give the human a concrete review. Never export native XML, response
        // bodies, filesystem locations, full approval narratives or secrets.
        return ['invoice_uuid' => $proof['invoice_uuid'],
            'predecessor' => array_intersect_key($proof['head'], array_flip(['record_id', 'fiscal_order', 'record_type', 'record_hash'])),
            'successor' => array_intersect_key($proof['successor'], array_flip(['record_id', 'fiscal_order', 'record_type', 'record_hash'])),
            'approval_event_uuid' => $proof['approval']['event_uuid'],
            'execution_event_uuid' => $proof['execution']['event_uuid'],
            'evidence_id' => $proof['attempt']['evidence_id'],
            'response_sha256' => $proof['attempt']['evidence_response_sha256'],
            'source_environment' => $proof['source_environment'],
            'submission_environment' => $proof['submission_environment'], 'historical_release_id' => $proof['release_id']];
    }

    private function observation(\PDO $db): array
    {
        $physical = $db->query("SELECT ID, STATUS FROM fiscal_queue WHERE STATUS <> 'SENT' ORDER BY ID LIMIT 1")
            ->fetch(\PDO::FETCH_ASSOC);
        $effective = (new AeatEffectiveQueueHead($this->policy))->select($db, $this->context, true);
        $flow = $db->query('SELECT NEXT_SEND_AT FROM aeat_worker_state WHERE ID = 1')->fetch(\PDO::FETCH_ASSOC);
        return ['physical_head_id' => is_array($physical) ? (int) $physical['ID'] : null,
            'effective_head_id' => is_array($effective) ? (int) $effective['ID'] : null,
            'effective_head_status' => is_array($effective) ? (string) $effective['STATUS'] : null,
            'flow_control_hold' => !is_array($flow) || ($flow['NEXT_SEND_AT'] ?? null) === '9999-12-31 23:59:59',
            'observation_only' => true, 'legacy_preflight_uses_physical_head' => false,
            'preflight_uses_effective_head' => true,
            'scheduling_contract' => FiscalQueueSchedulingHead::CONTRACT];
    }

    public static function normalize(array $request): array
    {
        $action = $request['action'] ?? null;
        if (!in_array($action, ['discover', 'preview', 'confirm', 'status'], true)) throw SifException::validation('Invalid rejected-head action');
        if ($action === 'discover') {
            if (array_keys($request) !== ['action']) throw SifException::validation('Unexpected rejected-head discovery input');
            return ['action' => 'discover'];
        }
        $keys = ['action', 'head_queue_id'];
        if ($action !== 'status') array_push($keys, 'successor_queue_id', 'attempt_uuid');
        if ($action === 'confirm') array_push($keys, 'command_id', 'expected_fingerprint', 'reason', 'confirmed');
        if ($action === 'status') $keys[] = 'command_id';
        if (array_diff(array_keys($request), $keys) !== []) throw SifException::validation('Unexpected rejected-head input');
        foreach ($action === 'status' ? ['head_queue_id'] : ['head_queue_id', 'successor_queue_id'] as $key) {
            if (!is_int($request[$key] ?? null) || $request[$key] < 1) throw SifException::validation('Invalid queue identity');
        }
        foreach (['attempt_uuid', 'command_id'] as $key) {
            if (isset($request[$key])) {
                $version = $key === 'command_id' ? '4' : '[1-5]';
                if (!is_string($request[$key]) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-' . $version
                    . '[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $request[$key]) !== 1) {
                    throw SifException::validation('Invalid review UUID');
                }
                $request[$key] = strtolower($request[$key]);
            }
        }
        if ($action !== 'status' && !isset($request['attempt_uuid'])) throw SifException::validation('Missing terminal attempt');
        if ($action === 'confirm') {
            if (!isset($request['command_id']) || ($request['confirmed'] ?? null) !== true
                || !is_string($request['expected_fingerprint'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D', $request['expected_fingerprint']) !== 1
                || !is_string($request['reason'] ?? null) || strlen(trim($request['reason'])) < 12
                || strlen($request['reason']) > 2000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $request['reason']) === 1) {
                throw SifException::validation('Explicit confirmation, fingerprint, command and review reason are required');
            }
            $request['reason'] = trim($request['reason']);
        }
        return $request;
    }
}
