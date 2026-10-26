<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-023: eligibility for a NEW installment on an already issued invoice.
 * Caller must lock the invoice and check linked rectifications in the SAME
 * database transaction. An old confirmed receipt can still be replayed via
 * PaymentService's idempotency path without re-running this new-write guard.
 */
final class InstallmentInvoiceEligibilityPolicy
{
    public function assertCanAllocate(array $invoice, bool $hasLinkedRectification): void
    {
        $status = strtoupper(trim((string) ($invoice['ESTAT_FACTURA'] ?? '')));
        $series = strtoupper(trim((string) ($invoice['TIPUS_SERIE'] ?? '')));
        $type = strtoupper(trim((string) ($invoice['TIPUS_FACTURA'] ?? '')));

        if ($status !== 'ISSUED' || $series === '' || $type === ''
            || $series === 'R' || str_starts_with($type, 'R')
            || $hasLinkedRectification
        ) {
            throw SifException::conflict(
                'Installment invoice has an inactive or rectified fiscal family'
            );
        }
    }
}
