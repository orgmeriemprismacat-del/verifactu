<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

/** Reads independent WEB/SIF connections; no cross-database joins or writers. */
final class IdpagInspectionRepository
{
    public function candidates(\PDO $web, int|string $after, int $limit): array
    {
        return $this->read($web,
            'SELECT IDPAG, COUNT(*) AS ENROLLMENT_COUNT FROM inscripcions
             WHERE IDPAG > ? GROUP BY IDPAG HAVING COUNT(*) > 1
             ORDER BY IDPAG ASC LIMIT ' . ($limit + 1), [$after]);
    }

    public function snapshot(\PDO $web, \PDO $sif, int|string $idpag): array
    {
        return [
            'enrollments' => $this->read($web,
                'SELECT ID, IDPAG, TIPUS_INSC, `ANY`, MES, CURS, `INSC CURS` AS ACADEMIC_STATUS
                 FROM inscripcions WHERE IDPAG = ? ORDER BY ID ASC LIMIT 201', [$idpag]),
            // An intent can exist without notification or confirmed payment.
            // The snapshot JSON contains private checkout data; never expose it.
            'intents' => $this->read($sif,
                'SELECT UUID_INTENT, DS_ORDER, SOURCE_TYPE, EXPECTED_AMOUNT, CURRENCY, STATUS, EXPIRES_AT
                 FROM redsys_payment_intent WHERE IDPAG = ?
                 ORDER BY CREATED_AT ASC, UUID_INTENT ASC LIMIT 201', [$idpag]),
            // Operational status only: no LAST_ERROR or RESULT_JSON free text.
            'jobs' => $this->read($sif,
                'SELECT q.UUID_JOB, q.UUID_INTENT, i.DS_ORDER, q.STATUS, q.ATTEMPTS,
                        q.UUID_PAYMENT, q.UUID_FACTURA
                 FROM redsys_callback_queue q
                 JOIN redsys_payment_intent i ON i.UUID_INTENT = q.UUID_INTENT
                 WHERE i.IDPAG = ? ORDER BY q.ID ASC LIMIT 201', [$idpag]),
            'payments' => $this->read($sif,
                'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT, IMPORT, DS_ORDER
                 FROM payment_transaction WHERE IDPAG = ? ORDER BY ID ASC LIMIT 201', [$idpag]),
            'notifications' => $this->read($sif,
                'SELECT DS_ORDER, STATUS, SIGNATURE_VALID, IMPORT, RESPONSE_CODE
                 FROM redsys_notifications WHERE IDPAG = ? ORDER BY ID ASC LIMIT 201', [$idpag]),
            'signed_evidence' => $this->read($sif,
                'SELECT e.DS_ORDER, e.STATUS, e.IMPORT, e.RESPONSE_CODE
                 FROM redsys_signed_callback_evidence e
                 WHERE (
                    EXISTS (SELECT 1 FROM payment_transaction p
                            WHERE p.IDPAG = ? AND p.DS_ORDER = e.DS_ORDER
                              AND BINARY e.DS_ORDER = BINARY p.DS_ORDER)
                    OR EXISTS (SELECT 1 FROM redsys_notifications n
                               WHERE n.IDPAG = ? AND n.DS_ORDER = e.DS_ORDER
                                 AND BINARY e.DS_ORDER = BINARY n.DS_ORDER)
                    OR EXISTS (SELECT 1 FROM fact_rels r
                               WHERE r.IDPAG = ? AND r.DS_ORDER = e.DS_ORDER
                                 AND BINARY e.DS_ORDER = BINARY r.DS_ORDER)
                    OR EXISTS (SELECT 1 FROM redsys_payment_intent i
                               WHERE i.IDPAG = ? AND i.DS_ORDER = e.DS_ORDER
                                 AND BINARY e.DS_ORDER = BINARY i.DS_ORDER)
                 ) ORDER BY e.ID ASC LIMIT 201', [$idpag, $idpag, $idpag, $idpag]),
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
