<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Aeat\XmlCodec;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\{FiscalRecordUc074Fingerprint, FiscalSubsanationAeatState, PayloadIdempotencyValidator};

/**
 * An approved correction resolves a known rejection for queue scheduling only.
 * The original DEAD_LETTER/REJECTED, incidents and global HOLD remain unchanged.
 * Certificates are audit events committed with the correction, never a client input.
 */
final class FiscalQueueTerminalResolutionRepository
{
    public const ACTION = 'FISCAL_QUEUE_TERMINAL_RESOLVED';
    public const CONTRACT = 'UC031_TERMINAL_CORRECTION_V1';

    public function record(\PDO $db, array $result, string $approvalUuid,
        string $executionUuid, array $actor, string $environment): ?array
    {
        if (!$db->inTransaction()
            || ($actor['fiscal_record_execution_scope'] ?? false) !== true) {
            throw SifException::forbidden('Terminal resolution requires the authorized correction transaction');
        }
        $query = $db->prepare('SELECT * FROM fiscal_queue WHERE IDEMPOTENCY_KEY = ? AND UUID_FACTURA = ? FOR UPDATE');
        $query->execute([$result['queue_idempotency_key'], $result['uuid_factura']]);
        $successorQueue = $query->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($successorQueue)) {
            throw SifException::conflict('Correction queue unavailable for terminal resolution');
        }
        [$successor, $payload] = $this->immutableRecord($db, $successorQueue);
        $state = $payload['subsanation_state'] ?? null;
        if (!is_array($state) || !is_array($state['latest_terminal'] ?? null)) {
            throw SifException::conflict('Correction has no versioned terminal evidence');
        }
        $terminal = $state['latest_terminal'];
        if (($terminal['status'] ?? null) !== 'REJECTED'
            || ($terminal['queue_status'] ?? null) !== 'DEAD_LETTER') {
            return null; // Accepted originals and historical SENT rejections need no certificate.
        }
        $queueId = $this->positiveId($terminal['queue_id'] ?? null);
        $query = $db->prepare('SELECT * FROM fiscal_queue WHERE ID = ? FOR UPDATE');
        $query->execute([$queueId]);
        $predecessorQueue = $query->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($predecessorQueue) || $predecessorQueue['STATUS'] !== 'DEAD_LETTER') {
            throw SifException::conflict('Rejected predecessor changed before terminal resolution');
        }
        [$predecessor] = $this->immutableRecord($db, $predecessorQueue);
        $currentProof = (new FiscalSubsanationAeatState())->terminalProof($db, $predecessor, $predecessorQueue, false);
        $this->same($currentProof, $terminal, 'Terminal evidence changed before correction commit');
        $existing = $db->prepare("SELECT UUID_EVENT FROM sif_audit_event
            WHERE ACTION = ? AND RESOURCE_TYPE = 'FISCAL_QUEUE' AND RESOURCE_ID = ? LIMIT 2");
        $existing->execute([self::ACTION, (string) $queueId]);
        if ($existing->fetch(\PDO::FETCH_ASSOC) !== false) {
            throw SifException::conflict('Rejected predecessor already has a terminal resolution certificate');
        }
        $changeset = [
            'contract' => self::CONTRACT,
            'predecessor' => $this->identity($predecessorQueue, $predecessor),
            'successor' => $this->identity($successorQueue, $successor),
            'approval_event_uuid' => $approvalUuid,
            'execution_event_uuid' => $executionUuid,
            'proof_sha256' => $this->digest($state),
        ];
        (new SifAuditEventRepository())->append($db, [
            'request_id' => $actor['request_id'], 'correlation_id' => $actor['request_id'],
            'causation_id' => $approvalUuid, 'action' => self::ACTION, 'result' => 'SUCCEEDED',
            'resource_type' => 'FISCAL_QUEUE', 'resource_id' => (string) $queueId,
            'source_environment' => $environment, 'source_channel' => 'INTERNAL_API',
            'actor_type' => 'HUMAN', 'actor_id' => $actor['actor_id'],
            'actor_role' => $actor['fiscal_record_execution_role'],
            'before_hash' => $predecessor['HASH_FACT'], 'after_hash' => $successor['HASH_FACT'],
            'reason_code' => 'APPROVED_CORRECTION_QUEUED', 'changeset' => $changeset,
        ]);
        // An incomplete certificate must roll back the same record/queue/audit transaction.
        return $this->assertForQueue($db, $predecessorQueue);
    }

    /** SQL failures propagate; missing or inconsistent evidence keeps the head blocked. */
    public function verified(\PDO $db, array $queue): ?array
    {
        if (($queue['STATUS'] ?? null) !== 'DEAD_LETTER') {
            return null;
        }
        try {
            return $this->assertForQueue($db, $queue);
        } catch (\PDOException $exception) {
            throw $exception;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Read-only verification, also used inside the queue claim transaction.
     * Does not lock an invoice/record after taking a queue lock, reopen jobs,
     * close incidents, clear flow state, or mutate any historical evidence.
     */
    public function assertForQueue(\PDO $db, array $queue): array
    {
        if (($queue['STATUS'] ?? null) !== 'DEAD_LETTER') {
            throw SifException::conflict('Terminal certificate only applies to a rejected dead letter');
        }
        $queueId = $this->positiveId($queue['ID'] ?? null);
        $query = $db->prepare("SELECT * FROM sif_audit_event
            WHERE ACTION = ? AND RESOURCE_TYPE = 'FISCAL_QUEUE' AND RESOURCE_ID = ?
            ORDER BY ID LIMIT 2");
        $query->execute([self::ACTION, (string) $queueId]);
        $certificates = $query->fetchAll(\PDO::FETCH_ASSOC);
        if (count($certificates) !== 1) {
            throw SifException::conflict('Terminal resolution certificate is missing or ambiguous');
        }
        $certificate = $certificates[0];
        $this->humanEvent($certificate, self::ACTION, 'FISCAL_QUEUE', (string) $queueId);
        $data = $this->decode($certificate['CHANGESET_JSON'] ?? null);
        if (($data['contract'] ?? null) !== self::CONTRACT) {
            throw SifException::conflict('Unknown terminal resolution contract');
        }
        [$predecessor, $oldPayload] = $this->immutableRecord($db, $queue);
        if (($predecessor['ESTAT_AEAT'] ?? null) !== 'REJECTED') {
            throw SifException::conflict('Technical dead letters cannot be resolved by a fiscal correction');
        }
        $this->same($data['predecessor'] ?? null, $this->identity($queue, $predecessor),
            'Terminal certificate predecessor does not match');
        $successorQueueId = $this->positiveId($data['successor']['queue_id'] ?? null);
        if ($successorQueueId <= $queueId) {
            throw SifException::conflict('Correction must follow the rejected queue item');
        }
        $query = $db->prepare('SELECT * FROM fiscal_queue WHERE ID = ?');
        $query->execute([$successorQueueId]);
        $successorQueue = $query->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($successorQueue)
            || ($successorQueue['UUID_FACTURA'] ?? null) !== $queue['UUID_FACTURA']
            || !in_array($successorQueue['STATUS'] ?? null,
                ['PENDING', 'PROCESSING', 'RETRY', 'REVIEW', 'SENT', 'DEAD_LETTER'], true)) {
            throw SifException::conflict('Terminal certificate correction queue is unavailable');
        }
        [$successor, $payload] = $this->immutableRecord($db, $successorQueue);
        $this->same($data['successor'] ?? null, $this->identity($successorQueue, $successor),
            'Terminal certificate successor does not match');
        if ($successor['TIPUS_REGISTRE'] !== 'SUBSANACIO'
            || ($payload['record_type'] ?? null) !== 'SUBSANACIO'
            || $this->positiveId($successor['FISCAL_ORDER']) <= $this->positiveId($predecessor['FISCAL_ORDER'])
            || !hash_equals((string) $predecessor['HASH_FACT'], (string) ($certificate['BEFORE_HASH'] ?? ''))
            || !hash_equals((string) $successor['HASH_FACT'], (string) ($certificate['AFTER_HASH'] ?? ''))) {
            throw SifException::conflict('Terminal certificate immutable hashes or ordering do not match');
        }
        $previous = $payload['previous_record'] ?? [];
        if ($this->positiveId($previous['id'] ?? null) !== $this->positiveId($predecessor['ID'])
            || $this->positiveId($previous['fiscal_order'] ?? null) !== $this->positiveId($predecessor['FISCAL_ORDER'])
            || ($previous['tipus_registre'] ?? null) !== $predecessor['TIPUS_REGISTRE']
            || ($previous['estat_aeat'] ?? null) !== 'REJECTED'
            || !hash_equals((string) $predecessor['HASH_FACT'], (string) ($previous['hash'] ?? ''))) {
            throw SifException::conflict('Correction does not reference the exact rejected invoice record');
        }
        $state = $payload['subsanation_state'] ?? null;
        if (!is_array($state) || ($state['protocol_version'] ?? null) !== 'UC031_AEAT_STATE_V2'
            || !is_array($state['latest_terminal'] ?? null)
            || !hash_equals($this->digest($state), (string) ($data['proof_sha256'] ?? ''))) {
            throw SifException::conflict('Terminal resolution proof is missing or altered');
        }
        $previousState = $predecessor;
        $previousState['QUEUE_STATUS'] = $queue['STATUS'];
        $previousState['QUEUE_ATTEMPTS'] = (int) $queue['ATTEMPTS'];
        $currentState = (new FiscalSubsanationAeatState())->resolveTerminalPrefix(
            $db, ['UUID_FACTURA' => $queue['UUID_FACTURA']], $previousState
        );
        // Revalidate every terminal anchor that established remote presence,
        // stopping at the predecessor; later correction deliveries are valid
        // changes and do not invalidate this immutable approval.
        $this->same($currentState, array_intersect_key($state, $currentState),
            'Terminal history no longer matches the approved correction');
        $flags = $payload['aeat']['record'] ?? [];
        $presence = $state['remote_presence'] ?? null;
        if (($flags['Subsanacion'] ?? null) !== 'S'
            || !in_array($presence, ['EXISTS', 'ABSENT'], true)
            || ($flags['RechazoPrevio'] ?? null) !== ($presence === 'ABSENT' ? 'X' : 'S')) {
            throw SifException::conflict('Terminal correction flags do not match its authoritative proof');
        }
        $query = $db->prepare('SELECT * FROM factura_registre_control WHERE FACTURA_REGISTRE_ID = ?');
        $query->execute([$successor['ID']]);
        $control = $query->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($control) || ($control['RECORD_ACTION'] ?? null) !== 'SUBSANACIO'
            || ($control['CORRECTION_KIND'] ?? null) !== ($payload['subsanation_kind'] ?? null)
            || (int) ($control['REJECTION_PREVIOUS'] ?? -1) !== 1
            || (int) ($control['WITHOUT_PREVIOUS_RECORD'] ?? -1) !== ($presence === 'ABSENT' ? 1 : 0)
            || !hash_equals(hash('sha256', (new XmlCodec())->request($payload['aeat'])),
                (string) ($control['XML_HASH'] ?? ''))) {
            throw SifException::conflict('Terminal correction control is inconsistent');
        }
        $approvalUuid = $data['approval_event_uuid'] ?? null;
        $executionUuid = $data['execution_event_uuid'] ?? null;
        if (!is_string($approvalUuid) || !is_string($executionUuid)
            || $approvalUuid !== ($certificate['CAUSATION_ID'] ?? null)
            || $approvalUuid !== ($payload['uc074_classification_event_uuid'] ?? null)) {
            throw SifException::conflict('Terminal certificate approval reference is inconsistent');
        }
        $approval = $this->event($db, $approvalUuid);
        $execution = $this->event($db, $executionUuid);
        $this->humanEvent($approval, 'FISCAL_CORRECTION_CLASSIFIED', 'FACTURA', $queue['UUID_FACTURA']);
        $this->humanEvent($execution, 'FISCAL_SUBSANATION_EXECUTED', 'FACTURA', $queue['UUID_FACTURA']);
        if (($execution['CAUSATION_ID'] ?? null) !== $approvalUuid
            || $approval['SOURCE_ENVIRONMENT'] !== $execution['SOURCE_ENVIRONMENT']
            || $execution['SOURCE_ENVIRONMENT'] !== $certificate['SOURCE_ENVIRONMENT']
            || $execution['ACTOR_ID'] !== $certificate['ACTOR_ID']
            || $execution['ACTOR_ROLE'] !== $certificate['ACTOR_ROLE']) {
            throw SifException::conflict('Terminal certificate execution provenance is inconsistent');
        }
        $decision = $this->decode($approval['CHANGESET_JSON']);
        $input = $decision['approved_record_input'] ?? null;
        if (!is_array($input) || ($decision['classification']['decision'] ?? null) !== 'REGISTER_SUBSANATION'
            || ($decision['classification']['record_type'] ?? null) !== 'SUBSANACIO'
            || !hash_equals((new FiscalRecordUc074Fingerprint())->calculate('SUBSANACIO', $input),
                (string) ($decision['request_fingerprint'] ?? ''))) {
            throw SifException::conflict('Terminal correction approval is not authoritative');
        }
        $this->same($input['subsanation_source'] ?? null, $payload['subsanation_source'] ?? null,
            'Terminal correction source differs from its approval');
        $this->same($input['subsanation_state'] ?? null, $state,
            'Terminal correction proof differs from its approval');
        if (($input['subsanation_kind'] ?? null) !== ($payload['subsanation_kind'] ?? null)) {
            throw SifException::conflict('Terminal correction mode differs from its approval');
        }
        $input['classification_event_uuid'] = $approvalUuid;
        if (!hash_equals($this->digest(['invoice' => $queue['UUID_FACTURA'], 'type' => 'SUBSANACIO', 'input' => $input]),
            (string) ($payload['request_hash'] ?? ''))) {
            throw SifException::conflict('Terminal correction command hash differs from its approval');
        }
        $executed = $this->decode($execution['CHANGESET_JSON']);
        $recorded = $executed['fiscal_record'] ?? [];
        if (($executed['classification_event_uuid'] ?? null) !== $approvalUuid
            || ($recorded['uuid_factura'] ?? null) !== $queue['UUID_FACTURA']
            || ($recorded['record_type'] ?? null) !== 'SUBSANACIO'
            || $this->positiveId($recorded['fiscal_order'] ?? null) !== $this->positiveId($successor['FISCAL_ORDER'])
            || ($recorded['hash'] ?? null) !== $successor['HASH_FACT']
            || ($recorded['queue_idempotency_key'] ?? null) !== $successorQueue['IDEMPOTENCY_KEY']) {
            throw SifException::conflict('Terminal correction execution result is inconsistent');
        }
        return [
            'certificate_uuid' => $certificate['UUID_EVENT'], 'contract' => self::CONTRACT,
            'state' => 'APPROVED_CORRECTION_QUEUED',
            'predecessor_queue_id' => $queueId, 'successor_queue_id' => $successorQueueId,
            'successor_record_id' => $this->positiveId($successor['ID']),
            'successor_fiscal_order' => $this->positiveId($successor['FISCAL_ORDER']),
            'successor_queue_status' => $successorQueue['STATUS'],
            'successor_aeat_status' => $successor['ESTAT_AEAT'],
            'approval_event_uuid' => $approvalUuid, 'execution_event_uuid' => $executionUuid,
        ];
    }

    private function immutableRecord(\PDO $db, array $queue): array
    {
        $payload = $this->decode($queue['PAYLOAD_JSON'] ?? null);
        $order = $this->positiveId($payload['fiscal_order'] ?? null);
        $query = $db->prepare('SELECT * FROM factura_registres WHERE UUID_FACTURA = ? AND FISCAL_ORDER = ? LIMIT 2');
        $query->execute([$queue['UUID_FACTURA'], $order]);
        $rows = $query->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            throw SifException::conflict('Terminal certificate registration is missing or ambiguous');
        }
        $record = $rows[0];
        $frozen = $this->decode($record['PAYLOAD_JSON']);
        $this->same($payload, $frozen, 'Terminal certificate queue differs from the immutable payload');
        if (($payload['uuid_factura'] ?? null) !== $queue['UUID_FACTURA']
            || !hash_equals((string) $record['HASH_FACT'],
                (new HashCalculator())->calculate($frozen, $record['HASH_FACT_ANT'] ?? null))) {
            throw SifException::conflict('Terminal certificate registration identity or hash is invalid');
        }
        return [$record, $frozen];
    }

    private function identity(array $queue, array $record): array
    {
        return ['queue_id' => $this->positiveId($queue['ID']),
            'record_id' => $this->positiveId($record['ID']),
            'fiscal_order' => $this->positiveId($record['FISCAL_ORDER']),
            'uuid_factura' => (string) $record['UUID_FACTURA'], 'hash_fact' => (string) $record['HASH_FACT']];
    }

    private function event(\PDO $db, string $uuid): array
    {
        $query = $db->prepare('SELECT * FROM sif_audit_event WHERE UUID_EVENT = ? LIMIT 1');
        $query->execute([$uuid]);
        $row = $query->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict('Terminal certificate audit dependency is missing');
        }
        return $row;
    }

    private function humanEvent(array $event, string $action, string $type, string $id): void
    {
        if (($event['ACTION'] ?? null) !== $action || ($event['RESULT'] ?? null) !== 'SUCCEEDED'
            || ($event['RESOURCE_TYPE'] ?? null) !== $type || ($event['RESOURCE_ID'] ?? null) !== $id
            || !in_array($event['ACTOR_TYPE'] ?? null, ['HUMAN', 'INTERNAL_USER'], true)
            || trim((string) ($event['ACTOR_ID'] ?? '')) === ''
            || trim((string) ($event['ACTOR_ROLE'] ?? '')) === ''
            || trim((string) ($event['SOURCE_ENVIRONMENT'] ?? '')) === ''
            || ($event['SOURCE_CHANNEL'] ?? null) !== 'INTERNAL_API') {
            throw SifException::conflict('Terminal certificate requires successful authenticated audit events');
        }
    }

    private function decode(mixed $raw): array
    {
        if (!is_string($raw)) {
            throw SifException::conflict('Terminal certificate JSON is unavailable');
        }
        $value = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($value)) {
            throw SifException::conflict('Terminal certificate JSON is not an object');
        }
        return $value;
    }

    private function same(mixed $left, mixed $right, string $message): void
    {
        if (!is_array($left) || !is_array($right)
            || !hash_equals($this->digest($left), $this->digest($right))) {
            throw SifException::conflict($message);
        }
    }

    private function digest(array $value): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash($value);
    }

    private function positiveId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1) {
            throw SifException::conflict('Invalid terminal resolution identifier');
        }
        $digits = (string) $value;
        $limit = (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($limit)
            || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            throw SifException::conflict('Terminal resolution identifier overflow');
        }
        return (int) $digits;
    }
}
