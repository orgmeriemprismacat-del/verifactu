<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class InvoiceReadRepository
{
    public function findByUuid(\PDO $db, string $uuidFactura): ?array
    {
        $stmt = $db->prepare('SELECT * FROM factura WHERE UUID_FACTURA = ?');
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function findLines(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT * FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ORDRE ASC, ID ASC'
        );
        $stmt->execute([$uuidFactura]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findRelations(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT ID, UUID_FACTURA, FACTURA_RELACIONADA, SOURCE_TYPE, SOURCE_ID, RELATION_TYPE,
                    ID_FACTURA_LINIA, IDPAG, DS_ORDER, VISIBLE_ALUMNE, CREATED_AT
             FROM fact_rels
             WHERE UUID_FACTURA = ?
             ORDER BY ID ASC'
        );
        $stmt->execute([$uuidFactura]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Returns the relation graph effective for a queried invoice without rewriting fact_rels.
     *
     * Rectifying invoices keep their own direct RECTIFIES relation. Participant/origin
     * relations remain owned by the original invoice and are resolved through
     * factura_rectificacio so historical rectifications created before this read model
     * can still be found from the student's economic history.
     */
    public function findResolvedRelations(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            "SELECT rel.ID, rel.UUID_FACTURA, rel.FACTURA_RELACIONADA, rel.SOURCE_TYPE,
                    rel.SOURCE_ID, rel.RELATION_TYPE, rel.ID_FACTURA_LINIA, rel.IDPAG,
                    rel.DS_ORDER, rel.VISIBLE_ALUMNE, rel.CREATED_AT,
                    ? AS RESOLVED_FOR_UUID, 'DIRECT' AS RELATION_RESOLUTION
             FROM fact_rels rel
             WHERE rel.UUID_FACTURA = ?

             UNION ALL

             SELECT inherited.ID, inherited.UUID_FACTURA, inherited.FACTURA_RELACIONADA,
                    inherited.SOURCE_TYPE, inherited.SOURCE_ID, inherited.RELATION_TYPE,
                    inherited.ID_FACTURA_LINIA, inherited.IDPAG, inherited.DS_ORDER,
                    inherited.VISIBLE_ALUMNE, inherited.CREATED_AT,
                    ? AS RESOLVED_FOR_UUID, 'RECTIFIED_ORIGIN' AS RELATION_RESOLUTION
             FROM factura_rectificacio rect
             JOIN fact_rels inherited
               ON inherited.UUID_FACTURA = rect.UUID_FACTURA_RECTIFICADA
             WHERE rect.UUID_FACTURA_RECTIFICATIVA = ?
               AND inherited.RELATION_TYPE <> 'RECTIFIES'
             ORDER BY RELATION_RESOLUTION ASC, ID ASC"
        );
        $stmt->execute([$uuidFactura, $uuidFactura, $uuidFactura, $uuidFactura]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findRectifications(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT fr.ID, fr.UUID_FACTURA_RECTIFICATIVA, fr.UUID_FACTURA_RECTIFICADA,
                    fr.MOTIU, fr.MODE_RECTIFICACIO, fr.DETAILS, fr.CREATED_AT,
                    rect.NUM_VISIBLE AS RECTIFICATIVA_NUM_VISIBLE,
                    orig.NUM_VISIBLE AS RECTIFICADA_NUM_VISIBLE
             FROM factura_rectificacio fr
             JOIN factura rect ON rect.UUID_FACTURA = fr.UUID_FACTURA_RECTIFICATIVA
             JOIN factura orig ON orig.UUID_FACTURA = fr.UUID_FACTURA_RECTIFICADA
             WHERE fr.UUID_FACTURA_RECTIFICATIVA = ? OR fr.UUID_FACTURA_RECTIFICADA = ?
             ORDER BY fr.CREATED_AT ASC, fr.ID ASC'
        );
        $stmt->execute([$uuidFactura, $uuidFactura]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findPayments(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT pt.UUID_PAYMENT, pt.TIPUS_MOVIMENT, pt.METODE, pt.SOURCE_CHANNEL,
                    pt.IMPORT, pt.DATA_MOVIMENT, pt.PROVIDER_REF, pt.DS_ORDER, pt.IDPAG,
                    pt.REFERENCIA_BANCARIA, pt.ESTAT,
                    pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO, pa.CREATED_AT AS ALLOCATION_CREATED_AT
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ?
             ORDER BY pt.DATA_MOVIMENT ASC, pa.ID ASC'
        );
        $stmt->execute([$uuidFactura]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function latestFiscalRecord(\PDO $db, string $uuidFactura): ?array
    {
        $stmt = $db->prepare(
            'SELECT ID, UUID_FACTURA, FISCAL_ORDER, TIPUS_REGISTRE,
                    ESTAT_AEAT, DATE_CREATED, DATE_SENT
             FROM factura_registres
             WHERE UUID_FACTURA = ?
             ORDER BY FISCAL_ORDER DESC
             LIMIT 1'
        );
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function latestFiscalCorrectionDecision(\PDO $db, string $uuidFactura): ?array
    {
        $stmt = $db->prepare(
            "SELECT UUID_EVENT, RESULT, REASON_CODE, CHANGESET_JSON, OCCURRED_AT, RECORDED_AT
             FROM sif_audit_event
             WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'
               AND RESULT = 'SUCCEEDED'
               AND RESOURCE_TYPE = 'FACTURA'
               AND RESOURCE_ID = ?
             ORDER BY RECORDED_AT DESC, ID DESC
             LIMIT 1"
        );
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function findRectificationExecutionByDecisionEvent(
        \PDO $db,
        string $decisionEventUuid
    ): ?array {
        $stmt = $db->prepare(
            "SELECT UUID_EVENT, RESULT, RESOURCE_ID, CHANGESET_JSON, OCCURRED_AT, RECORDED_AT
             FROM sif_audit_event
             WHERE ACTION = 'RECTIFICATION_CONFIRM'
               AND RESULT IN ('SUCCEEDED', 'REUSED')
               AND JSON_UNQUOTE(
                    JSON_EXTRACT(CHANGESET_JSON, '$.classification.decision_event_uuid')
               ) = ?
             ORDER BY RECORDED_AT DESC, ID DESC
             LIMIT 1"
        );
        $stmt->execute([strtolower(trim($decisionEventUuid))]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function findDocumentMetadata(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT ID, UUID_FACTURA, TIPUS, ESTAT, CREATED_AT
             FROM factura_documents
             WHERE UUID_FACTURA = ?
             ORDER BY CREATED_AT ASC, ID ASC'
        );
        $stmt->execute([$uuidFactura]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findDocumentJobs(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT ID, UUID_JOB, UUID_FACTURA, DOCUMENT_TYPE, GENERATOR_VERSION,
                    STATUS, ATTEMPTS, MAX_ATTEMPTS, NEXT_ATTEMPT_AT,
                    FACTURA_DOCUMENT_ID, OUTPUT_HASH, CREATED_AT, FINISHED_AT
             FROM document_job
             WHERE UUID_FACTURA = ?
             ORDER BY CREATED_AT ASC, ID ASC'
        );
        $stmt->execute([$uuidFactura]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    public function search(\PDO $db, array $criteria, int $limit = 50): array
    {
        $allowed = [
            'uuid_factura' => 'f.UUID_FACTURA = ?',
            'num_visible' => 'f.NUM_VISIBLE = ?',
            'billing_nif' => 'f.BILLING_NIF_CIF = ?',
            'billing_email' => 'f.BILLING_EMAIL = ?',
        ];

        $where = [];
        $params = [];

        foreach ($allowed as $key => $clause) {
            if (!array_key_exists($key, $criteria) || $criteria[$key] === null || $criteria[$key] === '') {
                continue;
            }

            $where[] = $clause;
            $params[] = (string) $criteria[$key];
        }

        if (isset($criteria['source_type']) || isset($criteria['source_ids'])) {
            $sourceType = (string) ($criteria['source_type'] ?? '');
            $sourceIds = $criteria['source_ids'] ?? [];

            if ($sourceType === '' || !is_array($sourceIds) || $sourceIds === []) {
                throw SifException::validation('Source type and source ids are required together');
            }

            $placeholders = implode(',', array_fill(0, count($sourceIds), '?'));
            $where[] = '(
                EXISTS (
                    SELECT 1 FROM fact_rels rel_source
                    WHERE rel_source.UUID_FACTURA = f.UUID_FACTURA
                      AND rel_source.SOURCE_TYPE = ?
                      AND rel_source.SOURCE_ID IN (' . $placeholders . ')
                )
                OR EXISTS (
                    SELECT 1
                    FROM factura_rectificacio rect_source
                    JOIN fact_rels rel_original
                      ON rel_original.UUID_FACTURA = rect_source.UUID_FACTURA_RECTIFICADA
                    WHERE rect_source.UUID_FACTURA_RECTIFICATIVA = f.UUID_FACTURA
                      AND rel_original.SOURCE_TYPE = ?
                      AND rel_original.SOURCE_ID IN (' . $placeholders . ')
                )
            )';
            $params[] = $sourceType;
            foreach ($sourceIds as $sourceId) {
                $params[] = (int) $sourceId;
            }
            $params[] = $sourceType;
            foreach ($sourceIds as $sourceId) {
                $params[] = (int) $sourceId;
            }
        }

        if (array_key_exists('factura_relacionada', $criteria)
            && $criteria['factura_relacionada'] !== null
            && $criteria['factura_relacionada'] !== '') {
            if (!is_int($criteria['factura_relacionada'])
                && !ctype_digit((string) $criteria['factura_relacionada'])) {
                throw SifException::validation('Invalid legacy invoice relation');
            }

            $where[] = '(
                EXISTS (
                    SELECT 1 FROM fact_rels rel
                    WHERE rel.UUID_FACTURA = f.UUID_FACTURA
                      AND rel.FACTURA_RELACIONADA = ?
                )
                OR EXISTS (
                    SELECT 1
                    FROM factura_rectificacio rect_legacy
                    JOIN fact_rels rel_original
                      ON rel_original.UUID_FACTURA = rect_legacy.UUID_FACTURA_RECTIFICADA
                    WHERE rect_legacy.UUID_FACTURA_RECTIFICATIVA = f.UUID_FACTURA
                      AND rel_original.FACTURA_RELACIONADA = ?
                )
            )';
            $params[] = (int) $criteria['factura_relacionada'];
            $params[] = (int) $criteria['factura_relacionada'];
        }

        if ($where === []) {
            throw SifException::validation('At least one invoice search criterion is required');
        }

        $limit = max(1, min(101, $limit));
        $sql = 'SELECT f.*
                FROM factura f
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY f.ANY_FACT DESC, f.TIPUS_SERIE ASC, f.NUM_SEQ DESC
                LIMIT ' . $limit;

        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}
