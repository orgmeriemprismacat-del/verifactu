<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class FiscalCorrectionSourceGuard
{
    public function assertUsable(array $invoice, array $fiscalRecord): void
    {
        $recordType = strtoupper(trim((string) (
            $fiscalRecord['TIPUS_REGISTRE'] ?? ''
        )));
        if ($recordType !== 'ALTA') {
            throw SifException::conflict(
                'UC-005 requires the current original fiscal record to be an ALTA'
            );
        }

        $invoiceStatus = strtoupper(trim((string) (
            $invoice['ESTAT_FACTURA'] ?? ''
        )));
        $invoiceAeat = strtoupper(trim((string) (
            $invoice['ESTAT_AEAT'] ?? ''
        )));
        $recordAeat = strtoupper(trim((string) (
            $fiscalRecord['ESTAT_AEAT'] ?? ''
        )));

        if ($invoiceStatus === 'HISTORICAL'
            || $invoiceAeat === 'NO_VERIFACTU'
            || $recordAeat === 'NO_VERIFACTU'
        ) {
            throw SifException::conflict(
                'Historical NO_VERIFACTU invoice is outside UC-005 rectification'
            );
        }

        if ($invoiceAeat === 'REJECTED' || $recordAeat === 'REJECTED') {
            throw SifException::conflict(
                'Rejected AEAT invoice requires subsanation, not UC-005 rectification'
            );
        }

        if ($invoiceAeat !== ''
            && $recordAeat !== ''
            && !hash_equals($invoiceAeat, $recordAeat)
        ) {
            throw SifException::conflict(
                'AEAT state divergence must be reconciled before fiscal correction'
            );
        }
    }
}
