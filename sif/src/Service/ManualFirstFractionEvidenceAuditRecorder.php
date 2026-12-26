<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * The canonical SIF audit writer, NOT a second fiscal or payment writer.
 * Caller is the independently authenticated atomic fiscal owner and must
 * invoke this INSIDE its issuance transaction, before the postcondition
 * reader. Signed receipt evidence is already validated by UC023 gate.
 *
 * This does not authorize an invoice or independently certify a bank receipt.
 */
final class ManualFirstFractionEvidenceAuditRecorder
{
    public function __construct(private ?SifAuditEventRepository $events = null)
    {
        $this->events ??= new SifAuditEventRepository();
    }

    /**
     * Must run BEFORE the canonical fiscal writer, not only afterwards.
     * This verifies an authenticated internal SIF actor envelope; it is NOT
     * authorization to override the separately approved fiscal/bank source.
     *
     * @return array{environment:string,request_id:string,actor_id:string,actor_role:string}
     */
    public function requireAuthorizedActor(array $actor, string $environment): array
    {
        $env = match (strtolower(trim($environment))) {
            'development' => 'DEVELOPMENT',
            'test' => 'TEST',
            'preproduction' => 'PREPRODUCTION',
            'production' => (ManualLinkedRuntime::active('UC023',true)||ManualLinkedRuntime::active('LATER',true)) ? 'PRODUCTION' : throw SifException::unavailable('Production workspace context required'),
            default => null,
        };
        $request = $actor['request_id'] ?? null;
        $actorId = $actor['actor_id'] ?? null;
        $role = $actor['actor_role'] ?? null;
        if ($env === null
            || !is_string($request)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $request) !== 1
            || !self::safeActor($actorId, 120)
            || !self::safeActor($role, 80)
            || ($actor['authenticated_internal'] ?? null) !== true
        ) {
            throw SifException::forbidden('First manual fiscal evidence audit requires authenticated internal actor');
        }
        // Issuing an F1 and recording an installment are separate privileged
        // actions. Reuse their established SIF role controls: a nonempty
        // internal role is not sufficient to authorize a fiscal write.
        foreach (['SIF_INVOICE_ISSUE_WRITE_ROLES', 'SIF_INSTALLMENT_PAYMENT_WRITE_ROLES'] as $configKey) {
            $configured = getenv($configKey);
            $allowed = !is_string($configured) ? [] : array_values(array_filter(
                array_map(static fn (string $item): string => strtoupper(trim($item)), explode(',', $configured)),
                static fn (string $item): bool => $item !== ''
            ));
            if ($role !== strtoupper($role) || !in_array($role, $allowed, true)) {
                throw SifException::forbidden('First manual fiscal issuer role is not authorized');
            }
        }
        // This role must come from the authenticated envelope, not from
        // an uncorroborated scalar selected by the caller. No role list =
        // no authorization for a first manual fiscal write.
        if (!is_array($actor['roles'] ?? null) || !in_array($role, $actor['roles'], true)) {
            throw SifException::forbidden('First manual actor roles do not match the authenticated envelope');
        }
        return [
            'environment' => $env,
            'request_id' => $request,
            'actor_id' => $actorId,
            'actor_role' => $role,
        ];
    }

    public function append(PDO $db, array $prepared, array $issued, array $actor, string $environment): string
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('First manual fiscal evidence audit requires active SIF transaction');
        }
        $identity = $this->requireAuthorizedActor($actor, $environment);
        $env = $identity['environment'];
        $request = $identity['request_id'];
        $actorId = $identity['actor_id'];
        $role = $identity['actor_role'];

        $payload = $prepared['invoice_payload'] ?? null;
        $invoice = $issued['uuid_factura'] ?? null;
        $payment = $issued['uuid_payment'] ?? null;
        $operation = is_array($payload) ? ($payload['uuid_operation'] ?? null) : null;
        $reference = is_array($payload) ? ($payload['payment']['reference'] ?? null) : null;
        $evidenceId = $prepared['evidence_id'] ?? null;
        $digest = $prepared['evidence_sha256'] ?? null;
        $amount = is_array($payload) ? ($payload['totals']['total'] ?? null) : null;
        $inscription = is_array($payload) ? ($payload['relations'][0]['source_id'] ?? null) : null;

        if (($prepared['status'] ?? null) !== 'VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED'
            || ($prepared['requires_atomic_issuer'] ?? null) !== true
            || ($issued['ok'] ?? null) !== true
            || ($issued['idempotency_reused'] ?? null) !== false
            || !self::uuid($invoice) || !self::uuid($payment)
            || !self::uuid($operation) || !self::uuid($evidenceId)
            || !is_string($digest) || preg_match('/^[a-f0-9]{64}$/D', $digest) !== 1
            || ($issued['evidence_id'] ?? null) !== $evidenceId
            || ($issued['evidence_sha256'] ?? null) !== $digest
            || !is_int($inscription) || $inscription <= 0
            || !is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1
            || $amount === '0.00'
            || !is_string($reference) || trim($reference) !== $reference
            || $reference === '' || strlen($reference) > 120
            || ($payload['source_channel'] ?? null) !== 'INTRANET'
            || ($payload['type'] ?? null) !== 'F1'
            || ($payload['payment']['movement_type'] ?? null) !== 'CHARGE'
            || !in_array($payload['payment']['method'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
            || ($payload['payment']['source_channel'] ?? null) !== 'INTRANET'
            || ($payload['payment']['amount'] ?? null) !== $amount
            || ($payload['payment']['idempotency_key'] ?? null)
                !== 'PAYMENT|' . ($payload['idempotency_key'] ?? '')
            || !in_array($payload['payment']['ds_order'] ?? null, [null, ''], true)
            || ($payload['payment']['allocation_type'] ?? null) !== 'INSTALLMENT_PAYMENT') {
            throw SifException::conflict('First manual fiscal evidence and issued payment do not match');
        }

        return $this->events->append($db, [
            'request_id' => $request,
            'correlation_id' => 'UC023|MANUAL|' . $payment,
            'action' => 'CREATE',
            'result' => 'SUCCEEDED',
            'resource_type' => 'PAYMENT',
            'resource_id' => $payment,
            'source_environment' => $env,
            'source_channel' => 'INTRANET',
            'actor_type' => 'HUMAN',
            'actor_id' => $actorId,
            'actor_role' => $role,
            'reason_code' => ($prepared['later_installment']??false)===true?'UC023_LATER_MANUAL_F1':'UC023_FIRST_MANUAL_F1',
            'changeset' => [
                'uuid_factura' => $invoice,
                'uuid_payment' => $payment,
                'uuid_operation' => $operation,
                'inscription_id' => $inscription,
                'evidence_id' => $evidenceId,
                'evidence_sha256' => $digest,
                'evidence_provenance' => $prepared['evidence_provenance'] ?? null,
                'bank_provider_signed' => false,
                'receipt_reference_hash' => hash('sha256', $reference),
                'amount' => $amount,
            ],
        ]);
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value) === 1;
    }

    private static function safeActor(mixed $value, int $max): bool
    {
        return is_string($value) && $value !== '' && strlen($value) <= $max
            && trim($value) === $value
            && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1;
    }
}

