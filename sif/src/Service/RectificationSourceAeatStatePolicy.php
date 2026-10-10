<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-005: approval of the original AEAT state before sending its rectification.
 *
 * This policy is pure: it does not consult or mutate the queue or issue fiscal
 * invoices. It is stricter than FiscalCorrectionSourceGuard, which also accepts
 * an original that has not yet been transmitted.
 */
final class RectificationSourceAeatStatePolicy
{
    public function __construct(private ?FiscalCorrectionSourceGuard $sourceGuard = null)
    {
        $this->sourceGuard ??= new FiscalCorrectionSourceGuard();
    }

    public function assertAccepted(array $originalInvoice, array $originalFiscalRecord): void
    {
        $this->sourceGuard->assertUsable($originalInvoice, $originalFiscalRecord);

        $invoiceState = strtoupper(trim((string) ($originalInvoice['ESTAT_AEAT'] ?? '')));
        $recordState = strtoupper(trim((string) ($originalFiscalRecord['ESTAT_AEAT'] ?? '')));

        if (!hash_equals($invoiceState, $recordState)) {
            throw SifException::conflict(
                'Rectification source AEAT state is divergent'
            );
        }

        if (!in_array($invoiceState, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS'], true)) {
            throw SifException::conflict(
                'Rectification source must be accepted by AEAT before sending the rectification'
            );
        }
    }
}
