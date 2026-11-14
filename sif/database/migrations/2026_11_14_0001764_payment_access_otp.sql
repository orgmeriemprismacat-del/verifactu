-- UC-1764: access verification to course payment. ADDITIVE, DEV ONLY until E2E.
-- SIF (`sif_dev`). No WEB/INTRANET schema changes are required: WEB stays academic
-- source; Intranet writes through the authenticated SIF internal API.
-- Do NOT apply this migration in PRE/PROD before review of PHP checkout guards.
CREATE TABLE IF NOT EXISTS payment_access_contact (
    UUID_AUTHORIZATION CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    SOURCE_TYPE VARCHAR(12) NOT NULL,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    IDPAG BIGINT UNSIGNED NOT NULL,
    PAYER_NAME VARCHAR(150) NOT NULL,
    PAYER_EMAIL VARCHAR(254) NOT NULL,
    EMAIL_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    AUTHORIZED_BY VARCHAR(120) NOT NULL,
    CHANGE_REASON VARCHAR(255) NOT NULL,
    STATUS VARCHAR(12) NOT NULL DEFAULT 'ACTIVE',
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    REVOKED_AT DATETIME(6) NULL,
    REVOKED_BY VARCHAR(120) NULL,
    ACTIVE_ID_INSC BIGINT UNSIGNED GENERATED ALWAYS AS
        (CASE WHEN STATUS = 'ACTIVE' THEN ID_INSC ELSE NULL END) STORED,
    UNIQUE KEY uq_payment_access_active_source (SOURCE_TYPE, ACTIVE_ID_INSC),
    KEY idx_payment_access_history (SOURCE_TYPE, ID_INSC, CREATED_AT),
    KEY idx_payment_access_order (IDPAG, STATUS),
    CONSTRAINT chk_payment_access_contact_source CHECK (SOURCE_TYPE IN ('CURS')),
    CONSTRAINT chk_payment_access_contact_status CHECK (STATUS IN ('ACTIVE', 'REVOKED')),
    CONSTRAINT chk_payment_access_contact_ids CHECK (ID_INSC > 0 AND IDPAG > 0),
    CONSTRAINT chk_payment_access_contact_revocation CHECK
        ((STATUS = 'ACTIVE' AND REVOKED_AT IS NULL AND REVOKED_BY IS NULL)
         OR (STATUS = 'REVOKED' AND REVOKED_AT IS NOT NULL AND REVOKED_BY IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The exact mail destination is an immutable snapshot, not a reference to the
-- currently editable academic/secretary contact. Restrict SQL SELECT grants.
-- OTP itself is NEVER persisted in plaintext; OTP_HASH is a keyed HMAC.
CREATE TABLE IF NOT EXISTS payment_access_challenge (
    UUID_CHALLENGE CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    SOURCE_TYPE VARCHAR(12) NOT NULL,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    IDPAG BIGINT UNSIGNED NOT NULL,
    UUID_AUTHORIZATION CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    RECIPIENT_NAME VARCHAR(150) NOT NULL,
    RECIPIENT_EMAIL_SNAPSHOT VARCHAR(254) NOT NULL,
    RECIPIENT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    SESSION_BINDING_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    OTP_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    STATUS VARCHAR(24) NOT NULL DEFAULT 'PREPARING',
    FAILED_ATTEMPTS TINYINT UNSIGNED NOT NULL DEFAULT 0,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    EXPIRES_AT DATETIME(6) NOT NULL,
    SMTP_ATTEMPTED_AT DATETIME(6) NULL,
    SMTP_DESTINATION_EMAIL VARCHAR(254) NULL,
    SMTP_ACCEPTED_AT DATETIME(6) NULL,
    PROVIDER_REF VARCHAR(120) NULL,
    ERROR_CODE VARCHAR(60) NULL,
    VERIFIED_AT DATETIME(6) NULL,
    INVALIDATED_AT DATETIME(6) NULL,
    KEY idx_payment_challenge_scope_time (SOURCE_TYPE, ID_INSC, CREATED_AT),
    KEY idx_payment_challenge_session (SESSION_BINDING_HASH, CREATED_AT),
    KEY idx_payment_challenge_status (STATUS, EXPIRES_AT),
    CONSTRAINT fk_payment_challenge_contact FOREIGN KEY (UUID_AUTHORIZATION)
        REFERENCES payment_access_contact (UUID_AUTHORIZATION),
    CONSTRAINT chk_payment_challenge_source CHECK (SOURCE_TYPE IN ('CURS')),
    CONSTRAINT chk_payment_challenge_status CHECK
        (STATUS IN ('PREPARING','SENDING','SENT','FAILED','UNCERTAIN','VERIFIED','INVALIDATED')),
    CONSTRAINT chk_payment_challenge_attempts CHECK (FAILED_ATTEMPTS <= 5),
    CONSTRAINT chk_payment_challenge_expiry CHECK (EXPIRES_AT > CREATED_AT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Audit is append-only. These records contain no OTP, fiscal address or
-- other sensitive message content. Mail recipients remain in the restricted
-- challenge/contact tables above, not public application logs.
CREATE TABLE IF NOT EXISTS payment_access_audit (
    ID BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    EVENT_CODE VARCHAR(48) NOT NULL,
    SOURCE_TYPE VARCHAR(12) NOT NULL,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    IDPAG BIGINT UNSIGNED NOT NULL,
    UUID_AUTHORIZATION CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    UUID_CHALLENGE CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ACTOR_TYPE VARCHAR(16) NOT NULL,
    ACTOR_ID VARCHAR(120) NULL,
    RECIPIENT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_payment_access_audit_scope (SOURCE_TYPE, ID_INSC, ID),
    KEY idx_payment_access_audit_challenge (UUID_CHALLENGE, ID),
    CONSTRAINT chk_payment_access_audit_source CHECK (SOURCE_TYPE IN ('CURS'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
