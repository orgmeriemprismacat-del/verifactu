<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Boundary policy for the generic internal invoice endpoint.
 *
 * AEAT register fields are deliberately NOT accepted here. In PREPRODUCTION and
 * PRODUCTION they are derived centrally by RegistrationSnapshot/AeatInvoiceRecordMapper
 * from the immutable invoice payload and server-owned SIF identity.
 */
final class InternalInvoiceIssuePayloadPolicy
{
    public function __construct(
        private string $issuerNif,
        private string $issuerName,
        private bool $requireOfficialAeatSnapshot = false,
        private array $systemInformation = []
    ) {
        $this->issuerNif = strtoupper(trim($this->issuerNif));
        $this->issuerName = trim($this->issuerName);
    }

    public function prepare(array $payload, array $actor): array
    {
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        if ($actorId === '') {
            throw SifException::forbidden('Authenticated actor is required');
        }

        if (array_key_exists('aeat_fields', $payload) || array_key_exists('aeat_header', $payload)) {
            throw SifException::validation(
                'AEAT fields are server-derived and cannot be supplied by invoice channels'
            );
        }

        if (!empty($payload['emesa_abans_cobrament']) || !empty($payload['uc004_invoice_before_payment'])) {
            throw SifException::validation(
                'Invoice-before-payment operations must use the dedicated UC-004 endpoint'
            );
        }

        $sourceChannel = strtoupper(trim((string) ($payload['source_channel'] ?? '')));
        if ($sourceChannel === 'REDSYS') {
            throw SifException::validation(
                'Redsys invoices must be issued from the validated Redsys callback flow'
            );
        }

        $payment = $payload['payment'] ?? null;
        if (is_array($payment)) {
            $method = strtoupper(trim((string) ($payment['method'] ?? '')));
            $paymentChannel = strtoupper(trim((string) ($payment['source_channel'] ?? '')));
            if ($method === 'REDSYS' || $paymentChannel === 'REDSYS') {
                throw SifException::validation(
                    'Redsys payments must be created from the validated Redsys callback flow'
                );
            }
        }

        $payload['created_by'] = $actorId;
        $fallbackRequestId = trim((string) ($payload['idempotency_key'] ?? ''));
        $payload['request_id'] = trim((string) ($actor['request_id'] ?? '')) ?: $fallbackRequestId;
        $payload['correlation_id'] = trim((string) ($payload['correlation_id'] ?? ''))
            ?: $payload['request_id'];
        $roles = $actor['roles'] ?? [];
        $matchedRole = trim((string) ($actor['invoice_issue_role'] ?? ''));
        $payload['actor_role'] = $matchedRole !== ''
            ? $matchedRole
            : (is_array($roles) && $roles !== [] ? (string) reset($roles) : null);
        $payload['actor_type'] = 'SYSTEM';

        return $payload;
    }
}
