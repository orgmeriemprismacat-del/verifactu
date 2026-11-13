-- UC-029: one-time server identity assertion replay protection, WEB-DEV only.
-- Apply through reviewed WEB migration workflow; do not run on production.
-- No NIF, personal identifiers, credit UUID or balance data in WEB journal.
CREATE TABLE IF NOT EXISTS uc029_credit_identity_nonce (
    NONCE_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    EXPIRES_AT DATETIME NOT NULL,
    CLAIMED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (NONCE_SHA256),
    KEY idx_uc029_nonce_expiry (EXPIRES_AT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
