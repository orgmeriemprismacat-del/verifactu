<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\{BatchResponseParser, BatchTwentyPolicy, BatchXmlCodec, EvidenceVerifier, SoapTransport, XmlCodec};
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\{AeatSubmissionAttemptRepository, FiscalQueueRepository, IncidentRepository, OperationalEventRepository};

/**
 * Explicitly operator-authorized, DEV/AEAT-TEST-only recovery of a completed
 * batch SOAP response whose terminal SQL transaction was not acknowledged.
 *
 * No AEAT network I/O and no automatic resend. All members of the original
 * envelope must be verified before one atomic reconciliation transaction.
 */
final class AeatBatch20RecoveryService
{
    private const REASON = 'AEAT_BATCH_TERMINAL_COMMIT_REQUIRES_REVIEW';

    public function __construct(private \PDO $db, private string $evidenceDirectory)
    {
    }

    public function recover(
        int $queueId,
        string $attemptUuid,
        string $expectedResponseSha256,
        string $expectedCsv,
        string $actorId
    ): array {
        $attemptUuid = strtolower(trim($attemptUuid));
        $expectedResponseSha256 = strtolower(trim($expectedResponseSha256));
        $expectedCsv = trim($expectedCsv);
        $actorId = trim($actorId);
        if ($queueId < 1
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $attemptUuid) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $expectedResponseSha256) !== 1
            || preg_match('/^[A-Za-z0-9-]{6,120}$/D', $expectedCsv) !== 1
            || $actorId === '' || strlen($actorId) > 120
        ) {
            throw new \InvalidArgumentException('Invalid manual AEAT batch recovery attestation.');
        }
        if (getenv('SIF_ENV') !== 'development' || getenv('SIF_AEAT_MODE') !== 'test') {
            throw new \RuntimeException('AEAT batch recovery is DEV/TEST only.');
        }
        $schema = $this->db->query('SELECT DATABASE()');
        if (!$schema instanceof \PDOStatement || $schema->fetchColumn() !== 'sif_dev') {
            throw new \RuntimeException('AEAT batch recovery must use sif_dev.');
        }
        $lockName = 'prisma-aeat-' . substr(hash('sha256', 'sif_dev'), 0, 40);
        $stmt = $this->db->prepare('SELECT GET_LOCK(?, 0)');
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$lockName])) {
            throw new \RuntimeException('AEAT recovery advisory lock unavailable.');
        }
        if ((int) $stmt->fetchColumn() !== 1) {
            return ['ok' => false, 'status' => 'BATCH20_RECOVERY_BUSY', 'processed' => 0];
        }
        try {
            return $this->recoverUnderLock(
                $queueId, $attemptUuid, $expectedResponseSha256, $expectedCsv, $actorId
            );
        } finally {
            $release = $this->db->prepare('SELECT RELEASE_LOCK(?)');
            if (!$release instanceof \PDOStatement || !$release->execute([$lockName])
                || (int) $release->fetchColumn() !== 1) {
                throw new \RuntimeException('AEAT batch recovery lock release unconfirmed.');
            }
        }
    }

    private function recoverUnderLock(
        int $queueId,
        string $attemptUuid,
        string $expectedHash,
        string $expectedCsv,
        string $actorId
    ): array {
        return (new TransactionRunner($this->db))->run(function (\PDO $db) use (
            $queueId, $attemptUuid, $expectedHash, $expectedCsv, $actorId
        ): array {
            $queue = new FiscalQueueRepository();
            $head = $queue->headForWorker($db);
            if (!is_array($head) || (int) $head['ID'] !== $queueId) {
                throw new \RuntimeException('Requested recovery is not the current fiscal FIFO head.');
            }
            $selected = $queue->reviewForUpdate($db, $queueId);
            if (($selected['LAST_ERROR'] ?? null) !== self::REASON) {
                throw new \RuntimeException('AEAT queue is not held for the expected batch terminal error.');
            }

            $chosen = $db->prepare(
                'SELECT ID, REQUEST_HASH, STATUS FROM aeat_submission_attempt
                 WHERE FISCAL_QUEUE_ID = ? AND UUID_ATTEMPT = ? LIMIT 1 FOR UPDATE'
            );
            $chosen->execute([$queueId, $attemptUuid]);
            $seed = $chosen->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($seed) || $seed['STATUS'] !== 'UNCERTAIN'
                || !is_string($seed['REQUEST_HASH'])
                || preg_match('/^[a-f0-9]{64}$/D', $seed['REQUEST_HASH']) !== 1) {
                throw new \RuntimeException('Selected UNCERTAIN AEAT attempt is missing or ambiguous.');
            }

            // Every batch member journals the exact same original SOAP hash.
            // A prior replay or another attempt with that hash fails closed.
            $group = $db->prepare(
                'SELECT a.*, q.STATUS AS QUEUE_STATUS, q.LAST_ERROR AS QUEUE_LAST_ERROR
                 FROM aeat_submission_attempt a
                 JOIN fiscal_queue q ON q.ID = a.FISCAL_QUEUE_ID
                 WHERE a.REQUEST_HASH = ?
                 ORDER BY a.ID ASC LIMIT 21 FOR UPDATE'
            );
            $group->execute([$seed['REQUEST_HASH']]);
            $attempts = $group->fetchAll(\PDO::FETCH_ASSOC);
            $count = count($attempts);
            if ($count < 1 || $count > BatchTwentyPolicy::TARGET) {
                throw new \RuntimeException('Ambiguous AEAT submission batch membership.');
            }

            $verifier = new EvidenceVerifier();
            $items = [];
            $members = [];
            $originalRequest = null;
            $originalResponse = null;
            $selectedSeen = false;
            foreach ($attempts as $index => $attempt) {
                if ($attempt['STATUS'] !== 'UNCERTAIN'
                    || $attempt['QUEUE_STATUS'] !== 'REVIEW'
                    || $attempt['QUEUE_LAST_ERROR'] !== self::REASON
                    || (string) $attempt['ENVIRONMENT'] !== 'preproduction'
                    || (string) $attempt['ENDPOINT_CODE'] !== 'AEAT_WORKER'
                    || trim((string) ($attempt['RELEASE_ID'] ?? '')) !== ''
                ) {
                    throw new \RuntimeException('Mixed or unreviewed AEAT batch state.');
                }
                if ((int) $attempt['FISCAL_QUEUE_ID'] === $queueId
                    && hash_equals((string) $attempt['UUID_ATTEMPT'], $attemptUuid)) {
                    $selectedSeen = true;
                }
                $queueItem = $queue->reviewForUpdate($db, (int) $attempt['FISCAL_QUEUE_ID']);
                AeatLatestSubmissionAttemptGuard::assertLatest(
                    $db, (int) $attempt['FISCAL_QUEUE_ID'], $attempt
                );
                $payload = json_decode((string) ($queueItem['PAYLOAD_JSON'] ?? ''), true);
                if (!is_array($payload) || !is_int($payload['fiscal_order'] ?? null)
                    || !is_array($payload['aeat'] ?? null)
                    || !is_array($payload['aeat']['record'] ?? null)) {
                    throw new \RuntimeException('AEAT batch frozen payload is invalid.');
                }
                AeatReconciliationRecordGuard::assertBound($db, $queue, $queueItem, $attempt, $payload);

                $proof = $verifier->readVerifiedPair(
                    $this->evidenceDirectory, (string) $attempt['EVIDENCE_ID']
                );
                if ((int) ($proof['batch_size'] ?? 0) !== $count
                    || !is_int($proof['batch_index'] ?? null)
                    || $proof['batch_index'] !== $index
                    || (string) ($proof['fiscal_order'] ?? '') !== (string) $payload['fiscal_order']
                    || !hash_equals((string) $attempt['UUID_ATTEMPT'],
                        (string) ($proof['submission_attempt_uuid'] ?? ''))
                    || !hash_equals((string) ($payload['aeat']['record']['Huella'] ?? ''),
                        (string) ($proof['record_hash'] ?? ''))
                    || ($proof['environment'] ?? null) !== 'preproduction'
                    || ($proof['aeat_transport_mode'] ?? null) !== 'test'
                    || ($proof['endpoint'] ?? null) !== SoapTransport::TEST_ENDPOINT
                    || ($proof['release_id'] ?? null) !== null
                    || ($proof['response_http_status'] ?? null) !== 200
                    || !hash_equals($expectedHash, (string) ($proof['response_sha256'] ?? ''))
                    || !hash_equals((string) $seed['REQUEST_HASH'],
                        (string) ($proof['request_sha256'] ?? ''))
                ) {
                    throw new \RuntimeException('AEAT batch evidence does not bind to the selected attempt.');
                }
                if ($originalRequest !== null
                    && ($proof['request_xml'] !== $originalRequest
                        || $proof['response_xml'] !== $originalResponse)) {
                    throw new \RuntimeException('AEAT batch members do not share the original response.');
                }
                $originalRequest = $proof['request_xml'];
                $originalResponse = $proof['response_xml'];
                $items[] = ['fiscal_order' => $payload['fiscal_order'], 'aeat' => $payload['aeat']];
                $members[] = ['attempt' => $attempt, 'queue' => $queueItem, 'item' => $payload['aeat']];
            }
            if (!$selectedSeen) {
                throw new \RuntimeException('The selected AEAT attempt is not part of the verified batch.');
            }
            (new BatchTwentyPolicy())->assertEnvelope($items);
            $canonicalXml = (new BatchXmlCodec())->request($items);
            if (!hash_equals((string) $seed['REQUEST_HASH'], hash('sha256', $canonicalXml))
                || !hash_equals($canonicalXml, (string) $originalRequest)) {
                throw new \RuntimeException('Original SOAP is not the journaled fiscal batch.');
            }
            $parsed = (new BatchResponseParser())->parse((string) $originalResponse, $items);
            if (!hash_equals($expectedCsv, (string) ($parsed['csv'] ?? ''))
                || count($parsed['lines'] ?? []) !== $count) {
                throw new \RuntimeException('Manually attested AEAT CSV does not match the verified response.');
            }

            $attemptRepo = new AeatSubmissionAttemptRepository('preproduction');
            $incidents = new IncidentRepository();
            $accepted = $withErrors = $rejected = 0;
            foreach ($members as $index => $member) {
                $entry = $member['attempt'];
                $line = $parsed['lines'][$index];
                if (($line['fiscal_order'] ?? null) !== $items[$index]['fiscal_order']
                    || !in_array($line['status'] ?? null,
                        ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'], true)) {
                    throw new \RuntimeException('AEAT batch reply does not match its frozen member.');
                }
                $status = $line['status'];
                $response = $line['response'];
                $response['evidence_id'] = $entry['EVIDENCE_ID'];
                $response['response_sha256'] = $expectedHash;
                $response['evidence_response_sha256'] = $expectedHash;
                $response['evidence_http_status'] = 200;
                $attemptRepo->anchorEvidenceResponse(
                    $db, (string) $entry['UUID_ATTEMPT'],
                    (string) $entry['EVIDENCE_ID'], $expectedHash, 200
                );
                $attemptRepo->completeUncertainFromEvidence(
                    $db, (string) $entry['UUID_ATTEMPT'], (string) $entry['EVIDENCE_ID'],
                    $status, $response
                );
                $incidents->resolveAeatQueueReview(
                    $db, (string) $member['queue']['UUID_FACTURA'],
                    (int) $member['queue']['ID']
                );
                $queue->reconcileReview(
                    $db, $member['queue'], $status, $response,
                    (new XmlCodec())->request($member['item'])
                );
                (new OperationalEventRepository(new UuidGenerator()))->append($db, [
                    'operation_type' => 'AEAT_BATCH20_RECONCILE',
                    'source_type' => 'FISCAL_QUEUE',
                    'source_id' => (string) $member['queue']['ID'],
                    'uuid_factura' => (string) $member['queue']['UUID_FACTURA'],
                    'fiscal_impact' => 'STATE_UPDATE',
                    'economic_impact' => 'NONE',
                    'status' => 'COMPLETED',
                    'reason_code' => 'AEAT_EVIDENCE_RECONCILED',
                    'before_snapshot' => [
                        'attempt_uuid' => (string) $entry['UUID_ATTEMPT'],
                        'attempt_status' => 'UNCERTAIN',
                        'queue_status' => 'REVIEW',
                        'request_sha256' => (string) $seed['REQUEST_HASH'],
                    ],
                    'after_snapshot' => [
                        'queue_status' => $status === 'REJECTED' ? 'DEAD_LETTER' : 'SENT',
                        'aeat_status' => $status,
                        'response_sha256' => $expectedHash,
                    ],
                    'actor_type' => 'USER',
                    'actor_id' => $actorId,
                    'actor_role' => 'DEVELOPER',
                    'source_channel' => 'SIF_CRON_MANUAL',
                    'correlation_id' => 'AEAT-BATCH20-RECOVERY:' . $entry['UUID_ATTEMPT'],
                    'occurred_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                ]);
                if ($status === 'ACCEPTED') ++$accepted;
                elseif ($status === 'ACCEPTED_WITH_ERRORS') ++$withErrors;
                else ++$rejected;
            }

            // Clear a persistent HOLD only after the whole package is
            // reconciled. Never send an additional SOAP in this recovery run.
            $wait = $parsed['flow_wait_seconds'] ?? null;
            if (!is_int($wait) || $wait < 0 || $wait > 999999) {
                throw new \RuntimeException('AEAT recovery has invalid remote flow control.');
            }
            $next = $db->prepare(
                'UPDATE aeat_worker_state
                 SET NEXT_SEND_AT = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE ID = 1'
            );
            if (!$next instanceof \PDOStatement || !$next->execute([max(60, $wait)])
                || $next->rowCount() !== 1) {
                throw new \RuntimeException('AEAT recovery flow clock was not updated.');
            }
            return [
                'ok' => true, 'status' => 'BATCH20_RECOVERED_NO_RESEND',
                'processed' => 0, 'reconciled' => $count, 'batch_limit' => 20,
                'accepted' => $accepted, 'accepted_with_errors' => $withErrors,
                'rejected' => $rejected,
            ];
        });
    }
}
