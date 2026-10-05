<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

final class ManualTransferCommandService
{
    public function __construct(
        private ManualPaymentService $manualPayments,
        private array $writeRoles,
        private ?PaymentActionGateway $auditGateway = null,
        private string $sourceEnvironment = 'DEVELOPMENT',
        private ?OperationalEventRepository $operationalEvents = null,
        private ?SifAuditEventRepository $sifAuditEvents = null
    ) {
        $this->writeRoles = array_values(array_unique(array_filter(array_map(
            static fn (mixed $role): string => strtoupper(trim((string) $role)),
            $this->writeRoles
        ))));
        $this->sourceEnvironment = $this->normalizeEnvironment($this->sourceEnvironment);
    }

    public function register(\PDO $db, array $actor, array $payload): array
    {
        try {
            $this->assertAuthorized($actor);

            $externalEventId = trim((string) ($payload['external_bank_event_id'] ?? ''));
            if ($externalEventId === '') {
                throw SifException::validation('Missing external bank event id');
            }
            if (mb_strlen($externalEventId, 'UTF-8') > 80) {
                throw SifException::validation('External bank event id is too long');
            }

            $bank = strtoupper(trim((string) ($payload['bank'] ?? $payload['banc'] ?? '')));
            if ($bank === '') {
                throw SifException::validation('Missing transfer bank');
            }
            if (in_array($bank, ['TPV', 'REDSYS'], true)) {
                throw SifException::validation('Card payments cannot be registered as manual transfers');
            }

            $uuidFactura = trim((string) ($payload['uuid_factura'] ?? ''));
            $numVisible = trim((string) ($payload['num_visible'] ?? ''));
            if (($uuidFactura === '') === ($numVisible === '')) {
                throw SifException::validation('Provide exactly one invoice selector');
            }
        } catch (\Throwable $exception) {
            if ($this->auditGateway !== null) {
                $context = $this->auditContext($actor, $payload);
                $context['action'] = in_array((int) $exception->getCode(), [401, 403], true)
                    ? 'ACCESS_DENIED'
                    : 'VALIDATION_REJECTED';
                $this->auditGateway->reject($context, $exception);
            }

            throw $exception;
        }

        $input = $payload;
        unset($input['uuid_factura']);
        $input['method'] = 'TRANSFERENCIA';
        $input['external_bank_event_id'] = $externalEventId;

        if ($this->auditGateway === null) {
            $input['allocation_type'] = $this->allocationTypeForInvoice(
                $db,
                $uuidFactura,
                $numVisible
            );
            $this->assertUc022AllocationType($input['allocation_type']);

            return $this->finalizeResult(
                $uuidFactura !== ''
                    ? $this->manualPayments->registerByUuid($db, $uuidFactura, $input)
                    : $this->manualPayments->registerByNumVisible($db, $numVisible, $input),
                $actor
            );
        }

        return $this->auditGateway->run(
            $this->auditContext($actor, $payload),
            function (\PDO $transactionDb) use (
                $uuidFactura,
                $numVisible,
                $input,
                $actor,
                $payload,
                $bank,
                $externalEventId
            ): array {
                $transactionInput = $input;
                $transactionInput['allocation_type'] = $this->allocationTypeForInvoice(
                    $transactionDb,
                    $uuidFactura,
                    $numVisible
                );
                $this->assertUc022AllocationType($transactionInput['allocation_type']);

                $result = $uuidFactura !== ''
                    ? $this->manualPayments->registerByUuidInTransaction(
                        $transactionDb,
                        $uuidFactura,
                        $transactionInput
                    )
                    : $this->manualPayments->registerByNumVisibleInTransaction(
                        $transactionDb,
                        $numVisible,
                        $transactionInput
                    );

                $result = $this->finalizeResult($result, $actor);
                $this->appendCrossAudit(
                    $transactionDb,
                    $actor,
                    $payload,
                    $result,
                    $bank,
                    $externalEventId
                );

                return $result;
            }
        );
    }

    private function allocationTypeForInvoice(
        \PDO $db,
        string $uuidFactura,
        string $numVisible
    ): string {
        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            $stmt = $db->prepare(
                'SELECT UUID_FACTURA FROM factura WHERE NUM_VISIBLE = ? LIMIT 1'
            );
            $stmt->execute([trim($numVisible)]);
            $resolved = $stmt->fetchColumn();
            if ($resolved === false || trim((string) $resolved) === '') {
                throw SifException::validation('SIF invoice not found for manual transfer');
            }
            $uuidFactura = trim((string) $resolved);
        }

        $stmt = $db->prepare(
            'SELECT SOURCE_TYPE FROM fact_rels WHERE UUID_FACTURA = ? ORDER BY ID ASC'
        );
        $stmt->execute([$uuidFactura]);
        $types = array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): string => strtoupper(trim((string) $value)),
            $stmt->fetchAll(\PDO::FETCH_COLUMN)
        ))));

        $joined = implode('|', $types);
        foreach ([
            'GROUP_PAYMENT' => ['GRUP', 'GROUP'],
            'PACK_PAYMENT' => ['PACK'],
            'GIFT_PAYMENT' => ['REGAL', 'GIFT'],
            'USOC_PAYMENT' => ['USOC'],
            'COMPANY_PAYMENT' => ['EMPRESA', 'COMPANY', 'RESPONSABLE', 'ENTITY'],
            'CLAIM_PAYMENT' => ['RECLAMACIO', 'CLAIM'],
        ] as $allocationType => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($joined, $needle)) {
                    return $allocationType;
                }
            }
        }

        return 'INVOICE_PAYMENT';
    }

    private function assertUc022AllocationType(string $allocationType): void
    {
        if (!in_array($allocationType, ['INVOICE_PAYMENT', 'COMPANY_PAYMENT'], true)) {
            throw SifException::conflict(
                'Invoice payment belongs to another use-case-specific flow'
            );
        }
    }

    private function appendCrossAudit(
        \PDO $db,
        array $actor,
        array $payload,
        array $result,
        string $bank,
        string $externalEventId
    ): void {
        $context = $this->auditContext($actor, $payload);
        $terminalResult = ($result['idempotency_reused'] ?? false) ? 'REUSED' : 'SUCCEEDED';
        $after = [
            'status' => $result['status'] ?? null,
            'uuid_factura' => $result['uuid_factura'] ?? null,
            'num_visible' => $result['num_visible'] ?? null,
            'payment_idempotency_key' => $result['payment_idempotency_key'] ?? null,
        ];

        if ($this->operationalEvents !== null) {
            $this->operationalEvents->append($db, [
                'operation_type' => 'REGISTER_MANUAL_TRANSFER',
                'source_type' => 'BANK_TRANSFER',
                'source_id' => hash('sha256', $bank . "\n" . $externalEventId),
                'uuid_factura' => $result['uuid_factura'] ?? null,
                'uuid_payment' => $result['uuid_payment'] ?? null,
                'fiscal_impact' => 'NONE',
                'economic_impact' => 'PAYMENT',
                'status' => $terminalResult,
                'reason_code' => 'UC-022',
                'after_snapshot' => $after,
                'actor_type' => 'HUMAN',
                'actor_id' => trim((string) ($actor['actor_id'] ?? '')),
                'actor_role' => $this->actorRole($actor),
                'source_channel' => 'INTRANET',
                'correlation_id' => $context['correlation_id'],
                'occurred_at' => $context['occurred_at'],
            ]);
        }

        if ($this->sifAuditEvents !== null) {
            $this->sifAuditEvents->append($db, [
                'request_id' => $context['request_id'],
                'correlation_id' => $context['correlation_id'],
                'action' => 'REGISTER_MANUAL_TRANSFER',
                'result' => $terminalResult,
                'resource_type' => 'PAYMENT',
                'resource_id' => $result['uuid_payment'] ?? null,
                'source_environment' => $this->sourceEnvironment,
                'source_channel' => 'INTRANET',
                'actor_type' => 'HUMAN',
                'actor_id' => trim((string) ($actor['actor_id'] ?? '')),
                'actor_role' => $this->actorRole($actor),
                'reason_code' => 'UC-022',
                'changeset' => $after,
                'occurred_at' => $context['occurred_at'],
            ]);
        }
    }

    private function finalizeResult(array $result, array $actor): array
    {
        $result['status'] = ($result['idempotency_reused'] ?? false) ? 'REUSED' : 'CREATED';
        $result['request_id'] = (string) ($actor['request_id'] ?? '');

        return $result;
    }

    private function auditContext(array $actor, array $payload): array
    {
        $requestId = trim((string) ($actor['request_id'] ?? ''));
        $correlationId = trim((string) ($payload['correlation_id'] ?? ''));
        if ($correlationId === '') {
            $correlationId = $requestId;
        }

        return [
            'request_id' => $requestId,
            'correlation_id' => $correlationId,
            'action' => 'CREATE',
            'source_environment' => $this->sourceEnvironment,
            'source_channel' => 'INTRANET',
            'actor_type' => 'HUMAN',
            'actor_id' => trim((string) ($actor['actor_id'] ?? '')) !== ''
                ? trim((string) $actor['actor_id'])
                : null,
            'actor_role' => $this->actorRole($actor) !== 'UNKNOWN'
                ? $this->actorRole($actor)
                : null,
            'reason_code' => 'UC-022',
            'occurred_at' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
                ->format('Y-m-d H:i:s.u'),
        ];
    }

    private function actorRole(array $actor): string
    {
        $roles = is_array($actor['roles'] ?? null)
            ? array_values(array_filter(array_map(
                static fn (mixed $role): string => strtoupper(trim((string) $role)),
                $actor['roles']
            )))
            : [];

        foreach ($roles as $role) {
            if (in_array($role, $this->writeRoles, true)) {
                return $role;
            }
        }

        return $roles[0] ?? 'UNKNOWN';
    }

    private function assertAuthorized(array $actor): void
    {
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $roles = is_array($actor['roles'] ?? null)
            ? array_map(static fn (mixed $role): string => strtoupper(trim((string) $role)), $actor['roles'])
            : [];

        if ($actorId === '' || $roles === []) {
            throw SifException::unauthorized('Invalid manual transfer actor');
        }

        if ($this->writeRoles === [] || array_intersect($roles, $this->writeRoles) === []) {
            throw SifException::forbidden('Actor cannot register manual transfers');
        }
    }

    private function normalizeEnvironment(string $environment): string
    {
        return match (strtolower(trim($environment))) {
            'production', 'prod' => 'PRODUCTION',
            'preproduction', 'pre', 'staging' => 'PREPRODUCTION',
            'test', 'testing' => 'TEST',
            'migration' => 'MIGRATION',
            default => 'DEVELOPMENT',
        };
    }
}
