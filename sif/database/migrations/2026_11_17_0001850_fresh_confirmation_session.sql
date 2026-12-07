-- DEV-only optional one-time enrollment -> confirmation browser handoff.
-- Never store the signed ticket or browser proof; only its SHA-256 digest.
-- Execute only after reviewing existing migrations in sif_dev.
CREATE TABLE IF NOT EXISTS payment_confirmation_session_redeem (
    TOKEN_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    SOURCE_TYPE VARCHAR(8) CHARACTER SET ascii NOT NULL,
    IDPAG BIGINT UNSIGNED NOT NULL,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    ISSUED_AT DATETIME NOT NULL,
    EXPIRES_AT DATETIME NOT NULL,
    REDEEMED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (TOKEN_SHA256),
    KEY idx_fresh_confirmation_scope (SOURCE_TYPE, IDPAG, REDEEMED_AT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
