<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Require a verified server-produced fingerprint of the precise source
 * operation as well as the original fiscal snapshot fingerprint.
 */
final class FiscalNoEffectSourceEvidenceGuard
{
    public function assertVerified(
        array $proof,
        array $classification,
        string $invoiceUuid,
        string $fiscalFingerprint
    ): string {
        $operation = (string) ($classification['source_operation_type'] ?? '');
        $operationId = (string) ($classification['source_operation_id'] ?? '');
        $evidenceHash = strtolower(trim((string) ($proof['business_source_fingerprint'] ?? '')));
        $invoiceUuid = strtolower(trim($invoiceUuid));
        $sourceUuid = strtolower(trim((string) ($proof['invoice_uuid'] ?? '')));
        $sourceFiscalHash = strtolower(trim((string) ($proof['source_fingerprint'] ?? '')));

        if (($classification['decision'] ?? null) !== 'NO_FISCAL_EFFECT'
            || ($classification['source_uc'] ?? null) !== 'UC-74'
            || ($proof['no_fiscal_change'] ?? null) !== true
            || !hash_equals($invoiceUuid, $sourceUuid)
            || !hash_equals($operation, (string) ($proof['source_operation_type'] ?? ''))
            || !hash_equals($operationId, (string) ($proof['source_operation_id'] ?? ''))
            || preg_match('/^[a-f0-9]{64}$/D', $fiscalFingerprint) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $sourceFiscalHash) !== 1
            || !hash_equals($fiscalFingerprint, $sourceFiscalHash)
            || preg_match('/^[a-f0-9]{64}$/D', $evidenceHash) !== 1
        ) {
            throw SifException::conflict(
                'UC-074 business source is not verified or has changed'
            );
        }

        return $evidenceHash;
    }
}
