<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

/** Reads independent WEB/SIF connections; no cross-database joins or writers. */
final class IdpagInspectionRepository
{
    public function candidates(\PDO $web, int $after, int $limit): array
    {
        return $this->read($web,
            'SELECT IDPAG, COUNT(*) AS ENROLLMENT_COUNT FROM inscripcions
             WHERE IDPAG > ? GROUP BY IDPAG HAVING COUNT(*) > 1
             ORDER BY IDPAG ASC LIMIT ' . ($limit + 1), [$after]);
    }

    public function snapshot(\PDO $web, \PDO $sif, int $idpag): array
    {
        return [
            'enrollments' => $this->read($web,
                'SELECT ID, IDPAG, TIPUS_INSC, `ANY`, MES, CURS, `INSC CURS` AS ACADEMIC_STATUS
                 FROM inscripcions WHERE IDPAG = ? ORDER BY ID ASC LIMIT 201', [$idpag]),
            'payments' => $this->read($sif,
                'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT, IMPORT, DS_ORDER
                 FROM payment_transaction WHERE IDPAG = ? ORDER BY ID ASC LIMIT 201', [$idpag]),
            'notifications' => $this->read($sif,
                'SELECT DS_ORDER, STATUS, SIGNATURE_VALID, IMPORT, RESPONSE_CODE
                 FROM redsys_notifications WHERE IDPAG = ? ORDER BY ID ASC LIMIT 201', [$idpag]),
            'signed_evidence' => $this->read($sif,
                'SELECT e.DS_ORDER, e.STATUS, e.IMPORT, e.RESPONSE_CODE
                 FROM redsys_signed_callback_evidence e WHERE e.DS_ORDER IN (
                    SELECT DS_ORDER FROM payment_transaction WHERE IDPAG = ?
                    UNION SELECT DS_ORDER FROM redsys_notifications WHERE IDPAG = ?
                    UNION SELECT DS_ORDER FROM fact_rels WHERE IDPAG = ?
                 ) ORDER BY e.ID ASC LIMIT 201', [$idpag, $idpag, $idpag]),
            'relations' => $this->read($sif,
                'SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, DS_ORDER
                 FROM fact_rels WHERE IDPAG = ? ORDER BY ID ASC LIMIT 201', [$idpag]),
            'allocations' => $this->read($sif,
                'SELECT pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO
                 FROM payment_allocation pa
                 JOIN payment_transaction p ON p.UUID_PAYMENT = pa.UUID_PAYMENT
                 WHERE p.IDPAG = ? ORDER BY pa.ID ASC LIMIT 201', [$idpag]),
            // Receipt values may contain bank identifiers: only their types leave SIF.
            'receipt_claims' => $this->read($sif,
                'SELECT c.UUID_PAYMENT, c.RECEIPT_TYPE FROM payment_external_receipt_claim c
                 JOIN payment_transaction p ON p.UUID_PAYMENT = c.UUID_PAYMENT
                 WHERE p.IDPAG = ? ORDER BY c.RECEIPT_KEY ASC LIMIT 201', [$idpag]),
        ];
    }

    private function read(\PDO $db, string $sql, array $params): array
    {
        $statement = $db->prepare($sql);
        if ($statement === false || !$statement->execute($params)) {
            throw new \RuntimeException('IDPAG inspection source unavailable', 503);
        }
        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }
}
