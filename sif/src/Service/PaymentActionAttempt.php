<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentActionEventWriter;

/** One durable request, consumed once by the gateway that finalizes its phase. */
final class PaymentActionAttempt
{
    private bool $claimed = false;
    private bool $terminalWritten = false;
    private bool $closed = false;
    private bool $independentWorkStarted = false;

    private function __construct(
        private \PDO $db,
        private PaymentActionEventWriter $events,
        private array $auditContext
    ) {}

    public static function begin(\PDO $db, PaymentActionEventWriter $events, array $context): self
    {
        if ($db->inTransaction()) {
            throw SifException::conflict('Payment audit gateway requires its own transaction');
        }
        $attempt = new self($db, $events, $context);
        $attempt->auditContext['_request_event_uuid'] = $attempt->appendRequested($context);
        return $attempt;
    }

    public function startIndependentWork(\PDO $db): void
    {
        if ($db !== $this->db || $db->inTransaction() || $this->claimed || $this->closed || $this->independentWorkStarted) {
            throw SifException::conflict('Payment process attempt cannot be reused or moved');
        }
        $this->independentWorkStarted = true;
    }

    public function claim(\PDO $db): void
    {
        if ($db !== $this->db || $db->inTransaction() || $this->claimed || $this->closed) {
            throw SifException::conflict('Payment audit attempt cannot be reused or moved to another connection');
        }
        $this->claimed = true;
    }

    public function complete(\PDO $db, mixed $result): void
    {
        if ($db !== $this->db || !$db->inTransaction() || !$this->claimed || $this->closed || $this->terminalWritten) {
            throw SifException::conflict('Payment audit terminal requires its claimed transaction');
        }
        $this->append($db, $this->terminalEvent($this->auditContext, $result));
        $this->terminalWritten = true;
    }

    public function committed(): void
    {
        if (!$this->terminalWritten || $this->db->inTransaction()) {
            throw SifException::conflict('Payment audit terminal has not committed');
        }
        $this->closed = true;
    }

    public function fail(\Throwable $exception): void
    {
        // An uncertain/failed rollback cannot turn a transactional INSERT into
        // a durable failure record. Preserve REQUESTED for reconciliation.
        try {
            if ($this->db->inTransaction() || $this->closed) { return; }
            $this->closed = true;
            $this->appendFailed($this->auditContext, $exception);
        } catch (\Throwable) {
            // Even checking transaction state can fail after connection loss.
            // REQUESTED remains available to the reconciler; preserve the error.
        }
    }

    private function appendRequested(array $auditContext): string
    {
        return $this->append($this->db, array_merge($auditContext, [
            'result' => 'REQUESTED',
            'is_terminal' => false,
            'changeset' => $this->traceChangeset($auditContext['changeset'] ?? null, null),
        ]));
    }

    private function terminalEvent(array $auditContext, mixed $result): array
    {
        $resultData = is_array($result) ? $result : [];

        return array_merge($auditContext, [
            'uuid_payment' => $resultData['uuid_payment'] ?? ($auditContext['uuid_payment'] ?? null),
            'payment_idempotency_key' => $resultData['payment_idempotency_key']
                ?? ($auditContext['payment_idempotency_key'] ?? null),
            'before_hash' => $resultData['payment_audit_before_hash'] ?? ($auditContext['before_hash'] ?? null),
            'after_hash' => $resultData['payment_audit_after_hash'] ?? ($auditContext['after_hash'] ?? null),
            'changeset' => $this->traceChangeset(
                $resultData['payment_audit_changeset'] ?? ($auditContext['changeset'] ?? null),
                $auditContext['_request_event_uuid']
            ),
            'result' => $this->terminalResult($resultData),
            'is_terminal' => true,
        ]);
    }

    private function appendFailed(array $auditContext, \Throwable $exception): void
    {
        try {
            $this->append($this->db, array_merge($auditContext, [
                'result' => $exception instanceof SifException
                    && in_array($exception->getCode(), [401, 403, 404, 409, 422], true)
                    ? 'REJECTED' : 'FAILED',
                'is_terminal' => true,
                'error_code' => $this->errorCode($exception),
                'changeset' => $this->traceChangeset(
                    $auditContext['changeset'] ?? null, $auditContext['_request_event_uuid']
                ),
            ]));
        } catch (\Throwable) {
            // The operation has already failed or been rolled back. Re-throw the
            // original error so the caller does not treat the payment action as done.
        }
    }

    private function append(\PDO $db, array $event): string
    {
        // Each phase has its own occurrence time; never repeat REQUESTED's time.
        $event['occurred_at'] = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->format('Y-m-d H:i:s.u');
        $uuid = trim($this->events->append($db, $event));
        if ($uuid === '') {
            throw SifException::unavailable('Payment audit event was not persisted');
        }
        return $uuid;
    }

    private function traceChangeset(mixed $changeset, ?string $requestEventUuid): array
    {
        if ($changeset !== null && !is_array($changeset)) {
            throw SifException::validation('Payment audit changeset must be an object or array');
        }
        return array_merge($changeset ?? [], ['_uc086' => [
            'version' => 1,
            'request_event_uuid' => $requestEventUuid,
        ]]);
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
