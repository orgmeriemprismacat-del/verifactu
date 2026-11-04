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
        $this->assertSqlSuccess($stmt, 'UC-011 claim INSERT SQLSTATE failed');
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
        $this->assertSqlSuccess($stmt, 'UC-011 claim lookup SQLSTATE failed');
        if ($row === false) {
            return null;
        }
        if (!is_array($row)) {
            throw SifException::unavailable('UC-011 claim lookup returned an invalid row');
        }
        return $row;
    }

    /** PDO ERRMODE_SILENT can yield an EOF-looking fetch with an SQL error. */
    private function assertSqlSuccess(\PDOStatement $statement, string $error): void
    {
        try {
            $sqlState = $statement->errorCode();
        } catch (\Throwable) {
            throw SifException::unavailable($error);
        }
        if ($sqlState !== '00000') {
            throw SifException::unavailable($error);
        }
    }
}
