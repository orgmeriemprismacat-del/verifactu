-- UC-029 / issue #1494: SIF-only verified Moodle-account -> credit-holder binding.
-- NO initial population. Each link needs independent authorized evidence,
-- and revocation must be possible before enabling any real WEB balance read.
-- This mapping is never created from a public NIF, email or Moodle.username.
-- Review in sif_dev; never apply automatically to PRE/PROD.
CREATE TABLE IF NOT EXISTS credit_holder_identity_binding (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ENVIRONMENT VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    MOODLE_ORIGIN VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    MOODLE_USER_ID VARCHAR(18) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    MOODLE_USERNAME_MAC CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    HOLDER_NIF_CIF VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    VERIFICATION_REF VARCHAR(120) NOT NULL,
    VERIFIED_AT DATETIME(6) NOT NULL,
    REVOKED_AT DATETIME(6) NULL,
    STATE ENUM('VERIFIED','REVOKED') NOT NULL DEFAULT 'REVOKED',
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (ID),
    UNIQUE KEY uq_uc029_moodle_account (ENVIRONMENT, MOODLE_ORIGIN, MOODLE_USER_ID),
    KEY ix_uc029_holder_private (HOLDER_NIF_CIF),
    CONSTRAINT chk_uc029_verified_proof
       CHECK (STATE <> 'VERIFIED' OR (REVOKED_AT IS NULL AND VERIFICATION_REF <> ''))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
