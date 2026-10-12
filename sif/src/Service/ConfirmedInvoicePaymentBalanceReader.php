<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Confirmed net invoice payments (not legacy receipt totals).
 *
 * The caller supplies an authoritative SIF PDO connection. Positive charges
 * and compensations increase paid balance; confirmed refunds decrease it.
 * Pending/rejected payments never count. Monetary arithmetic uses cents only.
 */
final class ConfirmedInvoicePaymentBalanceReader
{
    public function totalForInvoice(\PDO $db, string $uuidFactura): string
    {
        if (trim($uuidFactura) === '') {
            throw SifException::validation('Invoice UUID required for confirmed balance');
        }

        $stmt = $db->prepare(
            'SELECT pt.ESTAT, pt.TIPUS_MOVIMENT, pa.IMPORT_ASSIGNAT
             FROM payment_allocation pa
             INNER JOIN payment_transaction pt
                ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ?
             ORDER BY pa.ID'
        );
        $stmt->execute([$uuidFactura]);
        $cents = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if (strtoupper((string) ($row['ESTAT'] ?? '')) !== 'CONFIRMED') {
                continue;
            }
            $amount = $this->cents($row['IMPORT_ASSIGNAT'] ?? null);
            if ($amount <= 0) {
                throw SifException::conflict('Confirmed invoice allocation has invalid amount');
            }
            $type = strtoupper((string) ($row['TIPUS_MOVIMENT'] ?? ''));
            if ($type === 'CHARGE' || $type === 'COMPENSATION') {
                $cents += $amount;
            } elseif ($type === 'REFUND') {
                $cents -= $amount;
            } else {
                throw SifException::conflict('Unknown confirmed movement type in invoice balance');
            }
            if ($cents < 0) {
                throw SifException::conflict('Confirmed invoice balance cannot be negative');
            }
        }

        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Confirmed invoice money must be exact');
        }
        $raw = trim((string) $value);
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Confirmed invoice money must be exact');
        }
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }
}
