<?php

declare(strict_types=1);

namespace Prisma\Sif\Aeat;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\AeatSubmissionAttemptRepository;
use Prisma\Sif\Repository\FiscalQueueRepository;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\RectificationSourceAeatSendGuard;

/**
 * DEV-only candidate for a single SOAP package of up to 20 queue records.
 * The existing SerialWorker stays the authority/fallback and is unchanged.
 *
 * Uses the SAME GET_LOCK, NEXT_SEND_AT and immutable queue/attempt tables.
 * There is never a second AEAT HTTP call within one cron invocation.
 */
final class BatchSerialWorker
{
    public function __construct(
        private \PDO $db,
        private BatchSoapTransport $transport,
        private int $maxAttempts = 3
    ) {
        if ($maxAttempts < 1) {
            throw new \InvalidArgumentException('Invalid AEAT batch attempt limit.');
        }
    }

    public function runOnce(): array
    {
        if (!\Prisma\Sif\Service\FiscalRuntimeFlags::aeatEnabled()) {
            return ['ok' => true, 'status' => 'DISABLED', 'processed' => 0,
                'reason' => 'AEAT_SEND_DISABLED'];
        }
        if (getenv('SIF_ENV') !== 'development'
            || getenv('SIF_AEAT_MODE') !== 'test'
            || getenv('SIF_AEAT_BATCH20_DEV_ENABLED') !== '1'
            || getenv('SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED') !== '1') {
            return ['ok' => false, 'status' => 'BATCH20_DISABLED', 'processed' => 0];
        }
        $schema = $this->db->query('SELECT DATABASE()');
        if (!$schema instanceof \PDOStatement) {
            throw new \RuntimeException('AEAT batch database scope unavailable.');
        }
        $schemaName = $schema->fetchColumn();
        if ($schemaName !== 'sif_dev') {
            throw new \RuntimeException('AEAT batch must use sif_dev.');
        }
        $lock = 'prisma-aeat-' . substr(hash('sha256', $schemaName), 0, 40);
        $s = $this->db->prepare('SELECT GET_LOCK(?, 0)');
        if (!$s instanceof \PDOStatement || !$s->execute([$lock])) {
            throw new \RuntimeException('AEAT batch advisory lock unavailable.');
        }
        if ((int) $s->fetchColumn() !== 1) {
            return ['ok' => true, 'status' => 'WORKER_BUSY', 'processed' => 0];
        }
        try {
            return $this->underSerialLock();
        } finally {
            $release = $this->db->prepare('SELECT RELEASE_LOCK(?)');
            if (!$release instanceof \PDOStatement || !$release->execute([$lock])) {
                throw new \RuntimeException('AEAT batch advisory lock release unconfirmed.');
            }
        }
    }

    private function underSerialLock(): array
    {
        $this->db->exec('INSERT IGNORE INTO aeat_worker_state (ID) VALUES (1)');
        $state = $this->db->query(
            'SELECT NEXT_SEND_AT, (NEXT_SEND_AT IS NULL OR NEXT_SEND_AT <= NOW()) AS READY
             FROM aeat_worker_state WHERE ID = 1'
        );
        $flow = $state instanceof \PDOStatement ? $state->fetch(\PDO::FETCH_ASSOC) : false;
        if (!is_array($flow)) {
            throw new \RuntimeException('AEAT batch flow clock unavailable.');
        }
        if ((string) ($flow['NEXT_SEND_AT'] ?? '') === '9999-12-31 23:59:59') {
            return ['ok' => false, 'status' => 'FLOW_CONTROL_HOLD_REQUIRES_REVIEW', 'processed' => 0];
        }
        if ((int) $flow['READY'] !== 1) {
            return ['ok' => true, 'status' => 'WAIT', 'processed' => 0];
        }
        $queue = new FiscalQueueRepository();
        $attemptRepo = new AeatSubmissionAttemptRepository('preproduction');
        $tx = new TransactionRunner($this->db);
        $batchPolicy = new BatchTwentyPolicy();
        try {
            $batch = $tx->run(function (\PDO $db) use ($queue, $attemptRepo, $batchPolicy): array {
                $claims = [];
                $items = [];
                $payloads = [];
                $cursor = null;
                $integrity = new PayloadIdempotencyValidator();
                $rectification = new \Prisma\Sif\Service\RectificationSourceAeatSendGuard();
                for ($i = 0; $i < BatchTwentyPolicy::TARGET; ++$i) {
                    $head = $queue->headForWorker($db, $cursor);
                    if ($head === null
                        || !in_array((string) $head['STATUS'], ['PENDING', 'RETRY'], true)
                        || (int) $head['ATTEMPTS'] >= $this->maxAttempts
                        || (int) $head['IS_DUE'] !== 1) {
                        break;
                    }
                    $payload = json_decode((string) ($head['PAYLOAD_JSON'] ?? ''), true);
                    if (!is_array($payload) || !is_int($payload['fiscal_order'] ?? null)
                        || !is_array($payload['aeat'] ?? null)) {
                        throw new \RuntimeException('AEAT batch queue payload invalid.');
                    }
                    $new = ['fiscal_order' => $payload['fiscal_order'], 'aeat' => $payload['aeat']];
                    try {
                        $batchPolicy->assertEnvelope([...$items, $new]);
                    } catch (\InvalidArgumentException $error) {
                        if ($items === []) {
                            throw $error; // First row must not be silently bypassed.
                        }
                        break; // Never skip a different header/issuer or unsafe row.
                    }

                    // Preflight any original/rectificativa dependency before
                    // claiming the next row. No future accepted result is
                    // presumed by virtue of sharing the same SOAP package.
                    try {
                        $rectification->assertSendable($db, (string) $head['UUID_FACTURA']);
                    } catch (\Throwable $error) {
                        if ($items === []) {
                            throw $error;
                        }
                        break;
                    }
                    $claim = $queue->claimNext($db, $this->maxAttempts, $cursor);
                    if ($claim === null || (int) $claim['ID'] !== (int) $head['ID']) {
                        throw new \RuntimeException('AEAT batch FIFO claim changed.');
                    }
                    $queue->assertClaimOwnership($db, $claim);
                    $queue->assertImmutablePayload($db, $claim, $integrity);
                    $claims[] = $claim;
                    $items[] = $new;
                    $payloads[] = $payload;
                    $cursor = (int) $claim['ID'];
                }
                if ($items === []) {
                    return ['items' => [], 'claims' => [], 'attempts' => [], 'xml' => null];
                }
                // Build the FULL exact request before preassigning journal
                // attempts. A failure here rolls back every PROCESSING claim.
                $xml = (new BatchXmlCodec())->request($items);
                $attempts = [];
                foreach ($claims as $i => $claim) {
                    $attempts[] = $attemptRepo->begin($db, $claim, $payloads[$i], $xml);
                }
                return ['items' => $items, 'claims' => $claims,
                    'attempts' => $attempts, 'xml' => $xml];
            });
        } catch (\Throwable $error) {
            // No HTTP was attempted; TransactionRunner rolls back all claims.
            return ['ok' => false, 'status' => 'BATCH20_PREFLIGHT_BLOCKED',
                'processed' => 0, 'stage' => 'FISCAL_PREFLIGHT'];
        }

        if ($batch['items'] === []) {
            $head = $queue->headForWorker($this->db);
            return ['ok' => $head === null, 'status' => $head === null ? 'IDLE' : 'HEAD_NOT_SENDABLE',
                'processed' => 0];
        }
        $count = count($batch['items']);
        if ($count < 1 || $count > 20 || count($batch['claims']) !== $count
            || count($batch['attempts']) !== $count) {
            return $this->holdBatch($batch, 'AEAT_BATCH_INTERNAL_COUNT_INVALID');
        }

        try {
            // Durable HOLD BEFORE any HTTP. Unknown delivery may not reuse
            // the former 60-second deadline or retry a member automatically.
            $this->setFlowHold();
        } catch (\Throwable) {
            return $this->holdBatch($batch, 'AEAT_BATCH_FLOW_HOLD_FAILED');
        }
        try {
            $remote = $this->transport->send(
                $batch['items'], $batch['attempts'], $batch['xml']
            );
        } catch (\Throwable) {
            // Even a certified pre-send failure is held for explicit review
            // in this new DEV candidate. No implicit resubmit of 20 records.
            return $this->holdBatch($batch, 'AEAT_BATCH_DELIVERY_REQUIRES_REVIEW');
        }

        $flowOk = true;
        try {
            $wait = $remote['flow_wait_seconds'] ?? null;
            if (!is_int($wait) || $wait < 0 || $wait > 999999) {
                throw new \RuntimeException('AEAT batch returned invalid pacing.');
            }
            $this->setNextSendAt(max(60, $wait));
        } catch (\Throwable) {
            $flowOk = false; // Keep sentinel until explicit manual recovery.
        }
        if (!is_array($remote['lines'] ?? null)
            || count($remote['lines']) !== $count
            || !is_string($remote['request_xml'] ?? null)
            || !hash_equals(hash('sha256', $batch['xml']),
                hash('sha256', $remote['request_xml']))) {
            return $this->holdBatch($batch, 'AEAT_BATCH_REMOTE_RESULT_INVALID');
        }

        // Never write the full 20-invoice SOAP envelope into one invoice's
        // factura_registres.XML_PAYLOAD. That column is invoice-scoped and
        // may be consulted independently. Preserve only the corresponding
        // single-record XML in each row; the exact sent multi-record SOAP
        // remains in the per-attempt PRIVATE EvidenceStore request.xml.
        try {
            $individualXml = [];
            $singleCodec = new XmlCodec();
            foreach ($batch['items'] as $item) {
                $individualXml[] = $singleCodec->request($item['aeat']);
            }
            if (count($individualXml) !== $count) {
                throw new \RuntimeException('AEAT individual XML count mismatch.');
            }
        } catch (\Throwable) {
            return $this->holdBatch($batch, 'AEAT_BATCH_INVOICE_XML_REVIEW');
        }

        $terminalStep = 'BEGIN_TRANSACTION';
        try {
            // All lines commit atomically, including attempts, fiscal state
            // and rejection incidents; no partial success is invented.
            $tx->run(function (\PDO $db) use ($queue, $attemptRepo, $batch, $remote, $count, $individualXml, &$terminalStep): void {
                for ($i = 0; $i < $count; ++$i) {
                    $line = $remote['lines'][$i];
                    $response = $line['response'] ?? null;
                    $status = $line['status'] ?? null;
                    if (!is_array($response)
                        || !in_array($status, ['ACCEPTED','ACCEPTED_WITH_ERRORS','REJECTED'], true)
                        || ($line['fiscal_order'] ?? null) !== $batch['items'][$i]['fiscal_order']) {
                        throw new \RuntimeException('AEAT batch line/queue identity mismatch.');
                    }
                    $attempt = $batch['attempts'][$i];
                    $terminalStep = 'EVIDENCE_ANCHOR';
                    $attemptRepo->anchorEvidenceResponse(
                        $db,
                        $attempt['uuid_attempt'],
                        $attempt['evidence_id'],
                        (string) $response['response_sha256'],
                        (int) $response['evidence_http_status']
                    );
                    $terminalStep = 'ATTEMPT_COMPLETE';
                    $attemptRepo->complete($db, $attempt['uuid_attempt'], $status, $response);
                    $terminalStep = 'FISCAL_QUEUE_COMPLETE';
                    $queue->complete($db, $batch['claims'][$i], $status, $response,
                        $individualXml[$i]);
                }
                $terminalStep = 'SQL_COMMIT';
            });
        } catch (\Throwable $error) {
            // Keep the remote result in REVIEW, never silently replay it.
            // The private JSON records only a bounded diagnostic category,
            // never the exception message, SQL, personal data or SOAP.
            $result = $this->holdBatch($batch, 'AEAT_BATCH_TERMINAL_COMMIT_REQUIRES_REVIEW');
            $result['error_stage'] = $terminalStep;
            if ($error instanceof \PDOException) {
                $sqlstate = strtoupper(trim((string) $error->getCode()));
                $result['database_error'] = preg_match('/^[A-Z0-9]{5}$/D', $sqlstate) === 1
                    ? 'SQLSTATE_' . $sqlstate : 'SQL_EXCEPTION';
            } else {
                $result['database_error'] = 'PERSISTENCE_EXCEPTION';
            }
            return $result;
        }
        $accepted = $errors = $rejected = 0;
        foreach ($remote['lines'] as $line) {
            if ($line['status'] === 'ACCEPTED') ++$accepted;
            elseif ($line['status'] === 'ACCEPTED_WITH_ERRORS') ++$errors;
            else ++$rejected;
        }
        return [
            'ok' => $flowOk,
            'status' => $flowOk ? 'BATCH_COMPLETED' : 'FLOW_CONTROL_HOLD_REQUIRES_REVIEW',
            'processed' => $count, 'batch_limit' => 20,
            'accepted' => $accepted, 'accepted_with_errors' => $errors,
            'rejected' => $rejected, 'requires_review' => !$flowOk || $rejected > 0 || $errors > 0,
        ];
    }

    private function setFlowHold(): void
    {
        $stmt = $this->db->prepare(
            "UPDATE aeat_worker_state SET NEXT_SEND_AT = '9999-12-31 23:59:59' WHERE ID = 1"
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute() || $stmt->rowCount() !== 1) {
            throw new \RuntimeException('AEAT batch pre-send flow HOLD not durable.');
        }
    }

    private function setNextSendAt(int $seconds): void
    {
        $stmt = $this->db->prepare(
            'UPDATE aeat_worker_state SET NEXT_SEND_AT = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE ID = 1'
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$seconds]) || $stmt->rowCount() !== 1) {
            throw new \RuntimeException('AEAT batch flow deadline unconfirmed.');
        }
    }

    private function holdBatch(array $batch, string $reason): array
    {
        try {
            $queue = new FiscalQueueRepository();
            $attempts = new AeatSubmissionAttemptRepository('preproduction');
            (new TransactionRunner($this->db))->run(
                function (\PDO $db) use ($queue, $attempts, $batch, $reason): void {
                    foreach ($batch['claims'] as $index => $claim) {
                        $queue->holdForReview($db, $claim, $reason);
                        $attempts->markStartedUncertain(
                            $db, $batch['attempts'][$index]['uuid_attempt'], $reason
                        );
                        // The legacy fiscal worker opens an incident AND a
                        // durable AEAT operational event when it enters REVIEW.
                        // A batch must preserve the same incident visibility.
                        (new \Prisma\Sif\Repository\FiscalQueueIncidentRepository())
                            ->openDetailedWithJournal($db, [
                                'uuid_factura' => (string) $claim['UUID_FACTURA'],
                                'resource_type' => 'FISCAL_QUEUE',
                                'resource_id' => (string) $claim['ID'],
                                'source_type' => 'AEAT_WORKER',
                                'source_id' => (string) $claim['ID'],
                                'type' => $reason,
                                'message' => 'Queue ID ' . $claim['ID'] . ': ' . $reason,
                                'severity' => 'HIGH',
                                'correlation_id' => 'FISCAL_QUEUE:' . $claim['ID'],
                                'idempotency_key' => $reason . '|QUEUE:' . $claim['ID'],
                                'reason_code' => $reason,
                            ], [
                                'actor_id' => 'sif-aeat-batch20-worker',
                                'actor_role' => 'SYSTEM',
                            ]);
                    }
                }
            );
        } catch (\Throwable) {
            // One uncertain SQL COMMIT could already have applied the
            // response to all invoices. Never override or retry it here.
            return ['ok' => false, 'status' => 'BATCH20_RECONCILIATION_REQUIRED',
                'processed' => 0, 'batch_limit' => 20, 'requires_review' => true];
        }
        return ['ok' => false, 'status' => 'BATCH20_REVIEW_REQUIRED',
            'processed' => 0, 'batch_limit' => 20, 'requires_review' => true];
    }
}
