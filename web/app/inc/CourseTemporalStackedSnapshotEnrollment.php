<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/CourseTemporalPromotionEnrollment.php');
require_once PrismaWebLayout::path('inc/CourseTemporalStackedEvidence.php');

/**
 * UC-020c: atomic WEB writer for the two immutable commercial snapshots.
 *
 * This does NOT begin or commit a transaction and does NOT claim a code.
 * The owner (#967) must CAS-claim the verified promocions row in the SAME
 * existing UC-107 InnoDB enrollment transaction BEFORE calling insertPair().
 * The owner must also call BOTH assertAvailable() methods before IDPAG/SMTP.
 *
 * If either INSERT fails, throw to the outer UC-107 rollback handler; never
 * catch and continue with a net-only fiscal snapshot.
 */
final class CourseTemporalStackedSnapshotEnrollment
{
    public static function assertAvailable(mysqli $db): void
    {
        $stmt = $db->prepare(
            "SELECT ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'course_enrollment_stacked_coupon_snapshot'"
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_STACKED_TABLE_CHECK_FAILED');
        }
        try {
            if (!$stmt->execute()) {
                throw new RuntimeException('COURSE_STACKED_TABLE_CHECK_FAILED');
            }
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_STACKED_SCHEMA_NOT_READY');
            }
            $stmt->bind_result($engine);
            if (!$stmt->fetch() || strtoupper((string) $engine) !== 'INNODB') {
                throw new RuntimeException('COURSE_STACKED_INNODB_REQUIRED');
            }
        } finally {
            $stmt->close();
        }
        // A preexisting table with the right name is not enough: the
        // complete shape and single-column PK must be present.
        $stmt = $db->prepare(
            'SELECT ID_INSC, IDPAG, TEMPORAL_RULE_FINGERPRINT,
                    COUPON_ROW_FINGERPRINT, QUOTE_FINGERPRINT,
                    COUPON_ID, COUPON_CODE, COUPON_ACUM, COUPON_MODE,
                    COUPON_PERCENT, BASE_AMOUNT, TEMPORAL_NET_AMOUNT,
                    TEMPORAL_DISCOUNT_AMOUNT, COUPON_BASIS_AMOUNT,
                    COUPON_DISCOUNT_AMOUNT, TOTAL_DISCOUNT_AMOUNT,
                    FINAL_NET_AMOUNT, COMPOSITE_FINGERPRINT
             FROM course_enrollment_stacked_coupon_snapshot WHERE 1=0'
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_STACKED_SCHEMA_NOT_READY');
        }
        try {
            if (!$stmt->execute()) {
                throw new RuntimeException('COURSE_STACKED_SCHEMA_NOT_READY');
            }
        } finally {
            $stmt->close();
        }
        $stmt = $db->prepare(
            "SELECT COUNT(*) AS pk_columns,
                    COALESCE(SUM(CASE WHEN COLUMN_NAME = 'ID_INSC'
                                      AND SEQ_IN_INDEX = 1 AND NON_UNIQUE = 0
                                      THEN 1 ELSE 0 END),0) AS matching_key
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'course_enrollment_stacked_coupon_snapshot'
               AND INDEX_NAME = 'PRIMARY'"
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_STACKED_PRIMARY_KEY_READ_FAILED');
        }
        try {
            if (!$stmt->execute()) {
                throw new RuntimeException('COURSE_STACKED_PRIMARY_KEY_READ_FAILED');
            }
            $stmt->bind_result($columns, $matching);
            if (!$stmt->fetch() || (int) $columns !== 1 || (int) $matching !== 1) {
                throw new RuntimeException('COURSE_STACKED_PRIMARY_KEY_REQUIRED');
            }
        } finally {
            $stmt->close();
        }
    }

    public static function insertPair(
        mysqli $db, array $temporalProof, array $stackedRow,
        int $idInsc, int $idpag
    ): void {
        // The caller must already hold the enrollment transaction and
        // a successful locked code claim; this method cannot authenticate
        // a caller-supplied row or inspect #967's unmerged CAS itself.
        CourseTemporalPromotionEnrollment::assertAvailable($db);
        self::assertAvailable($db);
        CourseTemporalStackedEvidence::assertMatches(
            $stackedRow, $temporalProof, $idInsc, $idpag
        );
        CourseTemporalPromotionEnrollment::insertSnapshot(
            $db, $temporalProof, $idInsc, $idpag,
            (string) $temporalProof['base_amount'],
            (string) $temporalProof['net_amount'], $stackedRow
        );

        $stmt = $db->prepare(
            'SELECT RULE_FINGERPRINT, NET_AMOUNT, BASE_AMOUNT
             FROM course_enrollment_temporal_snapshot WHERE ID_INSC = ? FOR UPDATE'
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_STACKED_ORIGINAL_READ_FAILED');
        }
        try {
            $stmt->bind_param('i', $idInsc);
            if (!$stmt->execute()) {
                throw new RuntimeException('COURSE_STACKED_ORIGINAL_READ_FAILED');
            }
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_STACKED_ORIGINAL_NOT_UNIQUE');
            }
            $stmt->bind_result($fp, $net, $base);
            if (!$stmt->fetch()
                || !hash_equals((string) $stackedRow['TEMPORAL_RULE_FINGERPRINT'], (string) $fp)
                || (string) $net !== (string) $stackedRow['TEMPORAL_NET_AMOUNT']
                || (string) $base !== (string) $stackedRow['BASE_AMOUNT']) {
                throw new RuntimeException('COURSE_STACKED_ORIGINAL_MISMATCH');
            }
        } finally {
            $stmt->close();
        }

        $columns = [
            'ID_INSC', 'IDPAG', 'TEMPORAL_RULE_FINGERPRINT',
            'COUPON_ROW_FINGERPRINT', 'QUOTE_FINGERPRINT', 'COUPON_ID',
            'COUPON_CODE', 'COUPON_ACUM', 'COUPON_MODE', 'COUPON_PERCENT',
            'BASE_AMOUNT', 'TEMPORAL_NET_AMOUNT',
            'TEMPORAL_DISCOUNT_AMOUNT', 'COUPON_BASIS_AMOUNT',
            'COUPON_DISCOUNT_AMOUNT', 'TOTAL_DISCOUNT_AMOUNT',
            'FINAL_NET_AMOUNT', 'COMPOSITE_FINGERPRINT',
        ];
        $values = [];
        foreach ($columns as $column) {
            if (!array_key_exists($column, $stackedRow)) {
                throw new RuntimeException('COURSE_STACKED_SNAPSHOT_INCOMPLETE');
            }
            $values[] = $stackedRow[$column];
        }
        $stmt = $db->prepare(
            'INSERT INTO course_enrollment_stacked_coupon_snapshot
             (ID_INSC, IDPAG, TEMPORAL_RULE_FINGERPRINT,
              COUPON_ROW_FINGERPRINT, QUOTE_FINGERPRINT, COUPON_ID,
              COUPON_CODE, COUPON_ACUM, COUPON_MODE, COUPON_PERCENT,
              BASE_AMOUNT, TEMPORAL_NET_AMOUNT,
              TEMPORAL_DISCOUNT_AMOUNT, COUPON_BASIS_AMOUNT,
              COUPON_DISCOUNT_AMOUNT, TOTAL_DISCOUNT_AMOUNT,
              FINAL_NET_AMOUNT, COMPOSITE_FINGERPRINT)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_STACKED_INSERT_PREPARE_FAILED');
        }
        try {
            $stmt->bind_param('iisssisiiissssssss', ...$values);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new RuntimeException('COURSE_STACKED_INSERT_FAILED');
            }
        } finally {
            $stmt->close();
        }
        // Do not COMMIT: the outer WEB UC-107 enrollment transaction owns
        // the claim, both snapshots, confirmation receipt and final commit.
    }
}
