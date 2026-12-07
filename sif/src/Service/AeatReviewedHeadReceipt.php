<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Append-only review evidence; no queue state is rewritten or inferred from an incident. */
final class AeatReviewedHeadReceipt
{
    public const ACTION = 'AEAT_REJECTED_HEAD_REVIEWED';

    public function find(\PDO $db, int $headId): ?array
    {
        $stmt = $db->prepare("SELECT * FROM sif_audit_event
            WHERE ACTION = 'AEAT_REJECTED_HEAD_REVIEWED' AND RESOURCE_TYPE = 'FISCAL_QUEUE'
              AND RESOURCE_ID = ? ORDER BY ID LIMIT 2");
        if ($stmt === false || $stmt->execute([(string) $headId]) !== true) {
            throw SifException::unavailable('Rejected-head receipt lookup failed');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) return null;
        if (count($rows) !== 1) throw SifException::conflict('Rejected-head review evidence is ambiguous');
        return $this->decode($rows[0], $headId);
    }

    public function findByCommand(\PDO $db, string $commandId): ?array
    {
        $stmt = $db->prepare("SELECT * FROM sif_audit_event
            WHERE ACTION = 'AEAT_REJECTED_HEAD_REVIEWED' AND REQUEST_ID = ? ORDER BY ID LIMIT 2");
        if ($stmt === false || $stmt->execute([$commandId]) !== true) {
            throw SifException::unavailable('Rejected-head command lookup failed');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) return null;
        if (count($rows) !== 1 || !isset($rows[0]['RESOURCE_ID'])
            || !ctype_digit((string) $rows[0]['RESOURCE_ID']) || (int) $rows[0]['RESOURCE_ID'] < 1) {
            throw SifException::conflict('Rejected-head command identity is ambiguous');
        }
        return $this->decode($rows[0], (int) $rows[0]['RESOURCE_ID']);
    }

    public function verify(\PDO $db, array $head, array $receipt, array $context, bool $forUpdate = false): array
    {
        $data = $receipt['data'];
        // Scheduling/read models verify immutable evidence without acquiring
        // invoice or record locks after the queue lock. Initial human review
        // still uses the proof's explicit locking path before persistence.
        $proof = (new AeatRejectedHeadProof())->inspect($db, $head, $data['successor_queue_id'],
            $data['attempt_uuid'], $context, false, $forUpdate);
        if (!hash_equals($data['proof_fingerprint'], self::proofHash($proof))) {
            throw SifException::conflict('Rejected-head evidence no longer matches its immutable records');
        }
        return $receipt;
    }

    public static function proofHash(array $proof): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash(['proof' => $proof]);
    }

    public static function receiptHash(array $data): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash(['receipt' => $data]);
    }

    private function decode(array $event, int $headId): array
    {
        try { $data = json_decode((string) ($event['CHANGESET_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { $data = null; }
        if (!is_array($data) || ($data['contract_version'] ?? null) !== AeatRejectedHeadPolicy::VERSION
            || ($data['head_queue_id'] ?? null) !== $headId
            || !is_int($data['successor_queue_id'] ?? null) || $data['successor_queue_id'] <= $headId
            || !is_array($data['proof'] ?? null) || !is_array($data['reviewer'] ?? null)
            || !is_string($data['command_id'] ?? null) || !is_string($data['attempt_uuid'] ?? null)
            || !is_string($data['proof_fingerprint'] ?? null)
            || !is_string($data['request_fingerprint'] ?? null)
            || !is_string($data['reason'] ?? null) || strlen(trim($data['reason'])) < 12
            || strlen($data['reason']) > 2000
            || ($event['ACTION'] ?? null) !== self::ACTION || ($event['RESULT'] ?? null) !== 'SUCCEEDED'
            || ($event['RESOURCE_TYPE'] ?? null) !== 'FISCAL_QUEUE' || ($event['RESOURCE_ID'] ?? null) !== (string) $headId
            || ($event['ACTOR_TYPE'] ?? null) !== 'HUMAN' || ($event['SOURCE_CHANNEL'] ?? null) !== 'INTERNAL_API'
            || ($event['REQUEST_ID'] ?? null) !== $data['command_id']
            || ($event['CORRELATION_ID'] ?? null) !== 'AEAT-HEAD:' . $headId
            || ($event['CAUSATION_ID'] ?? null) !== $data['attempt_uuid']
            || ($event['ACTOR_ID'] ?? null) !== ($data['reviewer']['actor_id'] ?? null)
            || ($event['ACTOR_ROLE'] ?? null) !== ($data['reviewer']['actor_role'] ?? null)
            || !is_string($event['ACTOR_ID'] ?? null) || trim($event['ACTOR_ID']) === ''
            || strlen($event['ACTOR_ID']) > 120 || trim($event['ACTOR_ID']) !== $event['ACTOR_ID']
            || preg_match('/[\x00-\x1F\x7F]/', $event['ACTOR_ID']) === 1
            || !is_string($event['ACTOR_ROLE'] ?? null)
            || preg_match('/^[A-Z0-9_.:-]{1,80}$/D', $event['ACTOR_ROLE']) !== 1
            || ($event['SOURCE_ENVIRONMENT'] ?? null) !== strtoupper((string) ($data['proof']['source_environment'] ?? ''))
            || !is_string($event['UUID_EVENT'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $event['UUID_EVENT']) !== 1
            || !is_string($event['BEFORE_HASH'] ?? null) || !is_string($event['AFTER_HASH'] ?? null)
            || !hash_equals(self::proofHash($data['proof']), $data['proof_fingerprint'])
            || !hash_equals($data['proof_fingerprint'], $event['BEFORE_HASH'])
            || !hash_equals(self::receiptHash($data), $event['AFTER_HASH'])) {
            throw SifException::conflict('Rejected-head review receipt is inconsistent');
        }
        $reviewRequestId = $data['reviewer']['request_id'] ?? null;
        if (!is_string($reviewRequestId)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $reviewRequestId) !== 1
            || ($data['proof']['version'] ?? null) !== AeatRejectedHeadPolicy::VERSION
            || ($data['proof']['head_queue_id'] ?? null) !== $headId
            || ($data['proof']['successor_queue_id'] ?? null) !== $data['successor_queue_id']
            || ($data['proof']['attempt_uuid'] ?? null) !== $data['attempt_uuid']) {
            throw SifException::conflict('Rejected-head receipt command context is invalid');
        }
        try {
            $command = AeatRejectedHeadReviewService::normalize(['action' => 'confirm',
                'head_queue_id' => $headId, 'successor_queue_id' => $data['successor_queue_id'],
                'attempt_uuid' => $data['attempt_uuid'], 'command_id' => $data['command_id'],
                'expected_fingerprint' => $data['proof_fingerprint'], 'reason' => $data['reason'], 'confirmed' => true]);
        } catch (SifException) {
            throw SifException::conflict('Rejected-head receipt has no valid confirmed command');
        }
        if (!hash_equals($data['request_fingerprint'], AeatRejectedHeadReviewService::requestHash($command, $event['ACTOR_ID']))) {
            throw SifException::conflict('Rejected-head receipt command fingerprint is inconsistent');
        }
        return ['event' => $event, 'data' => $data];
    }
}
