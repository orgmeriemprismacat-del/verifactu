-- UC029 DEV-only browser-bound one-time code.
-- The Moodle assertion is authenticated and encrypted server-side; no NIF or
-- plaintext account identifier is stored. Do NOT seed or deploy to PROD.
CREATE TABLE IF NOT EXISTS uc029_browser_credit_ticket (
    TICKET_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    STATE_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    COURSE_CODE VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    CLAIM_SEALED TEXT NOT NULL,
    EXPIRES_EPOCH BIGINT UNSIGNED NOT NULL,
    CONSUMED_AT DATETIME(6) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (TICKET_SHA256),
    KEY idx_uc029_browser_ticket_expires (EXPIRES_EPOCH),
    CONSTRAINT chk_uc029_browser_ticket_exp CHECK (EXPIRES_EPOCH>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
