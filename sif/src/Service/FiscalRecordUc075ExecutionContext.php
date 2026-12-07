<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Server-owned execution identity. This is never part of the business input or
 * its idempotency fingerprint: a new transport nonce must not create a new
 * fiscal registration. The first successful executor is frozen with the record.
 */
final class FiscalRecordUc075ExecutionContext
{
    private function __construct(
        private readonly string $actorId,
        private readonly string $actorRole,
        private readonly string $requestId,
        private readonly string $environment
    ) {
    }

    public static function fromAuthenticatedActor(array $actor, string $environment): self
    {
        $actorId = $actor['actor_id'] ?? null;
        $role = $actor['fiscal_record_execution_role'] ?? null;
        $requestId = $actor['request_id'] ?? null;
        $roles = $actor['roles'] ?? null;
        if (($actor['fiscal_record_execution_scope'] ?? null) !== true
            || !is_string($actorId) || trim($actorId) === '' || strlen($actorId) > 120
            || preg_match('//u', $actorId) !== 1
            || !is_string($role) || trim($role) === '' || strlen($role) > 80
            || !is_array($roles)
            || !is_string($requestId)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                strtolower($requestId)) !== 1
        ) {
            throw SifException::forbidden('UC-075 execution requires a server-authorized actor and transport request');
        }
        $role = strtoupper(trim($role));
        $authorized = false;
        foreach ($roles as $candidate) {
            if (is_string($candidate) && strtoupper(trim($candidate)) === $role) {
                $authorized = true;
                break;
            }
        }
        if (!$authorized) {
            throw SifException::forbidden('UC-075 execution role does not belong to the authenticated actor');
        }
        $environment = strtoupper(trim($environment));
        if (!in_array($environment, ['DEVELOPMENT', 'TEST', 'PREPRODUCTION', 'PRODUCTION'], true)) {
            throw SifException::unavailable('UC-075 execution environment is not configured');
        }
        return new self(trim($actorId), $role, strtolower($requestId), $environment);
    }

    public function payload(): array
    {
        return [
            'actor_type' => 'HUMAN',
            'actor_id' => $this->actorId,
            'actor_role' => $this->actorRole,
            'request_id' => $this->requestId,
            'source_environment' => $this->environment,
            'source_channel' => 'INTERNAL_API',
        ];
    }

    /** Append in the SAME transaction as registration/cancellation and queue. */
    public function record(\PDO $db, string $approvalEventUuid, array $result): string
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('UC-075 execution audit requires the fiscal transaction');
        }
        $approvalEventUuid = strtolower(trim($approvalEventUuid));
        $invoice = $result['uuid_factura'] ?? null;
        $hash = $result['hash'] ?? null;
        $queue = $result['queue_idempotency_key'] ?? null;
        $type = $result['record_type'] ?? null;
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                $approvalEventUuid) !== 1
            || !is_string($invoice)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                strtolower($invoice)) !== 1
            || !is_string($hash) || preg_match('/^[a-f0-9]{64}$/iD', $hash) !== 1
            || !is_string($queue) || !str_starts_with($queue, 'AEAT|') || strlen($queue) > 255
            || !in_array($type, ['ANULACIO', 'SUBSANACIO'], true)
            || !is_int($result['fiscal_order'] ?? null) || $result['fiscal_order'] < 1
            || ($result['idempotency_reused'] ?? null) !== false
        ) {
            throw SifException::conflict('UC-075 execution audit requires a new matching fiscal registration');
        }
        return (new SifAuditEventRepository())->append($db, [
            'request_id' => $this->requestId,
            'correlation_id' => $this->requestId,
            'causation_id' => $approvalEventUuid,
            'action' => 'FISCAL_RECORD_EXECUTED',
            'result' => 'SUCCEEDED',
            'resource_type' => 'FACTURA_REGISTRE',
            'resource_id' => (string) $result['fiscal_order'],
            'source_environment' => $this->environment,
            'source_channel' => 'INTERNAL_API',
            'actor_type' => 'HUMAN',
            'actor_id' => $this->actorId,
            'actor_role' => $this->actorRole,
            'reason_code' => $type,
            'changeset' => [
                'classification_event_uuid' => $approvalEventUuid,
                'uuid_factura' => strtolower($invoice),
                'record_type' => $type,
                'fiscal_order' => $result['fiscal_order'],
                'record_hash' => strtolower($hash),
                'queue_idempotency_key' => $queue,
                'execution' => $this->payload(),
            ],
        ]);
    }
}
