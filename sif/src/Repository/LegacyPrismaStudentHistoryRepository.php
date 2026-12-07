<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class LegacyPrismaStudentHistoryRepository
{
    public function findByDocument(
        \PDO $db,
        string $document,
        ?int $excludeEnrollmentId = null,
        ?string $evaluationAt = null
    ): array {
        $document = trim($document);
        if ($document === '') {
            throw new \InvalidArgumentException('Student document is required');
        }

        $sql = 'SELECT ID, DATA_INSC, A_PAGAR, PAGAMENT, OBSERVACIONS, GENERAT, IDPAG,
                       FACTURA_RELACIONADA, TIPUS_INSC, `INSC CURS` AS INSC_CURS
                FROM inscripcions
                WHERE DNI = ? AND (
                    (COALESCE(inscripcions.TIPUS_INSC, \'\') <> \'R\' AND COALESCE(inscripcions.OBSERVACIONS, \'\') NOT LIKE \'%CURS REGAL%\')
                    OR (inscripcions.A_PAGAR = 0 AND
                        (SELECT COUNT(*) = 1 AND COALESCE(SUM(CASE WHEN g.USAT = inscripcions.ID
                            AND g.FACT_REL <=> inscripcions.FACTURA_RELACIONADA THEN 1 ELSE 0 END), 0) = 1
                         FROM regal g WHERE BINARY g.CODI = BINARY inscripcions.pag_observacions))
                )';
        $parameters = [$document];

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
            if (!is_array($rows)) {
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
