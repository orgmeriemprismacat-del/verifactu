-- UC-020c. Additive WEB-only schema, NOT run by this commit.
-- Prerequisites: verify DATABASE() is the intended web_dev/web_pre database;
-- approved backup and deployment window; inspect engines for descomptes,
-- preu and inscripcions. Do not write to SIF, original or legacy GESTIO.
-- Separate from UNIQUE/MEETING so existing snapshot constraints and old
-- legitimate promotions are neither rewritten nor reclassified.
-- PRECHECK REQUIRED before activation (not executed by this migration):
-- WEB session isolation must be REPEATABLE-READ; 'descomptes' must retain
-- idx_desc_price_window(ID_PREU,DATAI,DATAF) as versioned in the greenfield
-- WEB schema. Without that indexed locking range, UC-020c deliberately
-- fails closed before IDPAG rather than risking a catalogue phantom.
CREATE TABLE IF NOT EXISTS course_enrollment_temporal_snapshot (
  ID_INSC INT NOT NULL,
  IDPAG BIGINT UNSIGNED NOT NULL,
  ID_PREU INT NOT NULL,
  TIPUS INT NOT NULL,
  DESCOMPTE_ID INT NOT NULL,
  CURS_SCOPE VARCHAR(100) NOT NULL,
  MES_SCOPE VARCHAR(32) NOT NULL,
  -- The actual course/edition/hours at enrollment time, NOT later curs rows.
  ENROLLMENT_COURSE_CODE VARCHAR(10) NOT NULL,
  ENROLLMENT_HOURS VARCHAR(32) NOT NULL,
  ENROLLMENT_EDITION VARCHAR(16) NOT NULL,
  RULE_VALID_FROM_EPOCH BIGINT UNSIGNED NOT NULL,
  RULE_VALID_TO_EPOCH BIGINT UNSIGNED DEFAULT NULL,
  RULE_EVALUATED_AT_EPOCH BIGINT UNSIGNED NOT NULL,
  PERCENTATGE INT NOT NULL,
  BASE_AMOUNT DECIMAL(12,2) NOT NULL,
  DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  NET_AMOUNT DECIMAL(12,2) NOT NULL,
  RULE_FINGERPRINT CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CREATED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ID_INSC),
  KEY idx_course_temporal_idpag (IDPAG),
  CONSTRAINT chk_course_temporal_type CHECK (TIPUS BETWEEN 11 AND 99),
  CONSTRAINT chk_course_temporal_percent CHECK (PERCENTATGE BETWEEN 1 AND 99),
  CONSTRAINT chk_course_temporal_money CHECK (
      BASE_AMOUNT > 0 AND DISCOUNT_AMOUNT > 0 AND NET_AMOUNT > 0
      AND NET_AMOUNT = BASE_AMOUNT - DISCOUNT_AMOUNT
  ),
  CONSTRAINT chk_course_temporal_window CHECK (
      RULE_VALID_TO_EPOCH IS NULL OR RULE_VALID_TO_EPOCH >= RULE_VALID_FROM_EPOCH
  ),
  CONSTRAINT chk_course_temporal_evaluation CHECK (
      RULE_EVALUATED_AT_EPOCH >= RULE_VALID_FROM_EPOCH AND
      (RULE_VALID_TO_EPOCH IS NULL OR
       RULE_EVALUATED_AT_EPOCH <= RULE_VALID_TO_EPOCH)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Post-migration, READ ONLY. No activation is implied:
SELECT DATABASE() AS inspected_web_database;
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
AND TABLE_NAME IN ('preu', 'descomptes', 'inscripcions',
                   'course_enrollment_temporal_snapshot');
