<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;

/**
 * Per-attempt observation of the multi-commit Redsys worker. This is NOT a
 * transaction wrapper and never changes payments, queue state or invoices.
 */
final class RedsysWorkerPaymentAuditTrail
{
    private PaymentActionEventWriter $events;
    private UuidGenerator $uuids;

    public function __construct(?PaymentActionEventWriter $events = null, ?string $environment = null)
    {
        $this->uuids = new UuidGenerator();
        $this->events = $events ?? new PaymentActionEventRepository($this->uuids);
        $this->environment = match (strtolower(trim($environment ?? (string) (getenv('SIF_ENV') ?: 'local')))) {
            'production', 'prod' => 'PRODUCTION',
            'preproduction', 'preprod', 'pre', 'staging' => 'PREPRODUCTION',
            'testing', 'test' => 'TEST',
            'migration' => 'MIGRATION',
            default => 'DEVELOPMENT',
        };
    }

    private string $environment;

    /** Append the durable request before any worker processor is invoked. */
    public function requested(\PDO $db, array $job): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Worker audit REQUESTED requires an independent transaction');
        }
        $uuidJob = $job['UUID_JOB'] ?? null;
        if (!is_string($uuidJob) || preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/Di',
            $uuidJob
        ) !== 1) {
            throw new \UnexpectedValueException('Worker audit requires UUID_JOB');
        }
        $dsOrder = $job['DS_ORDER'] ?? null;
        if (!is_string($dsOrder) || preg_match('/^[A-Za-z0-9]{4,40}$/D', $dsOrder) !== 1) {
            throw new \UnexpectedValueException('Worker audit requires a valid order identity');
        }
        $orderDigest = hash('sha256', $dsOrder);
        $attempts = $job['ATTEMPTS'] ?? null;
        if ((!is_int($attempts) && (!is_string($attempts) || ctype_digit($attempts) === false))
            || (int) $attempts < 1 || (int) $attempts > 2147483647
        ) {
            throw new \UnexpectedValueException('Worker audit requires an attempt number');
        }
        $context = [
            'request_id' => $this->uuids->generate(),
            // Same redacted causal correlation used by the authorized callback.
            'correlation_id' => 'REDSYS:' . $orderDigest,
            'action' => 'REDSYS_WORKER_RESULT',
            'source_environment' => $this->environment,
            'source_channel' => 'REDSYS_WORKER',
            'actor_type' => 'PROCESS',
            'actor_id' => 'redsys-callback-worker',
            'actor_role' => 'SYSTEM',
            'reason_code' => 'UC086_WORKER_ATTEMPT',
            'occurred_at' => gmdate('Y-m-d H:i:s'),
            'changeset' => [
                'payment_audit_contract' => 'REQUEST_CAUSE_V1',
                'audit_scope' => 'REDSYS_WORKER_ATTEMPT',
                'uuid_job' => $uuidJob,
                'attempt' => (int) $attempts,
                'ds_order_hash' => $orderDigest,
            ],
        ];
        $uuidRequest = $this->events->append($db, $context + [
            'result' => 'REQUESTED', 'is_terminal' => false,
        ]);
        return array_merge($context, ['causation_id' => $uuidRequest]);
    }

    /** Observe the queue outcome. Never imply that RETRY/INCIDENT reverses bank settlement. */
    public function completed(\PDO $db, array $context, array $outcome): void
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Worker audit terminal must follow the queue transaction');
        }
        $status = strtoupper(trim((string) ($outcome['status'] ?? '')));
        if ($status === '' && ($outcome['ok'] ?? null) === true) {
            $status = 'PROCESSED';
        }
        if (!in_array($status, ['PROCESSED', 'RETRY', 'INCIDENT'], true)) {
            throw new \UnexpectedValueException('Worker audit cannot classify unknown queue outcome');
        }
        if (($status === 'PROCESSED') !== (($outcome['ok'] ?? null) === true)) {
            throw new \UnexpectedValueException('Worker audit status and ok flag disagree');
        }
        $uuidPayment = $outcome['uuid_payment'] ?? null;
        if ($status !== 'PROCESSED' || !is_string($uuidPayment)
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/Di', $uuidPayment) !== 1
        ) {
            $uuidPayment = null;
        }
        $this->events->append($db, array_merge($context, [
            'uuid_payment' => $uuidPayment,
            'result' => $status === 'PROCESSED' ? 'SUCCEEDED' : 'PARTIAL',
            'is_terminal' => true,
            'reason_code' => match ($status) {
                'PROCESSED' => 'UC086_WORKER_PROCESSED',
                'RETRY' => 'UC086_WORKER_RETRY',
                'INCIDENT' => 'UC086_WORKER_INCIDENT',
            },
            'changeset' => array_merge($context['changeset'], [
                'queue_outcome' => $status,
                'worker_ack_confirmed' => $status === 'PROCESSED',
            ]),
        ]));
    }

    /** Best effort only: preserve the exception, never rewrite a bank outcome. */
    public function interrupted(\PDO $db, array $context): void
    {
        try {
            if ($db->inTransaction()) {
                return;
            }
            $this->events->append($db, array_merge($context, [
                'result' => 'PARTIAL', 'is_terminal' => true,
                'reason_code' => 'UC086_WORKER_INTERRUPTED',
                'changeset' => array_merge($context['changeset'], [
                    'queue_outcome' => 'UNKNOWN',
                    'worker_ack_confirmed' => false,
                ]),
            ]));
        } catch (\Throwable) {
            // Preserve the original error. An orphan REQUESTED remains diagnosable.
        }
    }
}
