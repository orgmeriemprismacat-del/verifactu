<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * An approved UC-074 rectification decision is NOT evidence that cancelling an
 * enrolment has no fiscal effect. This guard is deliberately fail-closed until
 * a distinct, source-bound NO_FISCAL_EFFECT classification is implemented.
 */
final class CancellationNoFiscalEffectEvidenceGuard
{
    public function assertApproved(?array $event, string $originalUuid): void
    {
        $originalUuid = strtolower(trim($originalUuid));
        if ($originalUuid === ''
            || $event === null
            || strtoupper(trim((string) ($event['ACTION'] ?? ''))) !== 'FISCAL_CORRECTION_CLASSIFIED'
            || !in_array(strtoupper(trim((string) ($event['RESULT'] ?? ''))), ['SUCCEEDED', 'REUSED'], true)
            || strtoupper(trim((string) ($event['RESOURCE_TYPE'] ?? ''))) !== 'FACTURA'
            || strtolower(trim((string) ($event['RESOURCE_ID'] ?? ''))) !== $originalUuid
        ) {
            throw SifException::conflict(
                'UC-74 fiscal classification evidence does not match cancellation invoice'
            );
        }

        $encoded = $event['CHANGESET_JSON'] ?? null;
        if (!is_string($encoded) || trim($encoded) === '') {
            throw SifException::conflict('Cancellation lacks an immutable UC-74 fiscal decision');
        }

        try {
            $changeset = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Cancellation UC-74 fiscal decision is malformed');
        }

        $classification = is_array($changeset)
            ? ($changeset['classification'] ?? null)
            : null;
        if (!is_array($classification)
            || strtoupper(trim((string) ($classification['source_uc'] ?? ''))) !== 'UC-74'
            || strtoupper(trim((string) ($classification['decision'] ?? ''))) !== 'NO_FISCAL_EFFECT'
            || trim((string) ($classification['reason_code'] ?? '')) === ''
            || trim((string) ($classification['policy_version'] ?? '')) === ''
            || trim((string) ($changeset['source_fingerprint'] ?? '')) === ''
            || trim((string) ($classification['invoice_type'] ?? '')) !== ''
            || trim((string) ($classification['rectification_mode'] ?? '')) !== ''
        ) {
            throw SifException::conflict(
                'UC-74 classification does not explicitly approve NO_FISCAL_EFFECT for this invoice'
            );
        }
    }
}
