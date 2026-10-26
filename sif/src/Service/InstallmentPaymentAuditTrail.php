<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Repository\SifAuditEventRepository;

final class InstallmentPaymentAuditTrail
{
    public function __construct(
        private PaymentActionEventWriter $paymentEvents,
        private OperationalEventRepository $operationalEvents,
        private SifAuditEventRepository $auditEvents,
        private string $environment
    ) {
        $this->environment = $this->normalizeEnvironment($this->environment);
    }

    public function context(array $actor, array $input): array
    {
        $requestId = strtolower(trim((string) ($actor['request_id'] ?? '')));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $requestId
        ) !== 1) {
            throw SifException::unauthorized('Installment audit requires internal request id');
        }

        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $roles = $actor['roles'] ?? [];
        if ($actorId === '' || !is_array($roles) || $roles === []) {
            throw SifException::unauthorized('Installment audit requires actor identity and roles');
        }

        $actorRole = strtoupper(trim((string) reset($roles)));
        if ($actorRole === '') {
            throw SifException::unauthorized('Installment audit requires actor role');
        }

        $operationId = $this->text($this->firstPresent(
            $input, ['operation_id', 'installment_id', 'external_event_id', 'receipt_id']
        ));
        $correlationId = $operationId !== '' ? $operationId : $requestId;

        $actorType = strtoupper(trim((string) ($actor['actor_type'] ?? 'HUMAN')));
        $sourceChannel = strtoupper(trim((string) (
            $actor['audit_source_channel'] ?? 'INTRANET'
        )));

        return [
            'request_id' => $requestId,
            'correlation_id' => substr($correlationId, 0, 120),
            'actor_id' => $actorId,
            'actor_role' => substr($actorRole, 0, 80),
            'actor_type' => $actorType,
            'source_environment' => $this->environment,
            'source_channel' => $sourceChannel,
            'occurred_at' => $this->now(),
            // Match the builder's alias precedence, including an explicit null.
            // Invalid input is audited without inventing a different enrollment.
            'inscription_id' => $this->inscriptionId($this->firstPresent(
                $input, ['id_insc', 'id_inscripcio', 'inscription_id']
            )),
            'amount' => $this->text($this->firstPresent($input, ['amount', 'import', 'pagament'])),
            'external_receipt_hash' => $this->externalReceiptHash($input),
        ];
    }

    public function requested(\PDO $db, array $context): array
    {
        $uuid = $this->paymentEvents->append($db, [
            'request_id' => $context['request_id'],
            'correlation_id' => $context['correlation_id'],
            'action' => 'CREATE_REQUEST',
            'result' => 'REQUESTED',
            'is_terminal' => false,
            'source_environment' => $context['source_environment'],
            'source_channel' => $context['source_channel'],
            'actor_type' => $context['actor_type'],
            'actor_id' => $context['actor_id'],
            'actor_role' => $context['actor_role'],
            'reason_code' => 'UC023_INSTALLMENT',
            'changeset' => $this->changeset($context),
            'occurred_at' => $context['occurred_at'],
        ]);

        if (trim($uuid) === '') { throw SifException::unavailable('Installment request audit was not persisted'); }
        $context['_request_event_uuid'] = $uuid;
        $this->auditEvents->append($db, [
            'request_id' => $context['request_id'],
            'correlation_id' => $context['correlation_id'],
            'action' => 'CREATE_REQUEST',
            'result' => 'REQUESTED',
            'resource_type' => 'PAYMENT',
            'source_environment' => $context['source_environment'],
            'source_channel' => $context['source_channel'],
            'actor_type' => $context['actor_type'],
            'actor_id' => $context['actor_id'],
            'actor_role' => $context['actor_role'],
            'reason_code' => 'UC023_INSTALLMENT',
            'changeset' => $this->changeset($context),
            'occurred_at' => $context['occurred_at'],
        ]);
        return $context;
    }

    public function succeeded(
        \PDO $db,
        array $context,
        array $paymentPayload,
        array $result
    ): void {
        $reused = ($result['idempotency_reused'] ?? false) === true;
        $reviewRequired = ($result['fund_attribution_status'] ?? null) === 'REVIEW_REQUIRED';
        $uuidPayment = trim((string) ($result['uuid_payment'] ?? ''));
        $uuidFactura = trim((string) ($result['uuid_factura'] ?? ''));
        $paymentKey = trim((string) ($paymentPayload['idempotency_key'] ?? ''));

        $inscriptionId = $this->inscriptionId($paymentPayload['inscription_id'] ?? null);
        $amount = $paymentPayload['amount'] ?? null;
        if ($uuidPayment === '' || $uuidFactura === '' || $paymentKey === ''
            || $inscriptionId === null || !is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1
            || $amount === '0.00'
        ) {
            throw SifException::validation('Installment audit terminal result is incomplete');
        }

        // A terminal describes the validated ledger payload, not browser aliases
        // or a stale REQUESTED context. No payment identity/hash is rewritten.
        $context['inscription_id'] = $inscriptionId;
        $context['amount'] = $amount;

        $terminalAction = $reused ? 'IDEMPOTENCY_REUSE' : 'CREATE';
        $terminalResult = $reused ? 'REUSED' : 'SUCCEEDED';
        $occurredAt = $this->now();

        $this->paymentEvents->append($db, [
            'uuid_payment' => $uuidPayment,
            'payment_idempotency_key' => $paymentKey,
            'request_id' => $context['request_id'],
            'correlation_id' => $context['correlation_id'],
            'action' => $terminalAction,
            'result' => $terminalResult,
            'is_terminal' => true,
            'source_environment' => $context['source_environment'],
            'source_channel' => $context['source_channel'],
            'actor_type' => $context['actor_type'],
            'actor_id' => $context['actor_id'],
            'actor_role' => $context['actor_role'],
            'reason_code' => 'UC023_INSTALLMENT',
            'changeset' => array_merge($this->changeset($context), [
                'uuid_factura' => $uuidFactura,
                'uuid_payment' => $uuidPayment,
                'reused' => $reused,
                'reconciled_existing' => ($result['reconciled_existing'] ?? false) === true,
                'fund_attribution_review_required' => $reviewRequired,
            ]),
            'occurred_at' => $occurredAt,
        ]);

        $this->operationalEvents->append($db, [
            'operation_type' => 'REGISTER_INSTALLMENT_PAYMENT',
            'source_type' => 'INSCRIPCIO',
            'source_id' => (string) $context['inscription_id'],
            'uuid_factura' => $uuidFactura,
            'uuid_payment' => $uuidPayment,
            'fiscal_impact' => 'NONE',
            'economic_impact' => $reused ? 'NONE' : 'PAYMENT',
            'status' => $reused ? 'REUSED' : 'RECORDED',
            'reason_code' => $reused ? 'IDEMPOTENCY_REUSE' : 'UC023_INSTALLMENT',
            'after_snapshot' => [
                'amount' => $context['amount'],
                'external_receipt_hash' => $context['external_receipt_hash'],
                'reused' => $reused,
                'fund_attribution_review_required' => $reviewRequired,
            ],
            'actor_type' => $context['actor_type'],
            'actor_id' => $context['actor_id'],
            'actor_role' => $context['actor_role'],
            'source_channel' => $context['source_channel'],
            'correlation_id' => $context['correlation_id'],
            'occurred_at' => $occurredAt,
        ]);

        $this->auditEvents->append($db, [
            'request_id' => $context['request_id'],
            'correlation_id' => $context['correlation_id'],
            'action' => $terminalAction,
            'result' => $terminalResult,
            'resource_type' => 'PAYMENT',
            'resource_id' => $uuidPayment,
            'source_environment' => $context['source_environment'],
            'source_channel' => $context['source_channel'],
            'actor_type' => $context['actor_type'],
            'actor_id' => $context['actor_id'],
            'actor_role' => $context['actor_role'],
            'reason_code' => 'UC023_INSTALLMENT',
            'changeset' => [
                'uuid_factura' => $uuidFactura,
                'inscription_id' => $context['inscription_id'],
                'reused' => $reused,
                'fund_attribution_review_required' => $reviewRequired,
            ],
            'occurred_at' => $occurredAt,
        ]);
    }

    public function rejected(
        \PDO $db,
        array $context,
        string $action,
        string $reasonCode
    ): void {
        $this->appendFailure(
            $db,
            $context,
            $action,
            'REJECTED',
            $reasonCode,
            null
        );
    }

    public function failed(\PDO $db, array $context, \Throwable $exception): void
    {
        $status = (int) $exception->getCode();
        $rejected = $status >= 400 && $status < 500;

        $this->appendFailure(
            $db,
            $context,
            $rejected ? 'VALIDATION_REJECTED' : 'MARK_ERROR',
            $rejected ? 'REJECTED' : 'FAILED',
            $rejected ? 'UC023_REJECTED' : 'UC023_FAILED',
            substr(strtoupper(str_replace('\\', '_', $exception::class)), 0, 80)
        );
    }

    private function appendFailure(
        \PDO $db,
        array $context,
        string $action,
        string $result,
        string $reasonCode,
        ?string $errorCode
    ): void {
        $occurredAt = $this->now();

        $event = [
            'request_id' => $context['request_id'],
            'correlation_id' => $context['correlation_id'],
            'action' => $action,
            'result' => $result,
            'is_terminal' => true,
            'source_environment' => $context['source_environment'],
            'source_channel' => $context['source_channel'],
            'actor_type' => $context['actor_type'],
            'actor_id' => $context['actor_id'],
            'actor_role' => $context['actor_role'],
            'reason_code' => $reasonCode,
            'changeset' => $this->changeset($context),
            'occurred_at' => $occurredAt,
        ];
        if ($errorCode !== null) {
            $event['error_code'] = $errorCode;
        }

        if (isset($context['_request_event_uuid'])) {
            $event['changeset']['rejection_reason_code'] = $reasonCode;
            $event['reason_code'] = 'UC023_INSTALLMENT';
        }
        $this->paymentEvents->append($db, $event);

        $audit = $event;
        unset($audit['is_terminal']);
        $audit['resource_type'] = 'PAYMENT';
        $this->auditEvents->append($db, $audit);
    }

    private function changeset(array $context): array
    {
        return [
            '_uc086' => ['version' => 1, 'request_event_uuid' => $context['_request_event_uuid'] ?? null],
            'inscription_id' => $context['inscription_id'],
            'amount' => $context['amount'],
            'external_receipt_hash' => $context['external_receipt_hash'],
        ];
    }

    private function externalReceiptHash(array $input): ?string
    {
        $value = $this->text($this->firstPresent($input, ['ds_order', 'dsOrder']));
        if ($value === '') {
            $value = $this->text($this->firstPresent(
                $input, ['reference', 'referencia', 'referencia_bancaria']
            ));
        }

        return $value === '' ? null : hash('sha256', $value);
    }

    private function firstPresent(array $input, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $input)) {
                return $input[$key];
            }
        }
        return null;
    }

    private function text(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value)
            ? trim((string) $value)
            : '';
    }

    private function inscriptionId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (!is_string($value)) {
            return null;
        }
        $raw = trim($value);
        $max = (string) PHP_INT_MAX;
        if (preg_match('/^[1-9][0-9]*$/D', $raw) !== 1
            || strlen($raw) > strlen($max)
            || (strlen($raw) === strlen($max) && strcmp($raw, $max) > 0)
        ) {
            return null;
        }
        return (int) $raw;
    }

    private function normalizeEnvironment(string $environment): string
    {
        return match (strtolower(trim($environment))) {
            'production' => 'PRODUCTION',
            'preproduction', 'pre' => 'PREPRODUCTION',
            'test', 'testing' => 'TEST',
            'migration' => 'MIGRATION',
            default => 'DEVELOPMENT',
        };
    }

    private function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->format('Y-m-d H:i:s.u');
    }
}
