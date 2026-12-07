-- UC-020c / DEC-UC020C-2026-10-17-02.
-- Additive, WEB-only composite commercial proof for an approved ACUM=1
-- temporal + unique-code combination. NOT EXECUTED.
-- Depends on 2026_10_16_course_enrollment_temporal_snapshot.sql and
-- the corresponding non-mutating source validation and CAS claim from #967.
-- Do NOT enable a feature flag based only on this DDL.
--
-- This table MUST be inserted once in the original UC-107 InnoDB enrollment
-- transaction AFTER a successful unique-code claim and the temporal snapshot,
-- and BEFORE the durable confirmation receipt/COMMIT. The PAY reader must be
-- SELECT-only and fail closed if either related proof is missing or mismatched.
CREATE TABLE IF NOT EXISTS course_enrollment_stacked_coupon_snapshot (
  ID_INSC INT NOT NULL,
  IDPAG BIGINT UNSIGNED NOT NULL,
  TEMPORAL_RULE_FINGERPRINT CHAR(64)
      CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  COUPON_ROW_FINGERPRINT CHAR(64)
      CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  QUOTE_FINGERPRINT CHAR(64)
      CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  COUPON_ID INT NOT NULL,
  COUPON_CODE VARCHAR(25)
      CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  COUPON_ACUM TINYINT NOT NULL,
  COUPON_MODE TINYINT NOT NULL,
  COUPON_PERCENT INT DEFAULT NULL,
  BASE_AMOUNT DECIMAL(12,2) NOT NULL,
  TEMPORAL_NET_AMOUNT DECIMAL(12,2) NOT NULL,
  TEMPORAL_DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  COUPON_BASIS_AMOUNT DECIMAL(12,2) NOT NULL,
  COUPON_DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  TOTAL_DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  FINAL_NET_AMOUNT DECIMAL(12,2) NOT NULL,
  COMPOSITE_FINGERPRINT CHAR(64)
      CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CREATED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ID_INSC),
  KEY idx_course_stack_idpag (IDPAG),
  CONSTRAINT chk_course_stack_acum CHECK (COUPON_ACUM = 1),
  CONSTRAINT chk_course_stack_mode CHECK (
      (COUPON_MODE = 0 AND COUPON_PERCENT BETWEEN 1 AND 99)
      OR (COUPON_MODE IN (1,2) AND COUPON_PERCENT IS NULL)
  ),
  CONSTRAINT chk_course_stack_positive CHECK (
      COUPON_ID > 0 AND BASE_AMOUNT > 0 AND TEMPORAL_NET_AMOUNT > 0
      AND TEMPORAL_DISCOUNT_AMOUNT > 0 AND COUPON_DISCOUNT_AMOUNT > 0
      AND TOTAL_DISCOUNT_AMOUNT > 0 AND FINAL_NET_AMOUNT > 0
  ),
  CONSTRAINT chk_course_stack_first CHECK (
      BASE_AMOUNT = TEMPORAL_NET_AMOUNT + TEMPORAL_DISCOUNT_AMOUNT
  ),
  CONSTRAINT chk_course_stack_second CHECK (
      COUPON_BASIS_AMOUNT = TEMPORAL_NET_AMOUNT AND
      TEMPORAL_NET_AMOUNT = FINAL_NET_AMOUNT + COUPON_DISCOUNT_AMOUNT
  ),
  CONSTRAINT chk_course_stack_total CHECK (
      BASE_AMOUNT = FINAL_NET_AMOUNT + TOTAL_DISCOUNT_AMOUNT AND
      TOTAL_DISCOUNT_AMOUNT =
          TEMPORAL_DISCOUNT_AMOUNT + COUPON_DISCOUNT_AMOUNT
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Separate DBA-authorized step. Do not replace existing triggers or
-- auto-drop them on repeated application; conflicting definitions require
-- investigation and resolution under change control.
CREATE TRIGGER trg_uc020c_stack_no_update
BEFORE UPDATE ON course_enrollment_stacked_coupon_snapshot
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'UC020C_STACKED_SNAPSHOT_IMMUTABLE_UPDATE';

CREATE TRIGGER trg_uc020c_stack_no_delete
BEFORE DELETE ON course_enrollment_stacked_coupon_snapshot
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'UC020C_STACKED_SNAPSHOT_IMMUTABLE_DELETE';

-- DBA postflight: audit bodies, not names alone. Requires TRIGGER privilege
-- for inspection, which must NOT be given to the WEB application account.
SELECT DATABASE() AS reviewed_web_database;
SELECT TRIGGER_NAME, EVENT_MANIPULATION, ACTION_TIMING, ACTION_STATEMENT
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND EVENT_OBJECT_TABLE = 'course_enrollment_stacked_coupon_snapshot'
  AND TRIGGER_NAME IN ('trg_uc020c_stack_no_update',
                       'trg_uc020c_stack_no_delete')
ORDER BY TRIGGER_NAME;

-- Check effective privileges (including inherited schema/roles): WEB should
-- only SELECT/INSERT this table, PAY/SIF SELECT, neither DROP nor TRUNCATE.
-- Triggers do NOT protect against a privileged DROP/TRUNCATE TABLE.
-- No backfill of historic enrollments and no actual deployment in this PR.
