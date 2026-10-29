<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class HistoricalInvoiceLegacyCoverageRepository
{
    public function claim(
        \PDO $db,
        int $legacyInvoiceId,
        string $uuidFactura,
        string $idempotencyKey
    ): void {
        if ($legacyInvoiceId <= 0) {
            throw SifException::validation(
                'Historical invoice legacy coverage requires a positive legacy invoice ID'
            );
        }

        $stmt = $db->prepare(
            'INSERT INTO historical_invoice_legacy_coverage (
                SOURCE_TYPE, SOURCE_ID, UUID_FACTURA, IDEMPOTENCY_KEY
             ) VALUES (?, ?, ?, ?)'
        );
        if (!$stmt instanceof \PDOStatement) {
            throw SifException::unavailable('UC-011 claim INSERT preparation failed');
        }
        if ($stmt->execute([
            'HISTORIC_WEB_FACTURES',
            $legacyInvoiceId,
            $uuidFactura,
            $idempotencyKey,
        ]) !== true) {
            throw SifException::unavailable('UC-011 claim INSERT failed');
        }
    }

    public function findClaim(\PDO $db, int $legacyInvoiceId): ?array
    {
        if ($legacyInvoiceId <= 0) {
            throw SifException::validation(
                'Historical invoice legacy coverage requires a positive legacy invoice ID'
            );
        }

        $stmt = $db->prepare(
            'SELECT SOURCE_TYPE, SOURCE_ID, UUID_FACTURA, IDEMPOTENCY_KEY
             FROM historical_invoice_legacy_coverage
             WHERE SOURCE_TYPE = ? AND SOURCE_ID = ?
             LIMIT 1
             FOR UPDATE'
        );
        if (!$stmt instanceof \PDOStatement
            || $stmt->execute(['HISTORIC_WEB_FACTURES', $legacyInvoiceId]) !== true) {
            throw SifException::unavailable('UC-011 claim lookup failed');
        }
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }
}
