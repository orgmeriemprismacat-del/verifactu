-- WEB-DEV ONLY / UC020b ID_INSC=125400 / 17-11-2026
-- Manually approved recovery after the SIF/WEB read-only preflight.
-- Immutable original is COPIED to a private InnoDB audit archive first.
-- NEVER use this to clean genuine enrollments, discount evidence or SIF rows.
-- The workflow is DISABLED by default and performs no data mutation until
-- @uc020b_sif_verified=1 and @uc020b_operator is explicitly populated.
-- Run as one multi-statement batch in phpMyAdmin, on WEB-DEV web_dev.
-- Do not run while WEB-DEV enrollment tests are in progress.
-- No temporary endpoints or public web-accessible diagnostics.

SET @uc020b_sif_verified := 0; -- change to 1 ONLY after both SIF queries are empty
SET @uc020b_operator := '';    -- e.g. an accountable operator ID (not a password)
SET @uc020b_incident := '2792cd90ea6dabc0';
SET @uc020b_target := 125400;
SET @uc020b_created := '2026-11-17 00:00:27';

-- New private audit copy. Never change or drop the original's UNIQUE indexes.
CREATE TABLE IF NOT EXISTS web_dev.uc020b_orphan_receipt_quarantine (
  ID_INSC INT NOT NULL,
  REQUEST_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ACADEMIC_KEY VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  QUOTE_FINGERPRINT CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  DISCOUNT_TYPE TINYINT UNSIGNED NOT NULL,
  GROSS_AMOUNT DECIMAL(10,2) NOT NULL,
  NET_AMOUNT DECIMAL(10,2) NOT NULL,
  CREATED_AT DATETIME NOT NULL,
  SNAPSHOT_AT DATETIME(6) NOT NULL,
  QUARANTINED_AT DATETIME(6) NULL,
  STATUS ENUM('SNAPSHOT_ONLY','QUARANTINED') NOT NULL DEFAULT 'SNAPSHOT_ONLY',
  INCIDENT_REF CHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  OPERATOR_ID VARCHAR(80) NOT NULL,
  SIF_ABSENCE_AT DATETIME(6) NOT NULL,
  PRIMARY KEY(ID_INSC),
  UNIQUE KEY uq_uc020b_orphan_original_request(REQUEST_HASH)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reuse the EXACT UC107 named academic mutex. If it cannot be acquired,
-- @uc020b_locked is not 1 and no source row will be touched.
SET @uc020b_academic := (
  SELECT ACADEMIC_KEY
  FROM web_dev.uc020b_pending_enrollment_request
  WHERE ID_INSC=125400 AND CREATED_AT='2026-11-17 00:00:27'
);
SET @uc020b_locked := GET_LOCK(@uc020b_academic,5);

START TRANSACTION;

-- Lock the exact immutable source receipt while rechecking every condition.
SELECT ID_INSC, CREATED_AT, DISCOUNT_TYPE
FROM web_dev.uc020b_pending_enrollment_request
WHERE ID_INSC=125400 AND CREATED_AT='2026-11-17 00:00:27'
FOR UPDATE;

-- This SELECT must copy EXACTLY ONE row; if it copies zero, NO DELETE follows.
INSERT INTO web_dev.uc020b_orphan_receipt_quarantine
 (ID_INSC,REQUEST_HASH,ACADEMIC_KEY,QUOTE_FINGERPRINT,
  DISCOUNT_TYPE,GROSS_AMOUNT,NET_AMOUNT,CREATED_AT,
  SNAPSHOT_AT,QUARANTINED_AT,STATUS,INCIDENT_REF,OPERATOR_ID,SIF_ABSENCE_AT)
SELECT r.ID_INSC,r.REQUEST_HASH,r.ACADEMIC_KEY,r.QUOTE_FINGERPRINT,
       r.DISCOUNT_TYPE,r.GROSS_AMOUNT,r.NET_AMOUNT,r.CREATED_AT,
       UTC_TIMESTAMP(6),NULL,'SNAPSHOT_ONLY',@uc020b_incident,@uc020b_operator,UTC_TIMESTAMP(6)
FROM web_dev.uc020b_pending_enrollment_request r
WHERE r.ID_INSC=@uc020b_target
  AND r.CREATED_AT=@uc020b_created
  AND DATABASE()='web_dev'
  AND @uc020b_locked=1
  AND @uc020b_sif_verified=1
  AND @uc020b_operator REGEXP '^[A-Za-z][A-Za-z0-9._-]{2,79}$'
  AND r.DISCOUNT_TYPE IN (5,6,7,8)
  AND r.GROSS_AMOUNT > r.NET_AMOUNT
  AND r.NET_AMOUNT > 0
  AND NOT EXISTS (SELECT 1 FROM web_dev.inscripcions i WHERE i.ID=r.ID_INSC)
  AND NOT EXISTS (SELECT 1 FROM web_dev.uc020b_web_projection_receipt p WHERE p.ID_INSC=r.ID_INSC)
  AND NOT EXISTS (SELECT 1 FROM web_dev.uc020b_document_ready_notification n WHERE n.ID_INSC=r.ID_INSC)
  AND NOT EXISTS (SELECT 1 FROM web_dev.uc107_enrollment_receipt x
      WHERE x.ID_INSC=r.ID_INSC
         OR (x.ACADEMIC_KEY=r.ACADEMIC_KEY AND x.STATUS<>'RECONCILED_ABORTED'))
  AND NOT EXISTS (SELECT 1 FROM web_dev.course_enrollment_attempt_journal x
      WHERE x.ID_INSC=r.ID_INSC
         OR (x.ACADEMIC_LOCK_KEY=r.ACADEMIC_KEY
             AND x.STATE IN ('STARTED','PERSISTED','REVIEW_REQUIRED')));

SET @uc020b_copied := ROW_COUNT();

-- Release the UNIQUE academic key only after a successful FULL snapshot.
-- All original columns must still match the archived version.
DELETE r FROM web_dev.uc020b_pending_enrollment_request r
JOIN web_dev.uc020b_orphan_receipt_quarantine a
  ON a.ID_INSC=r.ID_INSC
 AND a.REQUEST_HASH=r.REQUEST_HASH
 AND a.ACADEMIC_KEY=r.ACADEMIC_KEY
 AND a.QUOTE_FINGERPRINT=r.QUOTE_FINGERPRINT
 AND a.DISCOUNT_TYPE=r.DISCOUNT_TYPE
 AND a.GROSS_AMOUNT=r.GROSS_AMOUNT
 AND a.NET_AMOUNT=r.NET_AMOUNT
 AND a.CREATED_AT=r.CREATED_AT
WHERE r.ID_INSC=@uc020b_target
  AND r.CREATED_AT=@uc020b_created
  AND DATABASE()='web_dev'
  AND @uc020b_locked=1
  AND @uc020b_sif_verified=1
  AND @uc020b_copied=1
  AND a.STATUS='SNAPSHOT_ONLY'
  AND a.INCIDENT_REF=@uc020b_incident
  AND a.OPERATOR_ID=@uc020b_operator
  AND NOT EXISTS (SELECT 1 FROM web_dev.inscripcions i WHERE i.ID=r.ID_INSC)
  AND NOT EXISTS (SELECT 1 FROM web_dev.uc020b_web_projection_receipt p WHERE p.ID_INSC=r.ID_INSC)
  AND NOT EXISTS (SELECT 1 FROM web_dev.uc020b_document_ready_notification n WHERE n.ID_INSC=r.ID_INSC)
  AND NOT EXISTS (SELECT 1 FROM web_dev.uc107_enrollment_receipt x
      WHERE x.ID_INSC=r.ID_INSC
         OR (x.ACADEMIC_KEY=r.ACADEMIC_KEY AND x.STATUS<>'RECONCILED_ABORTED'))
  AND NOT EXISTS (SELECT 1 FROM web_dev.course_enrollment_attempt_journal x
      WHERE x.ID_INSC=r.ID_INSC
         OR (x.ACADEMIC_LOCK_KEY=r.ACADEMIC_KEY
             AND x.STATE IN ('STARTED','PERSISTED','REVIEW_REQUIRED')));

SET @uc020b_removed := ROW_COUNT();

UPDATE web_dev.uc020b_orphan_receipt_quarantine
SET STATUS='QUARANTINED',QUARANTINED_AT=UTC_TIMESTAMP(6)
WHERE ID_INSC=@uc020b_target
  AND INCIDENT_REF=@uc020b_incident
  AND OPERATOR_ID=@uc020b_operator
  AND STATUS='SNAPSHOT_ONLY'
  AND @uc020b_copied=1
  AND @uc020b_removed=1;

SET @uc020b_marked := ROW_COUNT();

COMMIT;
SELECT IF(@uc020b_locked=1, RELEASE_LOCK(@uc020b_academic), 0)
  AS ACADEMIC_LOCK_RELEASED;

-- Expected success: COPIED=1, REMOVED=1, MARKED=1 and original_count=0.
-- If any value differs, STOP: do not retry or alter the source manually.
SELECT @uc020b_copied AS COPIED, @uc020b_removed AS REMOVED,
       @uc020b_marked AS MARKED, @uc020b_locked AS LOCK_ACQUIRED,
       (SELECT COUNT(*) FROM web_dev.uc020b_pending_enrollment_request
        WHERE ID_INSC=125400) AS ORIGINAL_COUNT,
       (SELECT STATUS FROM web_dev.uc020b_orphan_receipt_quarantine
        WHERE ID_INSC=125400) AS ARCHIVE_STATUS;
