<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Validate the *classification* and the issued rectification referenced by
 * UC-027/072. This alone does not prove causal/monetary equivalence to a
 * specific enrolment cancellation, which needs a separate business ledger.
 */
final class CancellationRectificationEvidenceGuard
{
    public function assertApproved(
        ?array $event,
        string $originalUuid,
        array $rectificationInvoice,
        string $linkedMode
    ): void {
        $originalUuid = strtolower(trim($originalUuid));
        if ($event === null
            || $originalUuid === ''
            || strtoupper(trim((string) ($event['ACTION'] ?? ''))) !== 'FISCAL_CORRECTION_CLASSIFIED'
            || !in_array(strtoupper(trim((string) ($event['RESULT'] ?? ''))), ['SUCCEEDED', 'REUSED'], true)
            || strtoupper(trim((string) ($event['RESOURCE_TYPE'] ?? ''))) !== 'FACTURA'
            || strtolower(trim((string) ($event['RESOURCE_ID'] ?? ''))) !== $originalUuid
        ) {
            throw SifException::conflict('Rectification classification does not match cancellation original');
        }

        $encoded = $event['CHANGESET_JSON'] ?? null;
        if (!is_string($encoded) || trim($encoded) === '') {
            throw SifException::conflict('Rectification has no immutable UC-74 classification');
        }

        try {
            $changeset = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Rectification UC-74 classification JSON is malformed');
        }

        $classified = is_array($changeset)
            ? ($changeset['classification'] ?? null)
            : null;
        $type = strtoupper(trim((string) ($rectificationInvoice['TIPUS_FACTURA'] ?? '')));
        $series = strtoupper(trim((string) ($rectificationInvoice['TIPUS_SERIE'] ?? '')));
        $mode = strtoupper(trim($linkedMode));
        if (!is_array($classified)
            || strtoupper(trim((string) ($classified['decision'] ?? ''))) !== 'RECTIFICATION'
            || strtoupper(trim((string) ($classified['source_uc'] ?? ''))) !== 'UC-74'
            || trim((string) ($classified['reason_code'] ?? '')) === ''
            || trim((string) ($classified['policy_version'] ?? '')) === ''
            || trim((string) ($changeset['source_fingerprint'] ?? '')) === ''
            || $series !== 'R'
            || !in_array($type, ['R1', 'R3', 'R4'], true)
            || $type !== strtoupper(trim((string) ($classified['invoice_type'] ?? '')))
            || !in_array($mode, ['DIFERENCIES', 'SUBSTITUCIO'], true)
            || $mode !== strtoupper(trim((string) ($classified['rectification_mode'] ?? '')))
        ) {
            throw SifException::conflict(
                'Rectification invoice type/mode does not match an approved UC-74 classification'
            );
        }
    }
}
