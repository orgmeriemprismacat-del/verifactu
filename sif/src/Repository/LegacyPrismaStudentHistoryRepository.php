<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class LegacyPrismaStudentHistoryRepository
{
    public function findByDocument(
        \PDO $db,
        string $document,
        ?int $excludeEnrollmentId = null,
        ?string $evaluationAt = null,
        ?string $documentType = null,
        ?string $issuerCountry = null
    ): array {
        $document = strtoupper(trim($document));
        if (($documentType === null) !== ($issuerCountry === null)
            || ($documentType !== null && (!in_array($documentType, ['DNI','NIE','PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU'], true)
                || preg_match('/^[A-Z]{2}$/D', $issuerCountry) !== 1
                || (in_array($documentType, ['DNI','NIE'], true) && $issuerCountry !== 'ES')))) {
            throw new \InvalidArgumentException('Incomplete student document classification');
        }
        if ($document === '') {
            throw new \InvalidArgumentException('Student document is required');
        }

        $sql = 'SELECT ID, DATA_INSC, A_PAGAR, PAGAMENT, OBSERVACIONS, GENERAT, IDPAG,
                       FACTURA_RELACIONADA, TIPUS_INSC, `INSC CURS` AS INSC_CURS,
                       CASE WHEN (UPPER(COALESCE(i.`INSC CURS`, \'\')) = \'R\'
                            OR UPPER(COALESCE(i.TIPUS_INSC, \'\')) = \'R\'
                            OR UPPER(COALESCE(i.OBSERVACIONS, \'\')) LIKE \'%CURS REGAL%\')
                            THEN 1 ELSE 0 END AS GIFT_RECONCILED
                FROM inscripcions i
                WHERE BINARY UPPER(TRIM(i.DNI)) = BINARY ?
        AND (
            (BINARY i.TIPUS_DOCUMENT = BINARY ? AND BINARY i.PAIS_EMISSOR_DOCUMENT = BINARY ?)
            OR (i.TIPUS_DOCUMENT IS NULL AND i.PAIS_EMISSOR_DOCUMENT IS NULL
                AND NOT EXISTS (
                    SELECT 1 FROM inscripcions uc087_other
                    WHERE BINARY UPPER(TRIM(uc087_other.DNI)) = BINARY UPPER(TRIM(i.DNI))
                      AND NOT (uc087_other.TIPUS_DOCUMENT IS NULL AND uc087_other.PAIS_EMISSOR_DOCUMENT IS NULL)
                      AND NOT (BINARY uc087_other.TIPUS_DOCUMENT <=> BINARY ?
                               AND BINARY uc087_other.PAIS_EMISSOR_DOCUMENT <=> BINARY ?)
                ))
        ) AND (NOT (UPPER(COALESCE(i.`INSC CURS`, \'\')) = \'R\' OR UPPER(COALESCE(i.TIPUS_INSC, \'\')) = \'R\' OR UPPER(COALESCE(i.OBSERVACIONS, \'\')) LIKE \'%CURS REGAL%\') OR (
            i.A_PAGAR = 0 AND
            (SELECT COUNT(*) = 1 AND COALESCE(SUM(CASE WHEN g.USAT = i.ID
                 AND g.FACT_REL <=> i.FACTURA_RELACIONADA THEN 1 ELSE 0 END), 0) = 1
             FROM regal g WHERE BINARY g.CODI = BINARY i.pag_observacions)
        ))';
        $parameters = [$document, $documentType, $issuerCountry, $documentType, $issuerCountry];

        if ($excludeEnrollmentId !== null) {
            if ($excludeEnrollmentId < 1) {
                throw new \InvalidArgumentException('Excluded enrollment id must be positive');
            }
            $sql .= ' AND ID <> ?';
            $parameters[] = $excludeEnrollmentId;
        }

        if ($evaluationAt !== null) {
            $evaluationAt = trim($evaluationAt);
            if ($evaluationAt === '') {
                throw new \InvalidArgumentException('Evaluation timestamp cannot be empty');
            }
            $sql .= ' AND DATA_INSC <= ?';
            $parameters[] = $evaluationAt;
        }

        $sql .= ' ORDER BY ID DESC';

        try {
            $stmt = $db->prepare($sql);
            if ($stmt === false) {
                throw SifException::unavailable('Alumne PrisMa history query could not be prepared.');
            }
            if ($stmt->execute($parameters) !== true) {
                throw SifException::unavailable('Alumne PrisMa history query could not be executed.');
            }

            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || $stmt->errorCode() !== '00000') {
                throw SifException::unavailable('Alumne PrisMa history query could not be read.');
            }
        } catch (\PDOException $exception) {
            // ERRMODE_EXCEPTION is no less technical than ERRMODE_SILENT.
            // Never turn a broken history SELECT into an ineligible student.
            throw SifException::unavailable('Alumne PrisMa history query is unavailable.');
        }
        return $rows;
    }
}
