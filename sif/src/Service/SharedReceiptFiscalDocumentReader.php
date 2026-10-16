<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * SIF-locked read of EVERY invoice allocated to one confirmed Redsys receipt.
 * Called by InvoiceService's in-transaction callback BEFORE the only COMMIT.
 *
 * No invoice or payment is written here. A failed reconciliation aborts the
 * whole settlement instead of creating a postcommit worker incident.
 */
final class SharedReceiptFiscalDocumentReader
{
    public function projectLocked(PDO $db, array $settled, string $receiptAmount): array
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Shared fiscal document validation requires the settlement transaction');
        }
        $allocations = $settled['invoice_allocations'] ?? null;
        if (!is_array($allocations) || $allocations === []) {
            throw SifException::conflict('Shared receipt has no invoice allocations');
        }
        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, NUM_VISIBLE, ESTAT_FACTURA, ESTAT_COBRAMENT, ESTAT_AEAT
             FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
        );
        if ($stmt === false) {
            throw SifException::unavailable('Shared fiscal document reader unavailable');
        }
        $documents = [];
        foreach ($allocations as $allocation) {
            if (!is_array($allocation)
                || !is_string($allocation['uuid_factura'] ?? null)
                || !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $allocation['uuid_factura'])) {
                throw SifException::validation('Invalid allocated shared invoice identity');
            }
            $uuid = strtolower($allocation['uuid_factura']);
            $stmt->execute([$uuid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw SifException::conflict('Shared receipt references a missing locked fiscal invoice');
            }
            $row['uuid_factura'] = $uuid;
            $documents[] = $row;
        }

        return SharedReceiptFiscalDocuments::project($settled, $receiptAmount, $documents);
    }
}
