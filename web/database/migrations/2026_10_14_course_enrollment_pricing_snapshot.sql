-- UC-014: additive WEB-side commercial price snapshot for new promotional enrollments.
-- Preconditions: backup; check DB name/env; review InnoDB conversion of existing
-- inscripcions/promocions before enabling one-use codes. NO historic backfill.
CREATE TABLE IF NOT EXISTS course_enrollment_pricing_snapshot (
  ID_INSC INT NOT NULL,
  IDPAG BIGINT UNSIGNED NOT NULL,
  BASE_AMOUNT DECIMAL(12,2) NOT NULL,
  DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  NET_AMOUNT DECIMAL(12,2) NOT NULL,
  DISCOUNT_KIND VARCHAR(20) NOT NULL,
  DISCOUNT_CODE VARCHAR(25) NOT NULL,
  DISCOUNT_MODE VARCHAR(16) NOT NULL,
  DISCOUNT_PCT INT DEFAULT NULL,
  PROMOTION_REF_ID INT DEFAULT NULL,
  CREATED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ID_INSC),
  KEY idx_course_pricing_idpag (IDPAG),
  CONSTRAINT chk_course_pricing_exact_net
    CHECK (BASE_AMOUNT >= DISCOUNT_AMOUNT AND DISCOUNT_AMOUNT >= 0
      AND NET_AMOUNT = BASE_AMOUNT - DISCOUNT_AMOUNT),
  CONSTRAINT chk_course_pricing_kind
    CHECK (DISCOUNT_KIND IN ('UNIQUE', 'MEETING')),
  CONSTRAINT chk_course_pricing_mode
    CHECK (DISCOUNT_MODE IN ('PERCENT', 'AMOUNT', 'FIXED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Read-only post-migration checks. Unlike querying information_schema directly,
-- SHOW TABLE STATUS works with the existing privileges for the WEB database.
-- Verify the Engine column is InnoDB for all three tables before enabling one-use codes.
SHOW TABLE STATUS WHERE Name IN (
  'inscripcions',
  'promocions',
  'course_enrollment_pricing_snapshot'
);
