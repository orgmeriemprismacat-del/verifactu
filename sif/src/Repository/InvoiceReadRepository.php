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
        $resolved = [];
        foreach ($this->findRelations($db, $uuidFactura) as $relation) {
            $relation['RESOLVED_FOR_UUID'] = $uuidFactura;
            $relation['RELATION_RESOLUTION'] = 'DIRECT';
            $resolved[] = $relation;
        }

        $ancestors = $this->rectifiedAncestorUuids($db, $uuidFactura);
        if ($ancestors === []) {
            return $resolved;
        }

        $placeholders = implode(',', array_fill(0, count($ancestors), '?'));
        $stmt = $db->prepare(
            "SELECT rel.ID, rel.UUID_FACTURA, rel.FACTURA_RELACIONADA, rel.SOURCE_TYPE,
                    rel.SOURCE_ID, rel.RELATION_TYPE, rel.ID_FACTURA_LINIA, rel.IDPAG,
                    rel.DS_ORDER, rel.VISIBLE_ALUMNE, rel.CREATED_AT
             FROM fact_rels rel
             WHERE rel.UUID_FACTURA IN (" . $placeholders . ")
               AND rel.RELATION_TYPE <> 'RECTIFIES'
             ORDER BY rel.ID ASC"
        );
        $stmt->execute($ancestors);

        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $relation) {
            $relation['RESOLVED_FOR_UUID'] = $uuidFactura;
            $relation['RELATION_RESOLUTION'] = 'RECTIFIED_ORIGIN';
            $resolved[] = $relation;
        }

        return $resolved;
    }

    public function findRectifications(\PDO $db, string $uuidFactura): array
    {
        $familyUuids = $this->expandFiscalFamilyUuids($db, [$uuidFactura]);
        if ($familyUuids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($familyUuids), '?'));
        $stmt = $db->prepare(
            'SELECT fr.ID, fr.UUID_FACTURA_RECTIFICATIVA, fr.UUID_FACTURA_RECTIFICADA,
                    fr.MOTIU, fr.MODE_RECTIFICACIO, fr.DETAILS, fr.CREATED_AT,
                    rect.NUM_VISIBLE AS RECTIFICATIVA_NUM_VISIBLE,
                    orig.NUM_VISIBLE AS RECTIFICADA_NUM_VISIBLE
             FROM factura_rectificacio fr
             JOIN factura rect ON rect.UUID_FACTURA = fr.UUID_FACTURA_RECTIFICATIVA
             JOIN factura orig ON orig.UUID_FACTURA = fr.UUID_FACTURA_RECTIFICADA
             WHERE fr.UUID_FACTURA_RECTIFICATIVA IN (' . $placeholders . ')
                OR fr.UUID_FACTURA_RECTIFICADA IN (' . $placeholders . ')
             ORDER BY fr.CREATED_AT ASC, fr.ID ASC'
        );
        $stmt->execute(array_merge($familyUuids, $familyUuids));

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * One row per confirmed payment/invoice pair. Several payment_allocation
     * records may refer to the same invoice: sum them before fund reconciliation.
     */
    public function findReconciliationPayments(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT pt.UUID_PAYMENT, pt.TIPUS_MOVIMENT, pt.ESTAT, pt.PROVIDER_REF,
                    SUM(pa.IMPORT_ASSIGNAT) AS IMPORT_ASSIGNAT
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ?
             GROUP BY pt.UUID_PAYMENT, pt.TIPUS_MOVIMENT, pt.ESTAT, pt.PROVIDER_REF
             ORDER BY MIN(pt.DATA_MOVIMENT) ASC, MIN(pa.ID) ASC'
        );
        $stmt->execute([$uuidFactura]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findPayments(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            'SELECT pt.UUID_PAYMENT, pt.TIPUS_MOVIMENT, pt.METODE, pt.SOURCE_CHANNEL,
                    pt.IMPORT, pt.DATA_MOVIMENT, pt.PROVIDER_REF, pt.DS_ORDER, pt.IDPAG,
                    pt.REFERENCIA_BANCARIA, pt.BANK_NAME, pt.ESTAT,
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

    /** Read original ALTA, never a later correction, for frozen QR policy. */
    public function firstAltaPayload(\PDO $db, string $uuidFactura): array
    {
        $stmt = $db->prepare(
            "SELECT PAYLOAD_JSON, HASH_FACT, HASH_FACT_ANT FROM factura_registres
             WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA'
             ORDER BY FISCAL_ORDER ASC LIMIT 1"
        );
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict('Original ALTA missing for fiscal QR policy');
        }
        $payload = json_decode((string) $row['PAYLOAD_JSON'], true);
        if (!is_array($payload) || array_is_list($payload)
            || strtolower((string) ($payload['uuid_factura'] ?? '')) !== strtolower($uuidFactura)) {
            throw SifException::conflict('Invalid original ALTA for fiscal QR policy');
        }
        $previousHash = $row['HASH_FACT_ANT'] === null ? null : strtolower((string) $row['HASH_FACT_ANT']);
        $actual = (new \Prisma\Sif\Domain\HashCalculator())->calculate($payload, $previousHash);
        if (!hash_equals(strtolower((string) $row['HASH_FACT']), $actual)) {
            throw SifException::conflict('Original ALTA hash mismatch for fiscal QR policy');
        }
        return $payload;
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

    /**
     * Public-facing PDF lifecycle status; excludes queue identifiers and errors.
     * An absent job is reported explicitly so operations can reconcile it.
     */
    public function latestPdfStatus(\PDO $db, string $uuidFactura): string
    {
        $stmt = $db->prepare(
            "SELECT STATUS FROM document_job
             WHERE UUID_FACTURA = ? AND DOCUMENT_TYPE = 'PDF'
             ORDER BY CREATED_AT DESC, ID DESC LIMIT 1"
        );
        $stmt->execute([$uuidFactura]);
        $status = $stmt->fetchColumn();
        if (is_string($status) && $status !== '') {
            return $status;
        }

        // Legacy/custodied PDF may be ready without a document_job.
        // Do not enqueue a second immutable document merely to get a status.
        $ready = $db->prepare(
            "SELECT 1 FROM factura_documents
             WHERE UUID_FACTURA = ? AND TIPUS = 'PDF' AND ESTAT = 'READY'
             LIMIT 1"
        );
        $ready->execute([$uuidFactura]);

        return $ready->fetchColumn() !== false ? 'READY' : 'NOT_ENQUEUED';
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

    public function findFiscalFamilyInvoices(\PDO $db, string $uuidFactura): array
    {
        $familyUuids = $this->expandFiscalFamilyUuids($db, [$uuidFactura]);
        if ($familyUuids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($familyUuids), '?'));
        $stmt = $db->prepare(
            'SELECT f.*
             FROM factura f
             WHERE f.UUID_FACTURA IN (' . $placeholders . ')
             ORDER BY f.ANY_FACT DESC, f.TIPUS_SERIE ASC, f.NUM_SEQ DESC'
        );
        $stmt->execute($familyUuids);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function search(\PDO $db, array $criteria, int $limit = 50, int $offset = 0, bool $selectedEnrollment = false): array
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

            $familyUuids = $selectedEnrollment
                ? $this->invoiceFamilyUuidsForSelectedEnrollment($db,$sourceType,$sourceIds)
                : $this->invoiceFamilyUuidsForSource($db, $sourceType, $sourceIds);
            if ($familyUuids === []) {
                $where[] = '1 = 0';
            } else {
                $placeholders = implode(',', array_fill(0, count($familyUuids), '?'));
                $where[] = 'f.UUID_FACTURA IN (' . $placeholders . ')';
                array_push($params, ...$familyUuids);
            }
        }

        if (array_key_exists('factura_relacionada', $criteria)
            && $criteria['factura_relacionada'] !== null
            && $criteria['factura_relacionada'] !== '') {
            if (!is_int($criteria['factura_relacionada'])
                && !ctype_digit((string) $criteria['factura_relacionada'])) {
                throw SifException::validation('Invalid legacy invoice relation');
            }

            $familyUuids = $this->invoiceFamilyUuidsForLegacyRelation(
                $db,
                (int) $criteria['factura_relacionada']
            );
            if ($familyUuids === []) {
                $where[] = '1 = 0';
            } else {
                $placeholders = implode(',', array_fill(0, count($familyUuids), '?'));
                $where[] = 'f.UUID_FACTURA IN (' . $placeholders . ')';
                array_push($params, ...$familyUuids);
            }
        }

        if ($where === []) {
            throw SifException::validation('At least one invoice search criterion is required');
        }

        $limit = max(1, min(101, $limit));
        $offset = max(0, $offset);
        $sql = 'SELECT f.*
                FROM factura f
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY f.ANY_FACT DESC, f.TIPUS_SERIE ASC, f.NUM_SEQ DESC, f.UUID_FACTURA ASC
                LIMIT ' . $limit . ' OFFSET ' . $offset;

        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function invoiceFamilyUuidsForSource(\PDO $db, string $sourceType, array $sourceIds): array
    {
        $placeholders = implode(',', array_fill(0, count($sourceIds), '?'));
        $stmt = $db->prepare(
            'SELECT DISTINCT UUID_FACTURA
             FROM fact_rels
             WHERE SOURCE_TYPE = ?
               AND SOURCE_ID IN (' . $placeholders . ')'
        );
        $params = [$sourceType];
        foreach ($sourceIds as $sourceId) {
            $params[] = (int) $sourceId;
        }
        $stmt->execute($params);

        return $this->expandFiscalFamilyUuids($db, $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Evidence inherited from exactly a rectified origin line, never a sibling. */
    public function findInheritedEnrollmentSourceLines(\PDO $db,string $uuid,int $id): array
    {
        $ancestors=$this->rectifiedAncestorUuids($db,$uuid);
        if ($ancestors===[]) return [];
        $slots=implode(',',array_fill(0,count($ancestors),'?'));
        $stmt=$db->prepare("SELECT SOURCE_TYPE,SOURCE_ID FROM factura_linia
            WHERE UUID_FACTURA IN ($slots) AND SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID=?");
        $stmt->execute(array_merge($ancestors,[$id]));
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Exact contextual source evidence, including migrated/line-only invoices. */
    private function invoiceFamilyUuidsForSelectedEnrollment(\PDO $db,string $sourceType,array $sourceIds): array
    {
        if ($sourceType!=='INSCRIPCIO' || count($sourceIds)!==1)
            throw SifException::validation('Invalid selected enrollment search');
        $id=(int)$sourceIds[0];
        $stmt=$db->prepare("SELECT UUID_FACTURA FROM fact_rels
            WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID=?
            UNION SELECT UUID_FACTURA FROM factura_linia
            WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID=?");
        $stmt->execute([$id,$id]);
        return $this->expandFiscalFamilyUuids($db,$stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    private function invoiceFamilyUuidsForLegacyRelation(\PDO $db, int $legacyInvoiceId): array
    {
        $stmt = $db->prepare(
            'SELECT DISTINCT UUID_FACTURA
             FROM fact_rels
             WHERE FACTURA_RELACIONADA = ?'
        );
        $stmt->execute([$legacyInvoiceId]);

        return $this->expandFiscalFamilyUuids($db, $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    private function rectifiedAncestorUuids(\PDO $db, string $uuidFactura): array
    {
        $uuidFactura = strtolower(trim($uuidFactura));
        if ($uuidFactura === '') {
            return [];
        }

        $known = [$uuidFactura => true];
        $frontier = [$uuidFactura];
        $ancestors = [];

        while ($frontier !== []) {
            $placeholders = implode(',', array_fill(0, count($frontier), '?'));
            $stmt = $db->prepare(
                'SELECT UUID_FACTURA_RECTIFICADA
                 FROM factura_rectificacio
                 WHERE UUID_FACTURA_RECTIFICATIVA IN (' . $placeholders . ')'
            );
            $stmt->execute($frontier);

            $next = [];
            while (($original = $stmt->fetchColumn()) !== false) {
                $original = strtolower(trim((string) $original));
                if ($original === '' || isset($known[$original])) {
                    continue;
                }

                $known[$original] = true;
                $ancestors[] = $original;
                $next[] = $original;
            }

            $frontier = $next;
        }

        return $ancestors;
    }

    private function expandFiscalFamilyUuids(\PDO $db, array $seedUuids): array
    {
        $known = [];
        $frontier = [];

        foreach ($seedUuids as $uuid) {
            $uuid = strtolower(trim((string) $uuid));
            if ($uuid === '' || isset($known[$uuid])) {
                continue;
            }

            $known[$uuid] = true;
            $frontier[] = $uuid;
        }

        while ($frontier !== []) {
            $placeholders = implode(',', array_fill(0, count($frontier), '?'));
            $stmt = $db->prepare(
                'SELECT UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA
                 FROM factura_rectificacio
                 WHERE UUID_FACTURA_RECTIFICATIVA IN (' . $placeholders . ')
                    OR UUID_FACTURA_RECTIFICADA IN (' . $placeholders . ')'
            );
            $stmt->execute(array_merge($frontier, $frontier));

            $next = [];
            while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
                foreach (['UUID_FACTURA_RECTIFICATIVA', 'UUID_FACTURA_RECTIFICADA'] as $field) {
                    $uuid = strtolower(trim((string) ($row[$field] ?? '')));
                    if ($uuid === '' || isset($known[$uuid])) {
                        continue;
                    }

                    $known[$uuid] = true;
                    $next[] = $uuid;
                }
            }

            $frontier = $next;
        }

        return array_keys($known);
    }

}
