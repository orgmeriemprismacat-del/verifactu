<?php

namespace Prisma\Sif\Aeat;

use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\{AeatSubmissionAttemptRepository, FiscalQueueRepository, FiscalQueueIncidentRepository};
use Prisma\Sif\Service\FiscalQueueProcessor;
use Prisma\Sif\Service\AeatRejectedHeadPolicy;

/** All real submissions for this single issuer must use this entry point. */
final class SerialWorker
{
    public function __construct(private \PDO $db, private AeatTransport $transport,
        private int $maxAttempts = 3, private int $baseRetrySeconds = 60, private int $maxRetrySeconds = 3600,
        private string $submissionEnvironment = 'preproduction', private ?string $releaseId = null,
        private ?AeatRejectedHeadPolicy $continuationPolicy = null, private array $continuationContext = [])
    {
        // Direct callers bypass config/sif.php. Reject an invalid retry policy
        // before runOnce can acquire locks or initialize persistent worker state.
        if ($this->maxAttempts < 1) {
            throw new \InvalidArgumentException('maxAttempts must be at least 1.');
        }
        if ($this->baseRetrySeconds < 1 || $this->maxRetrySeconds < $this->baseRetrySeconds) {
            throw new \InvalidArgumentException('Invalid retry backoff configuration.');
        }

        // Validate even injected/custom transports before the first DB write.
        new AeatSubmissionAttemptRepository($this->submissionEnvironment, $this->releaseId);

        // The ledger must describe the actual SOAP destination even when this
        // worker is instantiated directly (outside run-aeat-worker.php).
        // Refuse mismatches before acquiring queue locks or persisting attempts.
        if ($this->transport instanceof SoapTransport) {
            $context = $this->transport->submissionLedgerContext();
            if ($this->submissionEnvironment !== $context['environment']
                || $this->releaseId !== $context['release_id']
            ) {
                throw new \InvalidArgumentException(
                    'AEAT SOAP transport target does not match the submission attempt ledger context.'
                );
            }
        }
    }

    public function runOnce(bool $recoverStale = false): array
    {
        if (!\Prisma\Sif\Service\FiscalRuntimeFlags::aeatEnabled()) {
            return ['ok' => true, 'processed' => false, 'reason' => 'AEAT_SEND_DISABLED'];
        }
        $lock = 'prisma-aeat-' . substr(hash('sha256', (string) $this->db->query('SELECT DATABASE()')->fetchColumn()), 0, 40);
        $stmt = $this->db->prepare('SELECT GET_LOCK(?, 0)');
        $stmt->execute([$lock]);
        if ((int) $stmt->fetchColumn() !== 1) {
            return ['ok' => true, 'processed' => false, 'reason' => 'WORKER_BUSY'];
        }
        try {
            $this->db->exec('INSERT IGNORE INTO aeat_worker_state (ID) VALUES (1)');
            $queue = new FiscalQueueRepository($this->continuationPolicy,
                array_replace($this->continuationContext, ['submission_environment' => $this->submissionEnvironment,
                    'release_id' => $this->releaseId]));
            $processor = new FiscalQueueProcessor(new TransactionRunner($this->db),
                $queue, new FlowControlledTransport($this->db, $this->transport),
                $this->maxAttempts, $this->baseRetrySeconds, $this->maxRetrySeconds,
                new AeatSubmissionAttemptRepository($this->submissionEnvironment, $this->releaseId));
            if ($recoverStale) {
                $processor->recoverStaleLocks(900);
            }
            $head = $queue->headForWorker($this->db);
            if (!$head) {
                return ['ok' => true, 'processed' => false, 'reason' => 'EMPTY'];
            }
            if (in_array($head['STATUS'], ['PENDING', 'RETRY'], true) && (int) $head['ATTEMPTS'] >= $this->maxAttempts) {
                (new TransactionRunner($this->db))->run(function (\PDO $db) use ($head): void {
                    (new FiscalQueueRepository())->exhaust($db, $head, 'Attempt budget exhausted after recovery');
                    (new FiscalQueueIncidentRepository())->openDetailedWithJournal($db, [
                        'uuid_factura' => (string) $head['UUID_FACTURA'],
                        'resource_type' => 'FISCAL_QUEUE', 'resource_id' => (string) $head['ID'],
                        'source_type' => 'AEAT_WORKER', 'source_id' => (string) $head['ID'],
                        'type' => 'AEAT_DEAD_LETTER', 'severity' => 'HIGH',
                        'message' => 'Queue ID ' . $head['ID'] . ': attempt budget exhausted',
                        'correlation_id' => 'FISCAL_QUEUE:' . $head['ID'],
                        'idempotency_key' => 'AEAT_DEAD_LETTER|QUEUE:' . $head['ID'],
                        'reason_code' => 'AEAT_RETRIES_EXHAUSTED',
                    ]);
                });
                $head['STATUS'] = 'DEAD_LETTER';
            }
            if (!in_array($head['STATUS'], ['PENDING', 'RETRY'], true)) {
                return ['ok' => false, 'processed' => false, 'reason' => 'HEAD_REQUIRES_REVIEW', 'queue_id' => (int) $head['ID']];
            }
            $flow = $this->db->query(
                'SELECT NEXT_SEND_AT, (NEXT_SEND_AT IS NULL OR NEXT_SEND_AT <= NOW()) AS READY
                 FROM aeat_worker_state WHERE ID = 1'
            )->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($flow)) {
                throw new \RuntimeException('AEAT worker flow-control state is missing');
            }
            if ((string) ($flow['NEXT_SEND_AT'] ?? '') === '9999-12-31 23:59:59') {
                return ['ok' => false, 'processed' => false,
                    'reason' => 'FLOW_CONTROL_HOLD_REQUIRES_REVIEW'];
            }
            if (!(bool) $flow['READY'] || !(bool) $head['IS_DUE']) {
                return ['ok' => true, 'processed' => false, 'reason' => 'WAIT'];
            }
            $result = $processor->processNext();
            return $result;
        } finally {
            $release = $this->db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lock]);
        }
    }
}
