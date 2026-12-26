<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Canonical audit repositories for a newly issued UC023 first MANUAL F1.
 * The handoff separately writes/validates the matching PAYMENT evidence audit.
 * No invoice or bank-state writer is introduced here.
 */
final class ManualFirstFractionCanonicalInvoiceAudit
{
    public function append(PDO $db, array $payload, array $issued): void
    {
        if (!$db->inTransaction()
            || ($issued['ok'] ?? null) !== true
            || ($issued['idempotency_reused'] ?? null) !== false
            || !is_string($issued['uuid_factura'] ?? null)
            || !is_string($issued['uuid_payment'] ?? null)
            || !is_string($payload['idempotency_key'] ?? null)) {
            throw SifException::conflict('UC023 canonical invoice audit requires a newly settled fiscal F1');
        }
        $key = $payload['idempotency_key'];
        $environment = match (getenv('SIF_ENV')) {
            'development' => 'DEVELOPMENT',
            'test' => 'TEST',
            'preproduction' => 'PREPRODUCTION',
            'production' => (ManualLinkedRuntime::active('UC023',true)||ManualLinkedRuntime::active('LATER',true)) ? 'PRODUCTION' : throw SifException::unavailable('Production workspace context required'),
            default => throw SifException::unavailable('UC023 audit environment is not authorized'),
        };
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
            ->format('Y-m-d H:i:s.u');
        $snapshot = [
            'uuid_factura' => $issued['uuid_factura'],
            'uuid_payment' => $issued['uuid_payment'],
            'num_visible' => $issued['num_visible'] ?? null,
            'evidence_id' => $issued['evidence_id'] ?? null,
            'evidence_sha256' => $issued['evidence_sha256'] ?? null,
            'evidence_provenance' => $issued['evidence_provenance'] ?? null,
            'bank_provider_signed' => false,
            'idempotency_reused' => false,
        ];
        (new OperationalEventRepository(new UuidGenerator()))->append($db, [
            'operation_type' => 'ISSUE_INVOICE',
            'source_type' => 'INSCRIPCIO',
            'source_id' => (string) $payload['relations'][0]['source_id'],
            'uuid_factura' => $issued['uuid_factura'],
            'uuid_payment' => $issued['uuid_payment'],
            'fiscal_impact' => 'INVOICE_ISSUED',
            'economic_impact' => 'PAYMENT_RECORDED',
            'status' => 'COMPLETED',
            'reason_code' => 'UC023_FIRST_MANUAL_F1',
            'after_snapshot' => $snapshot,
            'actor_type' => 'PROCESS',
            'actor_id' => 'UC023_ATOMIC_OWNER',
            'actor_role' => 'FISCAL_SETTLEMENT',
            'source_channel' => 'INTRANET',
            'correlation_id' => $key,
            'occurred_at' => $now,
        ]);
        (new SifAuditEventRepository(new UuidGenerator()))->append($db, [
            'request_id' => $key,
            'correlation_id' => $key,
            'action' => 'ISSUE_INVOICE',
            'result' => 'SUCCEEDED',
            'resource_type' => 'FACTURA',
            'resource_id' => $issued['uuid_factura'],
            'source_environment' => $environment,
            'source_channel' => 'INTRANET',
            'actor_type' => 'PROCESS',
            'actor_id' => 'UC023_ATOMIC_OWNER',
            'actor_role' => 'FISCAL_SETTLEMENT',
            'reason_code' => 'INVOICE_ISSUED',
            'after_snapshot' => $snapshot,
            'changeset' => [
                'idempotency_key' => $key,
                'uuid_payment' => $issued['uuid_payment'],
                'evidence_id' => $issued['evidence_id'] ?? null,
                'evidence_sha256' => $issued['evidence_sha256'] ?? null,
            ],
            'occurred_at' => $now,
        ]);
    }
}
