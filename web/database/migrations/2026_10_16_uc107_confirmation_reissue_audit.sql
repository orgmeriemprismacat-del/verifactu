-- UC-107: V2 confirmation reissue by an authenticated secretary.
-- ADDITIVE / PREPARED ONLY. DO NOT APPLY IN THIS AUDIT.
-- WEB schema of the selected environment, no USE, no fiscal tables.
-- Never store the bearer token, DNI, email, name or master key.
CREATE TABLE IF NOT EXISTS uc107_confirmation_reissue_audit (
  AUDIT_ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ENROLLMENT_ID BIGINT UNSIGNED NOT NULL,
  ACTOR_ID VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  VERIFICATION_REF VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  TOKEN_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CREATED_AT DATETIME(6) NOT NULL,
  PRIMARY KEY (AUDIT_ID),
  KEY uc107_reissue_enrollment_time (ENROLLMENT_ID, CREATED_AT),
  KEY uc107_reissue_actor_time (ACTOR_ID, CREATED_AT),
  CONSTRAINT chk_uc107_reissue_enrollment CHECK (ENROLLMENT_ID > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
