<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class StudentEconomicReadRepository
{
    public function findDirectInvoiceUuidsByEnrollmentIds(\PDO $db, array $enrollmentIds): array
    {
        $enrollmentIds = $this->normalizeIds($enrollmentIds);
        if ($enrollmentIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($enrollmentIds), '?'));
        $stmt = $db->prepare(
            "SELECT DISTINCT UUID_FACTURA
             FROM fact_rels
             WHERE SOURCE_TYPE = 'INSCRIPCIO'
               AND SOURCE_ID IN ({$placeholders})
             ORDER BY UUID_FACTURA ASC"
        );
        $stmt->execute($enrollmentIds);

        return array_values(array_filter(array_map(
            static fn (array $row): string => trim((string) ($row['UUID_FACTURA'] ?? '')),
            $stmt->fetchAll(\PDO::FETCH_ASSOC)
        )));
    }

    public function findAdjacentInvoiceUuids(\PDO $db, array $invoiceUuids): array
    {
        $invoiceUuids = $this->normalizeStrings($invoiceUuids, 36);
        if ($invoiceUuids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($invoiceUuids), '?'));
        $params = array_merge($invoiceUuids, $invoiceUuids);
        $stmt = $db->prepare(
            "SELECT UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA
             FROM factura_rectificacio
             WHERE UUID_FACTURA_RECTIFICATIVA IN ({$placeholders})
                OR UUID_FACTURA_RECTIFICADA IN ({$placeholders})"
        );
        $stmt->execute($params);

        $result = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            foreach (['UUID_FACTURA_RECTIFICATIVA', 'UUID_FACTURA_RECTIFICADA'] as $column) {
                $uuid = trim((string) ($row[$column] ?? ''));
                if ($uuid !== '') {
                    $result[$uuid] = true;
                }
            }
        }

        return array_keys($result);
    }

    public function findPayments(\PDO $db, array $invoiceUuids, array $enrollmentIds): array
    {
        $invoiceUuids = $this->normalizeStrings($invoiceUuids, 36);
        $enrollmentIds = $this->normalizeIds($enrollmentIds);
        if ($invoiceUuids === [] && $enrollmentIds === []) {
            return [];
        }

        $where = [];
        $params = [];

        if ($invoiceUuids !== [] && $enrollmentIds !== []) {
            $invoicePlaceholders = implode(',', array_fill(0, count($invoiceUuids), '?'));
            $scopePlaceholders = implode(',', array_fill(0, count($enrollmentIds), '?'));

            $where[] = "EXISTS (
                SELECT 1
                FROM payment_allocation pa
                WHERE pa.UUID_PAYMENT = pt.UUID_PAYMENT
                  AND pa.UUID_FACTURA IN ({$invoicePlaceholders})
                  AND EXISTS (
                    SELECT 1
                    FROM fact_rels rel_scope
                    WHERE rel_scope.UUID_FACTURA = pa.UUID_FACTURA
                      AND rel_scope.SOURCE_TYPE = 'INSCRIPCIO'
                      AND rel_scope.SOURCE_ID IN ({$scopePlaceholders})
                  )
                  AND NOT EXISTS (
                    SELECT 1
                    FROM fact_rels rel_other
                    WHERE rel_other.UUID_FACTURA = pa.UUID_FACTURA
                      AND rel_other.SOURCE_TYPE = 'INSCRIPCIO'
                      AND rel_other.SOURCE_ID NOT IN ({$scopePlaceholders})
                  )
            )";
            $params = array_merge(
                $params,
                $invoiceUuids,
                $enrollmentIds,
                $enrollmentIds
            );
        }

        if ($enrollmentIds !== []) {
            $placeholders = implode(',', array_fill(0, count($enrollmentIds), '?'));
            $where[] = "EXISTS (
                SELECT 1
                FROM enrollment_fund_movement efm
                WHERE efm.UUID_PAYMENT = pt.UUID_PAYMENT
                  AND (
                    efm.ID_INSC_ORIGEN IN ({$placeholders})
                    OR efm.ID_INSC_DESTI IN ({$placeholders})
                  )
            )";
            $params = array_merge($params, $enrollmentIds, $enrollmentIds);
        }

        $stmt = $db->prepare(
            'SELECT pt.UUID_PAYMENT, pt.TIPUS_MOVIMENT, pt.METODE, pt.SOURCE_CHANNEL,
                    pt.IMPORT, pt.DATA_MOVIMENT, pt.PROVIDER_REF, pt.DS_ORDER,
                    pt.IDPAG, pt.REFERENCIA_BANCARIA, pt.ESTAT, pt.CREATED_AT
             FROM payment_transaction pt
             WHERE (' . implode(' OR ', $where) . ')
             ORDER BY pt.DATA_MOVIMENT ASC, pt.ID ASC'
        );
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findAllocations(\PDO $db, array $invoiceUuids, array $paymentUuids): array
    {
        $invoiceUuids = $this->normalizeStrings($invoiceUuids, 36);
        $paymentUuids = $this->normalizeStrings($paymentUuids, 36);
        if ($invoiceUuids === [] || $paymentUuids === []) {
            return [];
        }

        $invoicePlaceholders = implode(',', array_fill(0, count($invoiceUuids), '?'));
        $paymentPlaceholders = implode(',', array_fill(0, count($paymentUuids), '?'));
        $stmt = $db->prepare(
            "SELECT pa.ID, pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT,
                    pa.TIPUS_ASSIGNACIO, pa.CREATED_AT
             FROM payment_allocation pa
             WHERE pa.UUID_FACTURA IN ({$invoicePlaceholders})
               AND pa.UUID_PAYMENT IN ({$paymentPlaceholders})
             ORDER BY pa.CREATED_AT ASC, pa.ID ASC"
        );
        $stmt->execute(array_merge($invoiceUuids, $paymentUuids));

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findFundMovements(\PDO $db, array $enrollmentIds): array
    {
        $enrollmentIds = $this->normalizeIds($enrollmentIds);
        if ($enrollmentIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($enrollmentIds), '?'));
        $stmt = $db->prepare(
            "SELECT UUID_MOVEMENT, MOVEMENT_TYPE, ORDRE, UUID_PAYMENT, UUID_CREDIT,
                    UUID_FACTURA, ID_FACTURA_LINIA, ID_INSC_ORIGEN, ID_INSC_DESTI,
                    IMPORT, CURRENCY, UUID_OPERATION, CORRELATION_ID,
                    REVERSES_UUID_MOVEMENT, NOTES, CREATED_AT
             FROM enrollment_fund_movement
             WHERE ID_INSC_ORIGEN IN ({$placeholders})
                OR ID_INSC_DESTI IN ({$placeholders})
             ORDER BY CREATED_AT ASC, ID ASC"
        );
        $stmt->execute(array_merge($enrollmentIds, $enrollmentIds));

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findCredits(\PDO $db, array $invoiceUuids, array $enrollmentIds): array
    {
        $invoiceUuids = $this->normalizeStrings($invoiceUuids, 36);
        $enrollmentIds = $this->normalizeIds($enrollmentIds);
        $where = [];
        $params = [];

        if ($enrollmentIds !== []) {
            $placeholders = implode(',', array_fill(0, count($enrollmentIds), '?'));
            $where[] = "(SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID IN ({$placeholders}))";
            $params = array_merge($params, $enrollmentIds);
        }

        if ($invoiceUuids !== [] && $enrollmentIds !== []) {
            $invoicePlaceholders = implode(',', array_fill(0, count($invoiceUuids), '?'));
            $scopePlaceholders = implode(',', array_fill(0, count($enrollmentIds), '?'));

            $where[] = "(
                (
                    UUID_FACTURA_ORIGEN IN ({$invoicePlaceholders})
                    OR UUID_FACTURA_RECTIFICATIVA IN ({$invoicePlaceholders})
                )
                AND EXISTS (
                    SELECT 1
                    FROM fact_rels rel_scope
                    WHERE rel_scope.UUID_FACTURA = COALESCE(
                        credit_balance.UUID_FACTURA_ORIGEN,
                        credit_balance.UUID_FACTURA_RECTIFICATIVA
                    )
                      AND rel_scope.SOURCE_TYPE = 'INSCRIPCIO'
                      AND rel_scope.SOURCE_ID IN ({$scopePlaceholders})
                )
                AND NOT EXISTS (
                    SELECT 1
                    FROM fact_rels rel_other
                    WHERE rel_other.UUID_FACTURA = COALESCE(
                        credit_balance.UUID_FACTURA_ORIGEN,
                        credit_balance.UUID_FACTURA_RECTIFICATIVA
                    )
                      AND rel_other.SOURCE_TYPE = 'INSCRIPCIO'
                      AND rel_other.SOURCE_ID NOT IN ({$scopePlaceholders})
                )
            )";
            $params = array_merge(
                $params,
                $invoiceUuids,
                $invoiceUuids,
                $enrollmentIds,
                $enrollmentIds
            );
        }

        if ($where === []) {
            return [];
        }

        $stmt = $db->prepare(
            'SELECT UUID_CREDIT, HOLDER_TYPE, HOLDER_ID, HOLDER_NIF_CIF, HOLDER_NOM_RAO,
                    IMPORT_ORIGINAL, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID,
                    UUID_FACTURA_ORIGEN, UUID_FACTURA_RECTIFICATIVA,
                    REVIEW_AFTER, ESTAT, CREATED_AT
             FROM credit_balance
             WHERE (' . implode(' OR ', $where) . ')
             ORDER BY CREATED_AT ASC, ID ASC'
        );
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findIncidents(
        \PDO $db,
        array $invoiceUuids,
        array $paymentUuids,
        array $enrollmentIds
    ): array {
        $invoiceUuids = $this->normalizeStrings($invoiceUuids, 36);
        $paymentUuids = $this->normalizeStrings($paymentUuids, 36);
        $enrollmentIds = $this->normalizeIds($enrollmentIds);

        $where = [];
        $params = [];

        if ($invoiceUuids !== []) {
            $placeholders = implode(',', array_fill(0, count($invoiceUuids), '?'));
            $where[] = "UUID_FACTURA IN ({$placeholders})";
            $params = array_merge($params, $invoiceUuids);
        }

        if ($paymentUuids !== []) {
            $placeholders = implode(',', array_fill(0, count($paymentUuids), '?'));
            $where[] = "UUID_PAYMENT IN ({$placeholders})";
            $params = array_merge($params, $paymentUuids);
        }

        if ($enrollmentIds !== []) {
            $placeholders = implode(',', array_fill(0, count($enrollmentIds), '?'));
            $where[] = "(SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID IN ({$placeholders}))";
            $params = array_merge($params, $enrollmentIds);
        }

        if ($where === []) {
            return [];
        }

        $stmt = $db->prepare(
            'SELECT ID, UUID_INCIDENT, UUID_FACTURA, UUID_PAYMENT, RESOURCE_TYPE,
                    RESOURCE_ID, SOURCE_TYPE, SOURCE_ID, TIPUS_INCIDENCIA,
                    SEVERITY, ESTAT, REASON_CODE, CREATED_AT, UPDATED_AT
             FROM errors_verifactu
             WHERE (' . implode(' OR ', $where) . ')
             ORDER BY CREATED_AT DESC, ID DESC
             LIMIT 200'
        );
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function normalizeIds(array $values): array
    {
        $result = [];
        foreach ($values as $value) {
            if ((!is_int($value) && !ctype_digit((string) $value)) || (int) $value < 1) {
                throw SifException::validation('Invalid enrollment id');
            }
            $result[(int) $value] = true;
        }

        if (count($result) > 200) {
            throw SifException::validation('Too many enrollment ids');
        }

        return array_keys($result);
    }

    private function normalizeStrings(array $values, int $maxLength): array
    {
        $result = [];
        foreach ($values as $value) {
            $normalized = trim((string) $value);
            if ($normalized === '' || strlen($normalized) > $maxLength) {
                continue;
            }
            $result[$normalized] = true;
        }

        return array_keys($result);
    }
}
