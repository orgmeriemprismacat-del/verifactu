<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/**
 * Strict SELECT-only WEB reader for UC-020c stacked commercial evidence.
 * Deliberately unused in live fiscal routing until claim/dual WEB writer,
 * grant checks and E2E are integrated. Never fall back to mutable promocions.
 */
final class TemporalCourseStackedSnapshotReader
{
    public function load(\PDO $webDb, int $idInsc): array
    {
        $row = $this->loadOptional($webDb, $idInsc);
        if ($row === null) {
            throw SifException::conflict('Stacked promotion WEB snapshot missing or ambiguous');
        }
        return $row;
    }

    /**
     * A legitimate temporal-only enrollment has no stacked coupon row.
     * Absence is allowed ONLY after a successful, unambiguous SQL read.
     * Missing schema, permission error, duplicate or corrupt row fail closed.
     * Enabled only by the calling PAY/SIF route after independent flag checks.
     */
    public function loadOptional(\PDO $webDb, int $idInsc): ?array
    {
        if ($idInsc <= 0) {
            throw SifException::conflict('Invalid enrollment for stacked promotion');
        }
        try {
            $stmt = $webDb->prepare(
                'SELECT ID_INSC, IDPAG, TEMPORAL_RULE_FINGERPRINT,
                        COUPON_ROW_FINGERPRINT, QUOTE_FINGERPRINT,
                        COUPON_ID, COUPON_CODE, COUPON_ACUM, COUPON_MODE,
                        COUPON_PERCENT, BASE_AMOUNT, TEMPORAL_NET_AMOUNT,
                        TEMPORAL_DISCOUNT_AMOUNT, COUPON_BASIS_AMOUNT,
                        COUPON_DISCOUNT_AMOUNT, TOTAL_DISCOUNT_AMOUNT,
                        FINAL_NET_AMOUNT, COMPOSITE_FINGERPRINT
                 FROM course_enrollment_stacked_coupon_snapshot
                 WHERE ID_INSC = ?'
            );
            if (!$stmt || !$stmt->execute([$idInsc])) {
                throw SifException::conflict('Stacked promotion WEB snapshot unreadable');
            }
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            // Even a damaged/non-unique table can never silently select one
            // of several rows. ID_INSC primary key is additionally checked
            // by the separate WEB migration and deployment preflight.
            if ($row !== false && !is_array($row)) {
                throw SifException::conflict('Stacked promotion WEB snapshot invalid');
            }
            if ($stmt->fetch(\PDO::FETCH_ASSOC) !== false) {
                throw SifException::conflict('Stacked promotion WEB snapshot ambiguous');
            }
            return is_array($row) ? $row : null;
        } catch (\PDOException $error) {
            // Missing migration/schema or lack of SELECT permission always
            // blocks the composed fiscal route, never falls back to net-only.
            throw SifException::conflict('Stacked promotion WEB snapshot unavailable');
        }
    }
}
