<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/CourseRegistrationPriceGuard.php');
require_once PrismaWebLayout::path('inc/CourseTemporalPromotionProof.php');

/**
 * UC-020c WEB adapter. The preview/PriceGuard remains the owner of the
 * initial quote; this adapter identifies its exact catalogue source and
 * persists evidence. It never creates payments, invoices or fiscal records.
 *
 * The caller MUST re-read with $lock=true inside the very same InnoDB
 * transaction as INSERT into inscripcions and insertSnapshot().
 */
final class CourseTemporalPromotionEnrollment
{
    public static function assertAvailable(mysqli $db): void
    {
        $tables = ['preu', 'descomptes', 'inscripcions', 'course_enrollment_temporal_snapshot'];
        $stmt = $db->prepare(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
             ('preu', 'descomptes', 'inscripcions', 'course_enrollment_temporal_snapshot')"
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_TEMPORAL_ENGINE_CHECK_FAILED');
        }
        $found = [];
        try {
            $stmt->execute();
            $stmt->bind_result($name, $engine);
            while ($stmt->fetch()) {
                $found[(string) $name] = strtoupper((string) $engine);
            }
        } finally {
            $stmt->close();
        }
        foreach ($tables as $table) {
            if (($found[$table] ?? null) !== 'INNODB') {
                throw new RuntimeException('COURSE_TEMPORAL_INNODB_REQUIRED');
            }
        }
        // The table may exist with an obsolete shape. Check every field
        // before allocating IDPAG or preparing any recovery SMTP.
        $stmt = $db->prepare(
            'SELECT ID_INSC, IDPAG, ID_PREU, TIPUS, DESCOMPTE_ID,
                    CURS_SCOPE, MES_SCOPE, ENROLLMENT_COURSE_CODE, ENROLLMENT_HOURS,
                    ENROLLMENT_EDITION, RULE_VALID_FROM_EPOCH,
                    RULE_VALID_TO_EPOCH, RULE_EVALUATED_AT_EPOCH,
                    PERCENTATGE, BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT,
                    RULE_FINGERPRINT
             FROM course_enrollment_temporal_snapshot WHERE 1 = 0'
        );
        if (!$stmt || !$stmt->execute()) {
            throw new RuntimeException('COURSE_TEMPORAL_SCHEMA_NOT_READY');
        }
        $stmt->close();

        // An arbitrary existing table with the right columns but no unique
        // enrollment identity must not be trusted. The SIF reader also
        // rejects ambiguous rows independently.
        $stmt = $db->prepare(
            "SELECT COUNT(*) AS pk_columns,
                    COALESCE(SUM(CASE WHEN COLUMN_NAME = 'ID_INSC'
                                      AND SEQ_IN_INDEX = 1 AND NON_UNIQUE = 0
                                      THEN 1 ELSE 0 END), 0) AS matching_key
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'course_enrollment_temporal_snapshot'
               AND INDEX_NAME = 'PRIMARY'"
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_TEMPORAL_PRIMARY_KEY_READ_FAILED');
        }
        try {
            $stmt->execute();
            $stmt->bind_result($pkColumns, $matchingKey);
            if (!$stmt->fetch() || (int) $pkColumns !== 1 || (int) $matchingKey !== 1) {
                throw new RuntimeException('COURSE_TEMPORAL_PRIMARY_KEY_REQUIRED');
            }
        } finally {
            $stmt->close();
        }

        // InnoDB only guarantees next-key locking of matching price/rule
        // ranges under REPEATABLE READ. READ COMMITTED disables the gap-lock
        // protection needed to stop an overlapping rule from appearing
        // between the locking read and enrollment COMMIT.
        $stmt = $db->prepare('SELECT @@session.transaction_isolation');
        if (!$stmt) {
            throw new RuntimeException('COURSE_TEMPORAL_ISOLATION_READ_FAILED');
        }
        try {
            if (!$stmt->execute()) {
                throw new RuntimeException('COURSE_TEMPORAL_ISOLATION_READ_FAILED');
            }
            $stmt->bind_result($isolation);
            if (!$stmt->fetch() || strtoupper(str_replace('_', '-', (string) $isolation))
                !== 'REPEATABLE-READ') {
                throw new RuntimeException('COURSE_TEMPORAL_REPEATABLE_READ_REQUIRED');
            }
        } finally {
            $stmt->close();
        }

        // The range-lock query below FORCEs this concrete index, defined
        // in the versioned WEB schema. Do not silently fall back to a
        // different index chosen by an optimizer after schema drift.
        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM (
                SELECT INDEX_NAME FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'descomptes'
                  AND INDEX_NAME = 'idx_desc_price_window'
                GROUP BY INDEX_NAME
                HAVING SUM(CASE WHEN COLUMN_NAME = 'ID_PREU'
                                 AND SEQ_IN_INDEX = 1 THEN 1 ELSE 0 END) = 1
                   AND SUM(CASE WHEN COLUMN_NAME = 'DATAI'
                                 AND SEQ_IN_INDEX = 2 THEN 1 ELSE 0 END) = 1
             ) AS indexed_range"
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_TEMPORAL_RANGE_INDEX_READ_FAILED');
        }
        try {
            if (!$stmt->execute()) {
                throw new RuntimeException('COURSE_TEMPORAL_RANGE_INDEX_READ_FAILED');
            }
            $stmt->bind_result($matchingIndexCount);
            if (!$stmt->fetch() || (int) $matchingIndexCount !== 1) {
                throw new RuntimeException('COURSE_TEMPORAL_RANGE_INDEX_REQUIRED');
            }
        } finally {
            $stmt->close();
        }
    }

    /** @return array<string,int|string|null> */
    public static function selectedProof(
        mysqli $db, int $idPrice, string $courseCode, string $hours,
        string $edition, int $selectedType, string $base, string $net,
        bool $lock = false
    ): array {
        if ($idPrice <= 0 || $selectedType < 11 || $selectedType > 99
            || $courseCode === '' || $hours === '' || $edition === '') {
            throw new RuntimeException('COURSE_TEMPORAL_CONTEXT_INVALID');
        }
        $suffix = $lock ? ' FOR UPDATE' : '';
        // An initial server price is not enough: the base must still be the
        // same while both the catalogue row and enrollment are locked.
        $stmt = $db->prepare(
            'SELECT IMPORT FROM preu WHERE ID = ? AND DATAI <= CURRENT_TIMESTAMP
             AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)' . $suffix
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_TEMPORAL_BASE_READ_FAILED');
        }
        try {
            $stmt->bind_param('i', $idPrice);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_TEMPORAL_BASE_NOT_UNIQUE');
            }
            $stmt->bind_result($currentBase);
            $stmt->fetch();
        } finally {
            $stmt->close();
        }
        if (CourseRegistrationPriceGuard::cents((string) $currentBase)
            !== CourseRegistrationPriceGuard::cents($base)) {
            throw new RuntimeException('COURSE_TEMPORAL_RECONFIRM');
        }

        // Existing WEB preview prioritizes higher TIPUS; do not let a POST
        // force a lower-priority row or choose arbitrarily between two rows
        // of the same type. Type 15 eligibility/checkboxes are first checked
        // by the authoritative PriceGuard, not by this SQL helper.
        $stmt = $db->prepare(
            'SELECT ID, ID_PREU, TIPUS, CURS, MES, PERCENTATGE, PREU,
                    UNIX_TIMESTAMP(DATAI), UNIX_TIMESTAMP(DATAF),
                    UNIX_TIMESTAMP()
             FROM descomptes FORCE INDEX (idx_desc_price_window) WHERE ID_PREU = ?
               AND TIPUS BETWEEN 11 AND 99
               AND DATAI <= CURRENT_TIMESTAMP
               AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
               AND (CURS = ? OR CURS = ? OR CURS = \'TOTS\')
               AND (MES = ? OR MES = \'TOTS\')
             ORDER BY TIPUS DESC, ID ASC' . $suffix
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_TEMPORAL_RULE_READ_FAILED');
        }
        try {
            $stmt->bind_param('isss', $idPrice, $courseCode, $hours, $edition);
            $stmt->execute();
            $stmt->bind_result($id, $rulePriceId, $type, $courseScope,
                $editionScope, $percent, $ruleNet, $start, $end, $evaluated);
            $best = null;
            while ($stmt->fetch()) {
                if ($best === null) {
                    $best = [
                        'ID' => (string) $id, 'ID_PREU' => (string) $rulePriceId,
                        'TIPUS' => (string) $type, 'CURS' => (string) $courseScope,
                        'MES' => (string) $editionScope, 'PERCENTATGE' => (string) $percent,
                        'PREU' => (string) $ruleNet,
                        'START_EPOCH' => (string) $start,
                        'END_EPOCH' => $end === null ? null : (string) $end,
                    ];
                    $at = (int) $evaluated;
                } elseif ((int) $type === (int) $best['TIPUS']) {
                    throw new RuntimeException('COURSE_TEMPORAL_RULE_AMBIGUOUS');
                } else {
                    break; // a lower-ranked type cannot change the winner
                }
            }
        } finally {
            $stmt->close();
        }
        if ($best === null || (int) $best['TIPUS'] !== $selectedType) {
            throw new RuntimeException('COURSE_TEMPORAL_PRECEDENCE_CHANGED');
        }
        $proof = CourseTemporalPromotionProof::fromSelectedRow(
            $best, $idPrice, $courseCode, $hours, $edition, $base, $at
        );
        if (CourseRegistrationPriceGuard::cents((string) $proof['net_amount'])
            !== CourseRegistrationPriceGuard::cents($net)) {
            throw new RuntimeException('COURSE_TEMPORAL_RECONFIRM');
        }
        return $proof;
    }

    /** Must be called within the open enrollment transaction. */
    public static function insertSnapshot(
        mysqli $db, array $proof, int $idInsc, int $idpag,
        string $baseAmount, string $netAmount,
        ?array $stackedEvidence = null
    ): void {
        if ($idInsc <= 0 || $idpag <= 0
            || ($proof['origin'] ?? '') !== 'PROMOCIO_TEMPORAL'
            || !hash_equals((string) ($proof['base_amount'] ?? ''), $baseAmount)
            || !hash_equals((string) ($proof['net_amount'] ?? ''), $netAmount)
            || !preg_match('/^[0-9a-f]{64}$/D', (string) ($proof['rule_fingerprint'] ?? ''))) {
            throw new RuntimeException('COURSE_TEMPORAL_SNAPSHOT_INVALID');
        }
        $idPrice = (int) $proof['price_id'];
        $type = (int) $proof['discount_type'];
        $id = (int) $proof['discount_id'];
        $courseScope = (string) $proof['course_scope'];
        $editionScope = (string) $proof['edition_scope'];
        $enrollmentCourse = (string) ($proof['enrollment_course_code'] ?? '');
        $enrollmentHours = (string) ($proof['enrollment_hours'] ?? '');
        $enrollmentEdition = (string) ($proof['enrollment_edition'] ?? '');
        if ($enrollmentCourse === '' || $enrollmentHours === ''
            || $enrollmentEdition === ''
            || !in_array($courseScope, ['TOTS', $enrollmentCourse, $enrollmentHours], true)
            || !in_array($editionScope, ['TOTS', $enrollmentEdition], true)) {
            throw new RuntimeException('COURSE_TEMPORAL_SNAPSHOT_CONTEXT_INVALID');
        }
        $start = (int) $proof['valid_from_epoch'];
        $end = $proof['valid_to_epoch'] === null ? null : (int) $proof['valid_to_epoch'];
        $at = (int) $proof['evaluated_at_epoch'];
        $pct = $proof['discount_pct'] === null ? 0 : (int) $proof['discount_pct'];
        $discount = (string) $proof['discount_amount'];
        $fingerprint = (string) $proof['rule_fingerprint'];

        // Stacked promotion: the first WEB snapshot must still freeze the
        // original temporal offer, while the persisted inscription A_PAGAR
        // is the FINAL net after the separately claimed ACUM=1 coupon.
        // Never accept an unchecked alternate net or switch this behavior
        // for ordinary UC-020c enrollments.
        $enrollmentPayable = $netAmount;
        if ($stackedEvidence !== null) {
            require_once PrismaWebLayout::path('inc/CourseTemporalStackedEvidence.php');
            CourseTemporalStackedEvidence::assertMatches(
                $stackedEvidence, $proof, $idInsc, $idpag
            );
            $enrollmentPayable = $stackedEvidence['FINAL_NET_AMOUNT'];
        }

        // PHP's legacy INSERT uses a double bind for A_PAGAR. Verify what
        // InnoDB actually persisted BEFORE freezing any fiscal-price proof,
        // in the SAME UC-107 enrollment transaction. A mismatch must roll
        // back enrollment, UC-107 receipt and this snapshot as one unit.
        $check = $db->prepare(
            'SELECT IDPAG, A_PAGAR, TIPUS_DESC, CURS, MES
             FROM inscripcions WHERE ID = ? FOR UPDATE'
        );
        if (!$check) {
            throw new RuntimeException('COURSE_TEMPORAL_ENROLLMENT_READ_FAILED');
        }
        try {
            $check->bind_param('i', $idInsc);
            if (!$check->execute()) {
                throw new RuntimeException('COURSE_TEMPORAL_ENROLLMENT_READ_FAILED');
            }
            $check->store_result();
            if ($check->num_rows !== 1) {
                throw new RuntimeException('COURSE_TEMPORAL_ENROLLMENT_NOT_UNIQUE');
            }
            $check->bind_result($storedIdpag, $storedNet, $storedType,
                $storedCourse, $storedEdition);
            if (!$check->fetch()
                || (int) $storedIdpag !== $idpag
                || (int) $storedType !== $type
                || (string) $storedCourse !== $enrollmentCourse
                || (string) $storedEdition !== $enrollmentEdition
                || CourseRegistrationPriceGuard::cents((string) $storedNet)
                    !== CourseRegistrationPriceGuard::cents($enrollmentPayable)) {
                throw new RuntimeException('COURSE_TEMPORAL_ENROLLMENT_MISMATCH');
            }
        } finally {
            $check->close();
        }

        $stmt = $db->prepare(
            'INSERT INTO course_enrollment_temporal_snapshot
             (ID_INSC, IDPAG, ID_PREU, TIPUS, DESCOMPTE_ID, CURS_SCOPE, MES_SCOPE,
              ENROLLMENT_COURSE_CODE, ENROLLMENT_HOURS, ENROLLMENT_EDITION,
              RULE_VALID_FROM_EPOCH, RULE_VALID_TO_EPOCH, RULE_EVALUATED_AT_EPOCH,
              PERCENTATGE, BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT, RULE_FINGERPRINT)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_TEMPORAL_SNAPSHOT_PREPARE_FAILED');
        }
        try {
            $stmt->bind_param('iiiiisssssiiiissss', $idInsc, $idpag, $idPrice,
                $type, $id, $courseScope, $editionScope,
                $enrollmentCourse, $enrollmentHours, $enrollmentEdition,
                $start, $end, $at, $pct,
                $baseAmount, $discount, $netAmount, $fingerprint);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new RuntimeException('COURSE_TEMPORAL_SNAPSHOT_INSERT_FAILED');
            }
        } finally {
            $stmt->close();
        }
    }
}
