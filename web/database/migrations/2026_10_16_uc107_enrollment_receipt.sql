-- UC-107. ADDITIVE ONLY. Prepared, NOT executed by the audit.
-- Apply to the selected WEB schema through the approved migration process.
-- No USE, no legacy/fiscal data changes, no automatic expiry of enrollment.
CREATE TABLE IF NOT EXISTS uc107_enrollment_receipt (
  REQUEST_HASH char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ACADEMIC_KEY varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PAYLOAD_HASH char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CHANNEL varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  STATUS varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  IDPAG bigint unsigned DEFAULT NULL,
  ID_INSC bigint unsigned DEFAULT NULL,
  RETURN_TOKEN text CHARACTER SET ascii COLLATE ascii_bin,
  RESOLUTION_JSON json DEFAULT NULL,
  CREATED_AT datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UPDATED_AT datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (REQUEST_HASH),
  KEY uc107_academic_status (ACADEMIC_KEY, STATUS),
  KEY uc107_idpag (IDPAG),
  CONSTRAINT uc107_attempt_status CHECK (STATUS IN ('STARTED','ID_RESERVED','COMMITTED','RECONCILED_ABORTED'))
) ENGINE=InnoDB;
