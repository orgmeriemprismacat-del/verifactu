<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class StudentEconomyReadRepository
{
    public function resolveStudent(\PDO $legacyDb, int $idInsc): array
    {
        $stmt = $legacyDb->prepare(
            'SELECT ID, NOM, COGNOMS, DNI, CORREU
             FROM inscripcions
             WHERE ID = ?
             LIMIT 1'
        );
        $stmt->execute([$idInsc]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            throw SifException::notFound('Student enrollment not found');
        }

        $document = strtoupper(trim((string) ($row['DNI'] ?? '')));
        if ($document === '') {
            throw SifException::conflict('Student enrollment has no canonical document identifier');
        }

        return [
            'anchor_enrollment_id' => (int) $row['ID'],
            'name' => trim((string) ($row['NOM'] ?? '')),
            'surname' => trim((string) ($row['COGNOMS'] ?? '')),
            'document' => $document,
            'email' => strtolower(trim((string) ($row['CORREU'] ?? ''))),
        ];
    }

    public function findEnrollments(\PDO $legacyDb, string $document): array
    {
        $stmt = $legacyDb->prepare(
            'SELECT ID, TIPUS_INSC, ANY, MES, CURS, Grup AS GRUP, DATA_INSC,
                    `INSC CURS` AS ESTAT_INSCRIPCIO, DATA_BAIXA, MOTIU_BAIXA
             FROM inscripcions
             WHERE DNI = ?
             ORDER BY DATA_INSC DESC, ID DESC'
        );
        $stmt->execute([$document]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['ID'],
                'type' => $row['TIPUS_INSC'] ?? null,
                'year' => isset($row['ANY']) ? (int) $row['ANY'] : null,
                'month' => $row['MES'] ?? null,
                'course' => $row['CURS'] ?? null,
                'group' => $row['GRUP'] ?? null,
                'enrolled_at' => $row['DATA_INSC'] ?? null,
                'status' => $row['ESTAT_INSCRIPCIO'] ?? null,
                'cancelled_at' => $row['DATA_BAIXA'] ?? null,
                'cancellation_reason' => $row['MOTIU_BAIXA'] ?? null,
            ];
        }, $rows);
    }

    public function findInvoiceUuidsForEnrollments(\PDO $db, array $enrollmentIds): array
    {
        $ids = $this->positiveIds($enrollmentIds);
        if ($ids === []) {
            return [];
        }

        $marks = $this->marks(count($ids));
        $sql =
            "SELECT UUID_FACTURA
             FROM fact_rels
             WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID IN ({$marks})
             UNION
             SELECT UUID_FACTURA
             FROM factura_linia
             WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID IN ({$marks})";
        $stmt = $db->prepare($sql);
        $stmt->execute(array_merge($ids, $ids));

        return array_values(array_unique(array_filter(array_map(
            static fn ($value): string => strtolower(trim((string) $value)),
            $stmt->fetchAll(\PDO::FETCH_COLUMN)
        ))));
    }

    public function expandRectificationClosure(\PDO $db, array $invoiceUuids): array
    {
        $known = [];
        foreach ($invoiceUuids as $uuid) {
            $uuid = strtolower(trim((string) $uuid));
            if ($uuid !== '') {
                $known[$uuid] = true;
            }
        }

        for ($round = 0; $round < 20 && $known !== []; $round++) {
            $uuids = array_keys($known);
            $marks = $this->marks(count($uuids));
            $stmt = $db->prepare(
                "SELECT UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA
                 FROM factura_rectificacio
                 WHERE UUID_FACTURA_RECTIFICATIVA IN ({$marks})
                    OR UUID_FACTURA_RECTIFICADA IN ({$marks})"
            );
            $stmt->execute(array_merge($uuids, $uuids));

            $changed = false;
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                foreach (['UUID_FACTURA_RECTIFICATIVA', 'UUID_FACTURA_RECTIFICADA'] as $field) {
                    $uuid = strtolower(trim((string) ($row[$field] ?? '')));
                    if ($uuid !== '' && !isset($known[$uuid])) {
                        $known[$uuid] = true;
                        $changed = true;
                    }
                }
            }

            if (!$changed) {
                break;
            }
        }

        return array_keys($known);
    }

    public function findInvoices(\PDO $db, array $invoiceUuids): array
    {
        $uuids = $this->strings($invoiceUuids);
        if ($uuids === []) {
            return [];
        }

        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, NUM_VISIBLE, TIPUS_SERIE, TIPUS_FACTURA,
                    DATA_EMISSIO, DATA_OPERACIO, DATA_PAGAMENT,
                    EMESA_ABANS_COBRAMENT, ESTAT_COBRAMENT, ESTAT_FACTURA,
                    ESTAT_AEAT, BILLING_NOM_RAO, BILLING_NIF_CIF, BILLING_EMAIL,
                    TOTAL, SOURCE_CHANNEL, CREATED_AT
             FROM factura
             WHERE UUID_FACTURA IN (' . $this->marks(count($uuids)) . ')
             ORDER BY DATA_EMISSIO DESC, ID DESC'
        );
        $stmt->execute($uuids);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findEnrollmentLinks(\PDO $db, array $invoiceUuids): array
    {
        $uuids = $this->strings($invoiceUuids);
        if ($uuids === []) {
            return [];
        }

        $marks = $this->marks(count($uuids));
        $stmt = $db->prepare(
            "SELECT UUID_FACTURA, SOURCE_ID AS ID_INSC
             FROM fact_rels
             WHERE UUID_FACTURA IN ({$marks}) AND SOURCE_TYPE = 'INSCRIPCIO'
             UNION
             SELECT UUID_FACTURA, SOURCE_ID AS ID_INSC
             FROM factura_linia
             WHERE UUID_FACTURA IN ({$marks}) AND SOURCE_TYPE = 'INSCRIPCIO'"
        );
        $stmt->execute(array_merge($uuids, $uuids));

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findRectifications(\PDO $db, array $invoiceUuids): array
    {
        $uuids = $this->strings($invoiceUuids);
        if ($uuids === []) {
            return [];
        }

        $marks = $this->marks(count($uuids));
        $stmt = $db->prepare(
            "SELECT fr.ID, fr.UUID_FACTURA_RECTIFICATIVA, fr.UUID_FACTURA_RECTIFICADA,
                    fr.MOTIU, fr.MODE_RECTIFICACIO, fr.DETAILS, fr.CREATED_AT,
                    rect.NUM_VISIBLE AS RECTIFICATIVA_NUM_VISIBLE,
                    orig.NUM_VISIBLE AS RECTIFICADA_NUM_VISIBLE
             FROM factura_rectificacio fr
             JOIN factura rect ON rect.UUID_FACTURA = fr.UUID_FACTURA_RECTIFICATIVA
             JOIN factura orig ON orig.UUID_FACTURA = fr.UUID_FACTURA_RECTIFICADA
             WHERE fr.UUID_FACTURA_RECTIFICATIVA IN ({$marks})
                OR fr.UUID_FACTURA_RECTIFICADA IN ({$marks})
             ORDER BY fr.CREATED_AT ASC, fr.ID ASC"
        );
        $stmt->execute(array_merge($uuids, $uuids));

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findLatestFiscalRecords(\PDO $db, array $invoiceUuids): array
    {
        $uuids = $this->strings($invoiceUuids);
        if ($uuids === []) {
            return [];
        }

        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, FISCAL_ORDER, TIPUS_REGISTRE, ESTAT_AEAT,
                    DATE_CREATED, DATE_SENT
             FROM factura_registres
             WHERE UUID_FACTURA IN (' . $this->marks(count($uuids)) . ')
             ORDER BY UUID_FACTURA ASC, FISCAL_ORDER DESC'
        );
        $stmt->execute($uuids);

        $latest = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $uuid = strtolower((string) $row['UUID_FACTURA']);
            if (!isset($latest[$uuid])) {
                $latest[$uuid] = $row;
            }
        }

        return $latest;
    }

    public function findDocuments(\PDO $db, array $invoiceUuids): array
    {
        $uuids = $this->strings($invoiceUuids);
        if ($uuids === []) {
            return [];
        }

        $stmt = $db->prepare(
            'SELECT ID, UUID_FACTURA, TIPUS, ESTAT, CREATED_AT
             FROM factura_documents
             WHERE UUID_FACTURA IN (' . $this->marks(count($uuids)) . ')
             ORDER BY UUID_FACTURA ASC, CREATED_AT ASC, ID ASC'
        );
        $stmt->execute($uuids);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findFundMovements(\PDO $db, array $enrollmentIds): array
    {
        $ids = $this->positiveIds($enrollmentIds);
        if ($ids === []) {
            return [];
        }

        $marks = $this->marks(count($ids));
        $stmt = $db->prepare(
            "SELECT UUID_MOVEMENT, MOVEMENT_TYPE, ORDRE, UUID_PAYMENT, UUID_CREDIT,
                    UUID_FACTURA, ID_FACTURA_LINIA, ID_INSC_ORIGEN, ID_INSC_DESTI,
                    IMPORT, CURRENCY, UUID_OPERATION, CORRELATION_ID,
                    REVERSES_UUID_MOVEMENT, NOTES, CREATED_AT
             FROM enrollment_fund_movement
             WHERE ID_INSC_ORIGEN IN ({$marks}) OR ID_INSC_DESTI IN ({$marks})
             ORDER BY CREATED_AT DESC, ID DESC"
        );
        $stmt->execute(array_merge($ids, $ids));

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findAllocations(\PDO $db, array $invoiceUuids): array
    {
        $uuids = $this->strings($invoiceUuids);
        if ($uuids === []) {
            return [];
        }

        $stmt = $db->prepare(
            'SELECT pa.ID, pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT,
                    pa.TIPUS_ASSIGNACIO, pa.CREATED_AT,
                    pt.TIPUS_MOVIMENT, pt.ESTAT AS PAYMENT_STATUS
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA IN (' . $this->marks(count($uuids)) . ')
             ORDER BY pa.CREATED_AT DESC, pa.ID DESC'
        );
        $stmt->execute($uuids);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findPayments(\PDO $db, array $paymentUuids): array
    {
        $uuids = $this->strings($paymentUuids);
        if ($uuids === []) {
            return [];
        }

        $stmt = $db->prepare(
            'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL, IMPORT,
                    DATA_MOVIMENT, PROVIDER_REF, DS_ORDER, REFERENCIA_BANCARIA,
                    ESTAT, NOTES, CREATED_AT
             FROM payment_transaction
             WHERE UUID_PAYMENT IN (' . $this->marks(count($uuids)) . ')
             ORDER BY DATA_MOVIMENT DESC, ID DESC'
        );
        $stmt->execute($uuids);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findCredits(
        \PDO $db,
        string $document,
        array $creditUuids
    ): array {
        $creditUuids = $this->strings($creditUuids);
        $clauses = ["(HOLDER_TYPE = 'STUDENT' AND HOLDER_NIF_CIF = ?)"];
        $params = [$document];

        if ($creditUuids !== []) {
            $clauses[] = 'UUID_CREDIT IN (' . $this->marks(count($creditUuids)) . ')';
            $params = array_merge($params, $creditUuids);
        }

        $stmt = $db->prepare(
            'SELECT UUID_CREDIT, HOLDER_TYPE, HOLDER_ID, HOLDER_NIF_CIF,
                    HOLDER_NOM_RAO, IMPORT_ORIGINAL, IMPORT_DISPONIBLE,
                    SOURCE_TYPE, SOURCE_ID, UUID_FACTURA_ORIGEN,
                    UUID_FACTURA_RECTIFICATIVA, REVIEW_AFTER, ESTAT, CREATED_AT
             FROM credit_balance
             WHERE ' . implode(' OR ', $clauses) . '
             ORDER BY CREATED_AT DESC, ID DESC'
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
        $clauses = [];
        $params = [];

        $invoiceUuids = $this->strings($invoiceUuids);
        if ($invoiceUuids !== []) {
            $clauses[] = 'UUID_FACTURA IN (' . $this->marks(count($invoiceUuids)) . ')';
            $params = array_merge($params, $invoiceUuids);
        }

        $paymentUuids = $this->strings($paymentUuids);
        if ($paymentUuids !== []) {
            $clauses[] = 'UUID_PAYMENT IN (' . $this->marks(count($paymentUuids)) . ')';
            $params = array_merge($params, $paymentUuids);
        }

        $ids = $this->positiveIds($enrollmentIds);
        if ($ids !== []) {
            $clauses[] =
                "(RESOURCE_TYPE IN ('INSCRIPCIO', 'ENROLLMENT') AND RESOURCE_ID IN (" .
                $this->marks(count($ids)) . '))';
            $params = array_merge($params, array_map('strval', $ids));
        }

        if ($clauses === []) {
            return [];
        }

        $stmt = $db->prepare(
            'SELECT ID, UUID_INCIDENT, UUID_FACTURA, UUID_PAYMENT, RESOURCE_TYPE,
                    RESOURCE_ID, TIPUS_INCIDENCIA, SEVERITY, ESTAT, ASSIGNED_TO,
                    CORRELATION_ID, REASON_CODE, DETAILS, CREATED_AT, UPDATED_AT,
                    RESOLVED_AT
             FROM errors_verifactu
             WHERE ' . implode(' OR ', $clauses) . '
             ORDER BY CREATED_AT DESC, ID DESC
             LIMIT 200'
        );
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function positiveIds(array $values): array
    {
        $ids = [];
        foreach ($values as $value) {
            $id = (int) $value;
            if ($id > 0) {
                $ids[$id] = true;
            }
        }

        return array_keys($ids);
    }

    private function strings(array $values): array
    {
        $strings = [];
        foreach ($values as $value) {
            $value = strtolower(trim((string) $value));
            if ($value !== '') {
                $strings[$value] = true;
            }
        }

        return array_keys($strings);
    }

    private function marks(int $count): string
    {
        return implode(', ', array_fill(0, $count, '?'));
    }
}
