<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\CommitOutcomeUnknownException;
use Prisma\Sif\Repository\PaymentActionEventWriter;

final class PaymentActionGateway
{
    public function __construct(
        private \PDO $db,
        private TransactionRunner $transactions,
        private PaymentActionEventWriter $events
    ) {
    }

    public function run(array $auditContext, callable $operation): mixed
    {
        $this->assertIndependentRequest();
        $auditContext['causation_id'] = $this->appendRequested($auditContext);
        $commitConfirmed = false;
        $runner = $this->transactions->withAfterCommit(static function (\PDO $db, mixed $result) use (&$commitConfirmed): void {
            $commitConfirmed = true;
        });

        try {
            return $runner->run(function (\PDO $db) use ($auditContext, $operation): mixed {
                $result = $operation($db);

                $this->events->append($db, $this->terminalEvent($auditContext, $result));

                return $result;
            });
        } catch (\Throwable $exception) {
            // A post-commit observer may throw after the economic/audit commit.
            // Keep a durable terminal, and leave commit-indeterminate attempts
            // for read-only reconciliation instead of writing a false FAILED.
            if (!$commitConfirmed && !($exception instanceof CommitOutcomeUnknownException)) {
                $this->appendFailed($auditContext, $exception);
            }
            throw $exception;
        }
    }

    /**
     * Adapt a service that owns one TransactionRunner::run call. The supplied
     * runner writes the terminal in that transaction, before its commit.
     */
    public function runService(array $auditContext, callable $operation): mixed
    {
        $this->assertIndependentRequest();
        $auditContext['causation_id'] = $this->appendRequested($auditContext);
        $terminalWritten = false;
        $commitConfirmed = false;
        $runner = $this->transactions->withBeforeCommit(function (\PDO $db, mixed $result) use ($auditContext, &$terminalWritten): void {
            if ($terminalWritten) {
                throw new \LogicException('Audited service must use one transaction');
            }
            $this->events->append($db, $this->terminalEvent($auditContext, $result));
            $terminalWritten = true;
        })->withAfterCommit(static function (\PDO $db, mixed $result) use (&$commitConfirmed): void {
            $commitConfirmed = true;
        })->withSingleUse();
        try {
            $result = $operation($runner, $auditContext);
            if (!$terminalWritten) {
                throw new \LogicException('Audited service did not use its transaction runner');
            }
            return $result;
        } catch (\Throwable $exception) {
            // A confirmed commit cannot be retroactively labeled FAILED.
            // Its SUCCEEDED/REUSED terminal is already durable; the caller must
            // handle the post-commit error without blindly replaying money.
            if (!$commitConfirmed && !($exception instanceof CommitOutcomeUnknownException)) {
                $this->appendFailed($auditContext, $exception);
            }
            throw $exception;
        }
    }

    private function assertIndependentRequest(): void
    {
        if ($this->db->inTransaction()) {
            throw new \LogicException('Payment action audit requires a top-level transaction boundary');
        }
    }

    private function appendRequested(array $auditContext): string
    {
        return $this->events->append($this->db, array_merge($auditContext, [
            'changeset' => array_merge($auditContext['changeset'] ?? [], [
                'payment_audit_contract' => 'REQUEST_CAUSE_V1',
            ]),
            'result' => 'REQUESTED',
            'is_terminal' => false,
        ]));
    }

    private function terminalEvent(array $auditContext, mixed $result): array
    {
        $resultData = is_array($result) ? $result : [];

        // This action describes accepted ingress/queueing, never bank settlement.
        if (($auditContext['action'] ?? '') === 'REDSYS_CALLBACK') {
            $resultData['payment_audit_result'] = match ($resultData['status'] ?? null) {
                'REVIEW' => 'PARTIAL',
                'ERROR' => 'REJECTED',
                default => ($resultData['duplicate'] ?? false) === true ? 'REUSED'
                    : (($resultData['queue_status'] ?? null) !== null ? 'QUEUED' : 'SUCCEEDED'),
            };
        }

        if (($auditContext['changeset']['audit_scope'] ?? null) === 'TPV_RECONCILIATION') {
            $auditContext['changeset'] = array_merge((array) ($auditContext['changeset'] ?? []), [
                'uuid_run' => $resultData['uuid_run'] ?? null,
                'creates_payments' => false,
                'creates_invoices' => false,
            ]);
        }

        if (($auditContext['changeset']['audit_scope'] ?? null) === 'COURSE_CHANGE_ECONOMIC') {
            $auditContext['changeset'] = array_merge($auditContext['changeset'], [
                'economic_status' => $resultData['status'] ?? null,
                'uuid_operational_event' => $resultData['uuid_operational_event'] ?? null,
                'execution_types' => array_keys((array) ($resultData['executions'] ?? [])),
            ]);
        }

        if (($auditContext['changeset']['audit_scope'] ?? null) === 'COURSE_CHANGE_COMMAND') {
            $auditContext['changeset'] = array_merge($auditContext['changeset'], [
                'uuid_change' => $resultData['uuid_event'] ?? null,
                'phase_status' => $resultData['status'] ?? null,
            ]);
        }

        return array_merge($auditContext, [
            'uuid_payment' => $resultData['uuid_payment'] ?? ($auditContext['uuid_payment'] ?? null),
            'payment_idempotency_key' => $resultData['payment_idempotency_key']
                ?? ($auditContext['payment_idempotency_key'] ?? null),
            'before_hash' => $resultData['payment_audit_before_hash'] ?? ($auditContext['before_hash'] ?? null),
            'after_hash' => $resultData['payment_audit_after_hash'] ?? ($auditContext['after_hash'] ?? null),
            'changeset' => $resultData['payment_audit_changeset'] ?? ($auditContext['changeset'] ?? null),
            'result' => $this->terminalResult($resultData),
            'is_terminal' => true,
        ]);
    }

    private function appendFailed(array $auditContext, \Throwable $exception): void
    {
        $denied = $exception instanceof \Prisma\Sif\Exception\SifException && $exception->getCode() === 403;
        try {
            $this->events->append($this->db, array_merge($auditContext, [
                'action' => $denied ? 'ACCESS_DENIED' : ($auditContext['action'] ?? 'MARK_ERROR'),
                'result' => $denied ? 'REJECTED' : 'FAILED',
                'is_terminal' => true,
                'error_code' => $this->errorCode($exception),
            ]));
        } catch (\Throwable) {
            // The operation has already failed or been rolled back. Re-throw the
            // original error so the caller does not treat the payment action as done.
        }
    }

    private function terminalResult(array $resultData): string
    {
        if (isset($resultData['payment_audit_result']) && is_string($resultData['payment_audit_result'])) {
            return strtoupper(trim($resultData['payment_audit_result']));
        }

        if (($resultData['idempotency_reused'] ?? false) === true) {
            return 'REUSED';
        }

        return 'SUCCEEDED';
    }

    private function errorCode(\Throwable $exception): string
    {
        $class = strtoupper(str_replace('\\', '_', $exception::class));

        return substr($class, 0, 80);
    }
}
