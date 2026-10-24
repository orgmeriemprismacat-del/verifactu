<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/**
 * Strict, read-only UC-020c boundary. An immutable WEB snapshot is addressed
 * by the exact enrollment ID; zero or multiple rows never authorize a receipt.
 * No descomptes, current price lookup or fiscal write is permitted here.
 */
final class TemporalCourseSnapshotReader
{
    public function load(\PDO $db, int $inscriptionId): array
    {
        if ($inscriptionId <= 0) {
            throw SifException::validation('Invalid inscription ID for temporal course snapshot');
        }

        try {
            $stmt = $db->prepare(
                'SELECT IDPAG, ID_PREU, TIPUS, DESCOMPTE_ID, CURS_SCOPE, MES_SCOPE,
                        ENROLLMENT_COURSE_CODE, ENROLLMENT_HOURS, ENROLLMENT_EDITION,
                        RULE_VALID_FROM_EPOCH, RULE_VALID_TO_EPOCH,
                        RULE_EVALUATED_AT_EPOCH, PERCENTATGE, BASE_AMOUNT,
                        DISCOUNT_AMOUNT, NET_AMOUNT, RULE_FINGERPRINT
                 FROM course_enrollment_temporal_snapshot WHERE ID_INSC = ?'
            );
            if ($stmt === false || !$stmt->execute([$inscriptionId])) {
                throw SifException::conflict('WEB frozen temporal snapshot read failed');
            }
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw SifException::conflict('Frozen temporal promotion missing for course inscription');
            }
            // Do not silently accept the first row when the WEB unique index
            // is missing or an unexpected schema migration has occurred.
            if (is_array($stmt->fetch(\PDO::FETCH_ASSOC))) {
                throw SifException::conflict('Multiple frozen temporal snapshots for inscription');
            }
        } catch (\PDOException $exception) {
            if (in_array((string) $exception->getCode(), ['42S02', '42S22'], true)) {
                throw SifException::conflict('WEB temporal pricing snapshot migration not available');
            }
            throw $exception;
        }

        return $row;
    }
}
