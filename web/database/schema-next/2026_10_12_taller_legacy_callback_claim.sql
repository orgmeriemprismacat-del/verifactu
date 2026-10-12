-- CANDIDATE ONLY: apply in a disposable WEB DEV/TEST database before enabling
-- any sandbox V1 callback. NEVER run in PROD; migration execution NOT authorized.
-- A single DS_ORDER may enter the legacy side effects once only.
-- This table is an incident/claim record, NOT the SIF accounting ledger.
CREATE TABLE IF NOT EXISTS taller_legacy_callback_claim (
    DS_ORDER VARCHAR(12) NOT NULL,
    IDPAG BIGINT UNSIGNED NOT NULL,
    AMOUNT_CENTS BIGINT UNSIGNED NOT NULL,
    PARAMETERS_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    STATUS VARCHAR(40) NOT NULL DEFAULT 'CLAIMED_REVIEW_IF_INTERRUPTED',
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (DS_ORDER),
    KEY idx_taller_callback_claim_idpag (IDPAG, CREATED_AT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
