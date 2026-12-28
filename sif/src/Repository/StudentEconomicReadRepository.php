<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class StudentEconomicReadRepository
{
    private const DOCUMENT_CLASSIFICATION_SELECT = ', TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT';
    private const DOCUMENT_TYPES = ['DNI', 'NIE', 'PASSAPORT', 'DOC_ID_ESTRANGER', 'ALTRE_ACREDITATIU'];

    public function __construct(private int $maxEnrollments = 200)
    {
        $this->maxEnrollments = max(1, min(1000, $this->maxEnrollments));
    }

    public function findPersonEnrollmentSet(\PDO $legacyDb, int $anchorEnrollmentId): array
    {
        if ($anchorEnrollmentId <= 0) {
            throw SifException::validation('Enrollment ID must be positive');
        }

        $anchor = $this->findEnrollment($legacyDb, $anchorEnrollmentId);
        if ($anchor === null) {
            throw SifException::notFound('Student enrollment not found');
        }

        $document = self::identityCase((string) ($anchor['DNI'] ?? ''), true);
        $email = $name = $surname = '';
        if ($document === '') {
            // Only the email/name fallback needs these fields. A verified
            // document must not depend on unrelated Unicode name casing.
            $email = self::identityCase((string) ($anchor['CORREU'] ?? ''), false);
            $name = self::identityCase((string) ($anchor['NOM'] ?? ''), true);
            $surname = self::identityCase((string) ($anchor['COGNOMS'] ?? ''), true);
        }

        if ($document !== '') {
            $classified = $this->hasDocumentClassificationColumns($legacyDb);
            $classificationSelect = $classified ? self::DOCUMENT_CLASSIFICATION_SELECT : '';
            $classifiedAnchor = null;
            if ($classified) {
                $classifiedAnchor = $this->findEnrollment($legacyDb, $anchorEnrollmentId, $classificationSelect);
                if ($classifiedAnchor === null
                    || self::identityCase((string) ($classifiedAnchor['DNI'] ?? ''), true) !== $document) {
                    throw SifException::conflict('Student enrollment changed during the identity read');
                }
            }
            $rows = $this->readIdentityRows($legacyDb,
                'SELECT ID, NOM, COGNOMS, CORREU, DNI, TELEFON, ADRECA,
                        Codi_Postal AS CODI_POSTAL, Poblacio AS POBLACIO,
                        PERFIL, Titulacio AS TITULACIO' . $classificationSelect . '
                 FROM inscripcions
                 WHERE UPPER(TRIM(DNI)) = ?
                 ORDER BY ID ASC
                 LIMIT ' . ($this->maxEnrollments + 1),
                [$document]
            );
            $basis = 'DNI';
        } elseif ($email !== '' && $name !== '' && $surname !== '') {
            $rows = $this->readIdentityRows($legacyDb,
                'SELECT ID, NOM, COGNOMS, CORREU, DNI, TELEFON, ADRECA,
                        Codi_Postal AS CODI_POSTAL, Poblacio AS POBLACIO,
                        PERFIL, Titulacio AS TITULACIO
                 FROM inscripcions
                 WHERE LOWER(TRIM(CORREU)) = ?
                   AND UPPER(TRIM(NOM)) = ?
                   AND UPPER(TRIM(COGNOMS)) = ?
                 ORDER BY ID ASC
                 LIMIT ' . ($this->maxEnrollments + 1),
                [$email, $name, $surname]
            );
            $basis = 'EMAIL_NAME';
        } else {
            return [
                'identity_basis' => 'ENROLLMENT_ONLY',
                'enrollments' => [$anchor],
            ];
        }

        if (count($rows) > $this->maxEnrollments) {
            throw SifException::validation(
                'Too many enrollments match the person identity; refine the identity before querying economics'
            );
        }

        if ($basis === 'DNI' && $classified) {
            // Unknown legacy rows do not choose a class. Every known pair,
            // including the anchor, must agree before economics can be read.
            $this->assertNoDocumentClassificationConflict(array_merge([$classifiedAnchor], $rows));
            foreach ($rows as &$row) {
                unset($row['TIPUS_DOCUMENT'], $row['PAIS_EMISSOR_DOCUMENT']);
            }
            unset($row);
        }

        if ($rows === []) {
            $rows = [$anchor];
        }

        foreach ($rows as &$row) {
            $row['ID'] = (int) $row['ID'];
        }
        unset($row);

        return [
            'identity_basis' => $basis,
            'enrollments' => $rows,
        ];
    }

    /** No family lookup or optional profile columns are required for an
     * explicitly selected enrollment's fiscal document reference. */
    public function findDocumentAnchor(\PDO $legacyDb,int $id):array
    {
        if ($id<1||$id>2147483647) throw SifException::validation('Invalid enrollment id');
        $rows=$this->readIdentityRows($legacyDb,'SELECT ID,DNI FROM inscripcions WHERE ID=? LIMIT 2',[$id]);
        if (count($rows)!==1||(string)($rows[0]['ID']??'')!==(string)$id
            ||!is_string($rows[0]['DNI']??null)||trim($rows[0]['DNI'])==='')
            throw SifException::notFound('Student enrollment not found or ambiguous');
        return ['ID'=>$id,'DNI'=>$rows[0]['DNI']];
    }

    public function findInvoiceUuidsForEnrollments(\PDO $db, array $enrollmentIds): array
    {
        $ids = $this->positiveInts($enrollmentIds);
        if ($ids === []) {
            return [];
        }

        $marks = $this->marks(count($ids));
        $sql =
            "SELECT DISTINCT UUID_FACTURA
             FROM fact_rels
             WHERE UPPER(SOURCE_TYPE) IN ('INSCRIPCIO', 'ENROLLMENT')
               AND SOURCE_ID IN ({$marks})
             UNION
             SELECT DISTINCT UUID_FACTURA
             FROM factura_linia
             WHERE UPPER(SOURCE_TYPE) IN ('INSCRIPCIO', 'ENROLLMENT')
               AND SOURCE_ID IN ({$marks})";

        $stmt = $db->prepare($sql);
        $stmt->execute(array_merge($ids, $ids));

        return $this->uniqueStrings($stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function expandInvoiceRectificationClosure(\PDO $db, array $invoiceUuids): array
    {
        $known = array_fill_keys($this->uniqueStrings($invoiceUuids), true);
        $frontier = array_keys($known);
        $guard = 0;

        while ($frontier !== [] && $guard < 50) {
            $guard++;
            $marks = $this->marks(count($frontier));
            $stmt = $db->prepare(
                "SELECT UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA
                 FROM factura_rectificacio
                 WHERE UUID_FACTURA_RECTIFICATIVA IN ({$marks})
                    OR UUID_FACTURA_RECTIFICADA IN ({$marks})"
            );
            $stmt->execute(array_merge($frontier, $frontier));

            $next = [];
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                foreach (['UUID_FACTURA_RECTIFICATIVA', 'UUID_FACTURA_RECTIFICADA'] as $field) {
                    $uuid = trim((string) ($row[$field] ?? ''));
                    if ($uuid !== '' && !isset($known[$uuid])) {
                        $known[$uuid] = true;
                        $next[] = $uuid;
                    }
                }
            }

            $frontier = $next;
        }

        if ($guard >= 50 && $frontier !== []) {
            throw SifException::conflict('Invoice rectification graph exceeds safe traversal depth');
        }

        return array_keys($known);
    }

    public function findFactRelations(\PDO $db, array $invoiceUuids): array
    {
        $uuids = $this->uniqueStrings($invoiceUuids);
        if ($uuids === []) {
            return [];
        }

        $marks = $this->marks(count($uuids));
        $stmt = $db->prepare(
            "SELECT ID, UUID_FACTURA, FACTURA_RELACIONADA, SOURCE_TYPE, SOURCE_ID,
                    RELATION_TYPE, ID_FACTURA_LINIA, IDPAG, DS_ORDER,
                    VISIBLE_ALUMNE, CREATED_AT
             FROM fact_rels
             WHERE UUID_FACTURA IN ({$marks})
             ORDER BY ID ASC"
        );
        $stmt->execute($uuids);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findRectifications(\PDO $db, array $invoiceUuids): array
    {
        $uuids = $this->uniqueStrings($invoiceUuids);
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

        return $this->deduplicateRows(
            $stmt->fetchAll(\PDO::FETCH_ASSOC),
            static fn (array $row): string => (string) $row['ID']
        );
    }

    public function findFundMovements(\PDO $db, array $enrollmentIds): array
    {
        $ids = $this->positiveInts($enrollmentIds);
        if ($ids === []) {
            return [];
        }

        $marks = $this->marks(count($ids));
        $stmt = $db->prepare(
            "SELECT ID, UUID_MOVEMENT, MOVEMENT_TYPE, ORDRE, UUID_PAYMENT, UUID_CREDIT,
                    UUID_FACTURA, ID_FACTURA_LINIA, ID_INSC_ORIGEN, ID_INSC_DESTI,
                    IMPORT, CURRENCY, UUID_OPERATION, CORRELATION_ID,
                    REVERSES_UUID_MOVEMENT, NOTES, CREATED_AT
             FROM " . (HistoricalFiscalLotProvenanceRepository::installed($db) ? 'enrollment_fund_movement_logical_lot' : HistoricalFundFiscalLinkRepository::source($db)) . "
             WHERE ID_INSC_ORIGEN IN ({$marks})
                OR ID_INSC_DESTI IN ({$marks})
             ORDER BY ID ASC, UUID_MOVEMENT ASC"
        );
        $stmt->execute(array_merge($ids, $ids));
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $movementUuids = $this->uniqueStrings(array_column($rows, 'UUID_MOVEMENT'));
        if ($movementUuids !== []) {
            $marksMovements = $this->marks(count($movementUuids));
            $reverseStmt = $db->prepare(
                "SELECT ID, UUID_MOVEMENT, MOVEMENT_TYPE, ORDRE, UUID_PAYMENT, UUID_CREDIT,
                        UUID_FACTURA, ID_FACTURA_LINIA, ID_INSC_ORIGEN, ID_INSC_DESTI,
                        IMPORT, CURRENCY, UUID_OPERATION, CORRELATION_ID,
                        REVERSES_UUID_MOVEMENT, NOTES, CREATED_AT
                 FROM " . (HistoricalFiscalLotProvenanceRepository::installed($db) ? 'enrollment_fund_movement_logical_lot' : HistoricalFundFiscalLinkRepository::source($db)) . "
                 WHERE REVERSES_UUID_MOVEMENT IN ({$marksMovements})
                 ORDER BY ID ASC, UUID_MOVEMENT ASC"
            );
            $reverseStmt->execute($movementUuids);
            $rows = array_merge($rows, $reverseStmt->fetchAll(\PDO::FETCH_ASSOC));
        }

        return $this->deduplicateRows(
            $rows,
            static fn (array $row): string => (string) $row['UUID_MOVEMENT']
        );
    }

    public function findPayments(
        \PDO $db,
        array $invoiceUuids,
        array $fundMovements,
        array $factRelations
    ): array {
        $payments = [];

        $invoiceUuids = $this->uniqueStrings($invoiceUuids);
        if ($invoiceUuids !== []) {
            $marks = $this->marks(count($invoiceUuids));
            $stmt = $db->prepare(
                "SELECT DISTINCT pt.UUID_PAYMENT, pt.TIPUS_MOVIMENT, pt.METODE,
                        pt.SOURCE_CHANNEL, pt.IMPORT, pt.DATA_MOVIMENT, pt.PROVIDER_REF,
                        pt.DS_ORDER, pt.IDPAG, pt.REFERENCIA_BANCARIA, pt.ESTAT,
                        pt.NOTES, pt.CREATED_AT
                 FROM payment_transaction pt
                 JOIN payment_allocation pa ON pa.UUID_PAYMENT = pt.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA IN ({$marks})"
            );
            $stmt->execute($invoiceUuids);
            $this->mergeByUuid($payments, $stmt->fetchAll(\PDO::FETCH_ASSOC), 'UUID_PAYMENT');
        }

        $fundPaymentUuids = $this->uniqueStrings(array_column($fundMovements, 'UUID_PAYMENT'));
        if ($fundPaymentUuids !== []) {
            $marks = $this->marks(count($fundPaymentUuids));
            $stmt = $db->prepare(
                "SELECT UUID_PAYMENT, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL, IMPORT,
                        DATA_MOVIMENT, PROVIDER_REF, DS_ORDER, IDPAG, REFERENCIA_BANCARIA,
                        ESTAT, NOTES, CREATED_AT
                 FROM payment_transaction
                 WHERE UUID_PAYMENT IN ({$marks})"
            );
            $stmt->execute($fundPaymentUuids);
            $this->mergeByUuid($payments, $stmt->fetchAll(\PDO::FETCH_ASSOC), 'UUID_PAYMENT');
        }

        $orders = $this->uniqueStrings(array_column($factRelations, 'DS_ORDER'));
        if ($orders !== []) {
            $marks = $this->marks(count($orders));
            $stmt = $db->prepare(
                "SELECT UUID_PAYMENT, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL, IMPORT,
                        DATA_MOVIMENT, PROVIDER_REF, DS_ORDER, IDPAG, REFERENCIA_BANCARIA,
                        ESTAT, NOTES, CREATED_AT
                 FROM payment_transaction
                 WHERE DS_ORDER IN ({$marks})"
            );
            $stmt->execute($orders);
            $this->mergeByUuid($payments, $stmt->fetchAll(\PDO::FETCH_ASSOC), 'UUID_PAYMENT');
        }

        $idpags = $this->positiveInts(array_column($factRelations, 'IDPAG'));
        if ($idpags !== []) {
            $marks = $this->marks(count($idpags));
            $stmt = $db->prepare(
                "SELECT UUID_PAYMENT, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL, IMPORT,
                        DATA_MOVIMENT, PROVIDER_REF, DS_ORDER, IDPAG, REFERENCIA_BANCARIA,
                        ESTAT, NOTES, CREATED_AT
                 FROM payment_transaction
                 WHERE IDPAG IN ({$marks})"
            );
            $stmt->execute($idpags);
            $this->mergeByUuid($payments, $stmt->fetchAll(\PDO::FETCH_ASSOC), 'UUID_PAYMENT');
        }

        $rows = array_values($payments);
        usort($rows, static fn (array $a, array $b): int =>
            strcmp((string) ($a['DATA_MOVIMENT'] ?? ''), (string) ($b['DATA_MOVIMENT'] ?? ''))
        );

        return $rows;
    }

    public function findAllocations(
        \PDO $db,
        array $paymentUuids,
        array $visibleInvoiceUuids
    ): array {
        $payments = $this->uniqueStrings($paymentUuids);
        $invoices = $this->uniqueStrings($visibleInvoiceUuids);
        if ($payments === [] || $invoices === []) {
            return [];
        }

        $paymentMarks = $this->marks(count($payments));
        $invoiceMarks = $this->marks(count($invoices));
        $stmt = $db->prepare(
            "SELECT pa.ID, pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT,
                    pa.TIPUS_ASSIGNACIO, pa.CREATED_AT
             FROM payment_allocation pa
             WHERE pa.UUID_PAYMENT IN ({$paymentMarks})
               AND pa.UUID_FACTURA IN ({$invoiceMarks})
             ORDER BY pa.CREATED_AT ASC, pa.ID ASC"
        );
        $stmt->execute(array_merge($payments, $invoices));

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findCredits(
        \PDO $db,
        array $enrollmentIds,
        array $invoiceUuids,
        array $fundMovements,
        ?string $holderDocument
    ): array {
        $credits = [];
        $creditUuids = $this->uniqueStrings(array_column($fundMovements, 'UUID_CREDIT'));

        if ($creditUuids !== []) {
            $marks = $this->marks(count($creditUuids));
            $stmt = $db->prepare(
                "SELECT UUID_CREDIT, HOLDER_TYPE, HOLDER_ID, HOLDER_NIF_CIF, HOLDER_NOM_RAO,
                        IMPORT_ORIGINAL, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID,
                        UUID_FACTURA_ORIGEN, UUID_FACTURA_RECTIFICATIVA, REVIEW_AFTER,
                        ESTAT, CREATED_AT
                 FROM credit_balance
                 WHERE UUID_CREDIT IN ({$marks})"
            );
            $stmt->execute($creditUuids);
            $this->mergeByUuid($credits, $stmt->fetchAll(\PDO::FETCH_ASSOC), 'UUID_CREDIT');
        }

        $ids = $this->positiveInts($enrollmentIds);
        if ($ids !== []) {
            $marks = $this->marks(count($ids));
            $stmt = $db->prepare(
                "SELECT UUID_CREDIT, HOLDER_TYPE, HOLDER_ID, HOLDER_NIF_CIF, HOLDER_NOM_RAO,
                        IMPORT_ORIGINAL, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID,
                        UUID_FACTURA_ORIGEN, UUID_FACTURA_RECTIFICATIVA, REVIEW_AFTER,
                        ESTAT, CREATED_AT
                 FROM credit_balance
                 WHERE (
                    UPPER(HOLDER_TYPE) IN ('INSCRIPCIO', 'ENROLLMENT')
                    AND HOLDER_ID IN ({$marks})
                 ) OR (
                    UPPER(SOURCE_TYPE) IN ('INSCRIPCIO', 'ENROLLMENT')
                    AND SOURCE_ID IN ({$marks})
                 )"
            );
            $stmt->execute(array_merge($ids, $ids));
            $this->mergeByUuid($credits, $stmt->fetchAll(\PDO::FETCH_ASSOC), 'UUID_CREDIT');
        }

        $invoiceUuids = $this->uniqueStrings($invoiceUuids);
        if ($invoiceUuids !== []) {
            $marks = $this->marks(count($invoiceUuids));
            $stmt = $db->prepare(
                "SELECT UUID_CREDIT, HOLDER_TYPE, HOLDER_ID, HOLDER_NIF_CIF, HOLDER_NOM_RAO,
                        IMPORT_ORIGINAL, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID,
                        UUID_FACTURA_ORIGEN, UUID_FACTURA_RECTIFICATIVA, REVIEW_AFTER,
                        ESTAT, CREATED_AT
                 FROM credit_balance
                 WHERE UUID_FACTURA_ORIGEN IN ({$marks})
                    OR UUID_FACTURA_RECTIFICATIVA IN ({$marks})"
            );
            $stmt->execute(array_merge($invoiceUuids, $invoiceUuids));
            $this->mergeByUuid($credits, $stmt->fetchAll(\PDO::FETCH_ASSOC), 'UUID_CREDIT');
        }

        $document = self::identityCase((string) $holderDocument, true);
        if ($document !== '') {
            $stmt = $db->prepare(
                "SELECT UUID_CREDIT, HOLDER_TYPE, HOLDER_ID, HOLDER_NIF_CIF, HOLDER_NOM_RAO,
                        IMPORT_ORIGINAL, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID,
                        UUID_FACTURA_ORIGEN, UUID_FACTURA_RECTIFICATIVA, REVIEW_AFTER,
                        ESTAT, CREATED_AT
                 FROM credit_balance
                 WHERE UPPER(TRIM(HOLDER_NIF_CIF)) = ?"
            );
            $stmt->execute([$document]);
            $this->mergeByUuid($credits, $stmt->fetchAll(\PDO::FETCH_ASSOC), 'UUID_CREDIT');
        }

        return array_values($credits);
    }

    public function findPendingPaymentActions(\PDO $db, array $paymentUuids): array
    {
        $uuids = $this->uniqueStrings($paymentUuids);
        if ($uuids === []) {
            return [];
        }

        $marks = $this->marks(count($uuids));
        $stmt = $db->prepare(
            "SELECT UUID_EVENT, UUID_PAYMENT, REQUEST_ID, CORRELATION_ID, ACTION,
                    RESULT, IS_TERMINAL, REASON_CODE, ERROR_CODE, OCCURRED_AT, RECORDED_AT
             FROM payment_action_event
             WHERE UUID_PAYMENT IN ({$marks})
               AND (
                    IS_TERMINAL = 0
                    OR RESULT IN ('REQUESTED', 'QUEUED', 'PARTIAL')
               )
             ORDER BY RECORDED_AT ASC, ID ASC"
        );
        $stmt->execute($uuids);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findPendingReconciliation(
        \PDO $db,
        array $invoiceUuids,
        array $paymentUuids
    ): array {
        $invoices = $this->uniqueStrings($invoiceUuids);
        $payments = $this->uniqueStrings($paymentUuids);
        if ($invoices === [] && $payments === []) {
            return [];
        }

        $clauses = [];
        $params = [];
        if ($invoices !== []) {
            $clauses[] = 'UUID_FACTURA IN (' . $this->marks(count($invoices)) . ')';
            $params = array_merge($params, $invoices);
        }
        if ($payments !== []) {
            $clauses[] = 'UUID_PAYMENT IN (' . $this->marks(count($payments)) . ')';
            $params = array_merge($params, $payments);
        }

        $stmt = $db->prepare(
            "SELECT UUID_ITEM, UUID_RUN, ITEM_TYPE, SOURCE_REFERENCE, UUID_FACTURA,
                    UUID_PAYMENT, RESULT, DIFFERENCE_CODE, RESOLUTION_STATUS,
                    RESOLUTION_ACTION, RESOLVED_BY, RESOLVED_AT, CREATED_AT
             FROM reconciliation_item
             WHERE (" . implode(' OR ', $clauses) . ")
               AND UPPER(RESOLUTION_STATUS) NOT IN ('RESOLVED', 'CLOSED')
             ORDER BY CREATED_AT ASC"
        );
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Exact ASCII normalization is independent of PHP extensions and
     * locale. For a non-ASCII identity preserve the existing Unicode mapping
     * or fail closed; never broaden a match by transliterating a document. */
    private static function identityCase(string $value, bool $upper): string
    {
        $value = trim($value);
        if (preg_match('/^[\x00-\x7f]*$/D', $value) === 1) {
            return $upper ? strtr($value,'abcdefghijklmnopqrstuvwxyz','ABCDEFGHIJKLMNOPQRSTUVWXYZ')
                : strtr($value,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz');
        }
        if (preg_match('//u', $value) !== 1
            || !function_exists('mb_strtoupper') || !function_exists('mb_strtolower')) {
            throw SifException::unavailable('Student identity Unicode normalization unavailable');
        }
        return $upper ? mb_strtoupper($value,'UTF-8') : mb_strtolower($value,'UTF-8');
    }

    private function findEnrollment(\PDO $legacyDb, int $id, string $classificationSelect = ''): ?array
    {
        $rows = $this->readIdentityRows($legacyDb,
            'SELECT ID, NOM, COGNOMS, CORREU, DNI, TELEFON, ADRECA,
                    Codi_Postal AS CODI_POSTAL, Poblacio AS POBLACIO,
                    PERFIL, Titulacio AS TITULACIO' . $classificationSelect . '
             FROM inscripcions
             WHERE ID = ?
             LIMIT 1',
            [$id]
        );
        $row = $rows[0] ?? null;

        if (!is_array($row)) {
            return null;
        }

        $row['ID'] = (int) $row['ID'];
        return $row;
    }

    private function hasDocumentClassificationColumns(\PDO $legacyDb): bool
    {
        $rows = $this->readIdentityRows($legacyDb,
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inscripcions'
               AND COLUMN_NAME IN ('TIPUS_DOCUMENT', 'PAIS_EMISSOR_DOCUMENT')",
            []
        );
        if ($rows === []) {
            return false;
        }
        $names = array_column($rows, 'COLUMN_NAME');
        sort($names);
        if (count($rows) !== 2 || $names !== ['PAIS_EMISSOR_DOCUMENT', 'TIPUS_DOCUMENT']) {
            throw SifException::unavailable('Student document classification schema requires review');
        }
        return true;
    }

    private function assertNoDocumentClassificationConflict(array $rows): void
    {
        $known = null;
        foreach ($rows as $row) {
            if (!is_array($row) || !array_key_exists('TIPUS_DOCUMENT', $row)
                || !array_key_exists('PAIS_EMISSOR_DOCUMENT', $row)) {
                throw SifException::unavailable('Student document classification read is incomplete');
            }
            $type = $row['TIPUS_DOCUMENT'];
            $issuer = $row['PAIS_EMISSOR_DOCUMENT'];
            if ($type === null && $issuer === null) {
                continue;
            }
            // Compare the persisted classification verbatim. This is no
            // admission/ISO/fiscal eligibility check and creates no identity.
            if (!is_string($type) || !in_array($type, self::DOCUMENT_TYPES, true)
                || !is_string($issuer) || preg_match('/^[A-Z]{2}$/D', $issuer) !== 1) {
                throw SifException::conflict('Student document classification requires review');
            }
            $pair = [$type, $issuer];
            if ($known !== null && $known !== $pair) {
                throw SifException::conflict('Conflicting student document classifications prevent an economic read');
            }
            $known = $pair;
        }
    }

    /** Only identity/schema reads use this complete-read boundary. */
    private function readIdentityRows(\PDO $db, string $sql, array $params): array
    {
        try {
            $stmt = $db->prepare($sql);
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Student identity read is unavailable');
        }
        if ($stmt === false) {
            throw SifException::unavailable('Student identity read is unavailable');
        }
        try {
            if ($stmt->execute($params) !== true) {
                throw SifException::unavailable('Student identity read failed');
            }
            $this->assertIdentityReadSucceeded($stmt);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $this->assertIdentityReadSucceeded($stmt);
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Student identity read failed');
        } finally {
            try {
                $closed = $stmt->closeCursor();
            } catch (\PDOException $exception) {
                throw SifException::unavailable('Student identity read did not close');
            }
        }
        if ($closed !== true) {
            throw SifException::unavailable('Student identity read did not close');
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw SifException::unavailable('Student identity read is incomplete');
            }
        }
        return $rows;
    }

    private function assertIdentityReadSucceeded(\PDOStatement $stmt): void
    {
        $info = $stmt->errorInfo();
        if ($stmt->errorCode() !== '00000' || !is_array($info)
            || ($info[0] ?? null) !== '00000'
            || !in_array($info[1] ?? null, [null, 0, '0'], true)
            || !in_array($info[2] ?? null, [null, ''], true)) {
            throw SifException::unavailable('Student identity read is incomplete');
        }
    }

    private function positiveInts(array $values): array
    {
        $result = [];
        foreach ($values as $value) {
            if ($value !== null && is_numeric($value) && (int) $value > 0) {
                $result[(int) $value] = true;
            }
        }

        return array_keys($result);
    }

    private function uniqueStrings(array $values): array
    {
        $result = [];
        foreach ($values as $value) {
            $text = trim((string) $value);
            if ($text !== '') {
                $result[$text] = true;
            }
        }

        return array_keys($result);
    }

    private function marks(int $count): string
    {
        return implode(',', array_fill(0, $count, '?'));
    }

    private function mergeByUuid(array &$target, array $rows, string $field): void
    {
        foreach ($rows as $row) {
            $uuid = trim((string) ($row[$field] ?? ''));
            if ($uuid !== '') {
                $target[$uuid] = $row;
            }
        }
    }

    private function deduplicateRows(array $rows, callable $key): array
    {
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $key($row)] = $row;
        }

        return array_values($result);
    }
}
