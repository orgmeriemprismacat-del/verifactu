<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Security/actor policy for the internal invoice endpoint.
 *
 * Fiscal/AEAT structures are deliberately outside this boundary. The immutable
 * fiscal snapshot and native AEAT fields are owned exclusively by
 * FiscalSnapshotFactory + FiscalMapper inside the invoice transaction.
 */
final class InternalInvoiceIssuePayloadPolicy
{
    public function __construct(
        private string $issuerNif = '',
        private string $issuerName = '',
        private bool $requireOfficialAeatSnapshot = false,
        private array $systemInformation = []
    ) {
    }

    public function prepare(array $payload, array $actor): array
    {
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        if ($actorId === '') {
            throw SifException::forbidden('Authenticated actor is required');
        }

        foreach (['aeat_fields', 'aeat_header', 'aeat'] as $forbidden) {
            if (array_key_exists($forbidden, $payload)) {
                throw SifException::validation(
                    'Native AEAT structures are server-owned and cannot be supplied by the caller'
                );
            }
        }

        // The generic issuer must not bypass the dedicated UC-005/UC-074
        // classification, authorization and confirmation boundary. Keep this
        // guard here, not in InvoiceService, which UC-005 legitimately reuses.
        // R2/R5 remain excluded by the existing shared fiscal validator.
        if (($payload['series'] ?? null) === 'R'
            || in_array($payload['type'] ?? null, ['R1', 'R2', 'R3', 'R4', 'R5'], true)) {
            throw SifException::validation(
                'Rectification operations must use the dedicated UC-005 endpoint'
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
