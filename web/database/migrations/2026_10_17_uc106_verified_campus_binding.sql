-- HISTORICAL / SUPERSEDED by DEC-UC106-USUARI-AUTOMATIC-2026-10-18-01.
-- DO NOT APPLY for UC106: authenticated Moodle.username maps automatically
-- to WEB.inscripcions.USUARI; no manual VERIFIED binding table is required.
-- Retained unchanged below for provenance only. Never migrate/backfill by DNI.
-- UC-106: explicit enrollment-specific, manually verified Moodle binding.
-- STAGED ONLY. NEVER run automatically or populate by DNI/username/email guess.
-- Execute against the authorized WEB schema *after* physical schema preflight.
-- Existing legacy inscripcions may be MyISAM: do not invent a foreign key.
CREATE TABLE uc106_campus_enrollment_binding (
  ENROLLMENT_ID BIGINT UNSIGNED NOT NULL,
  IDPAG_SNAPSHOT BIGINT UNSIGNED NOT NULL,
  WEB_OWNER_SNAPSHOT VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  MOODLE_ORIGIN VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  MOODLE_USER_ID BIGINT UNSIGNED NOT NULL,
  STATUS ENUM('PENDING','VERIFIED','REVOKED') NOT NULL DEFAULT 'PENDING',
  VERIFICATION_REF_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  VERIFIED_BY VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  VERIFIED_AT DATETIME(6) DEFAULT NULL,
  REVOKED_AT DATETIME(6) DEFAULT NULL,
  CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (ENROLLMENT_ID),
  INDEX ix_uc106_verified_principal (MOODLE_ORIGIN, MOODLE_USER_ID, STATUS),
  CONSTRAINT ck_uc106_binding_verified CHECK (
    STATUS <> 'VERIFIED' OR (
      VERIFICATION_REF_SHA256 IS NOT NULL
      AND VERIFIED_BY IS NOT NULL AND VERIFIED_BY <> ''
      AND VERIFICATION_REF_SHA256 REGEXP '^[a-f0-9]{64}$'
      AND VERIFIED_AT IS NOT NULL
      AND REVOKED_AT IS NULL
    )
  ),
  CONSTRAINT ck_uc106_binding_revoked CHECK (
    STATUS <> 'REVOKED' OR REVOKED_AT IS NOT NULL
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
