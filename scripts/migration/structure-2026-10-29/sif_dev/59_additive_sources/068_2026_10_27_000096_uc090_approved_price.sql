-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_27_000096_uc090_approved_price.sql
-- Canonical SHA256: 4fc5c6d348834160da4ea855a8cfe67f66220e7b06e3970ce76444340e8ecfad
-- Review group: 59_additive_sources

-- UC090 additive SQL, PREPARED ONLY. NEVER apply automatically.
-- Exact per-case commercial price APPROVED by a separately authorized
-- pricing owner. A rule alone does not determine a particular invoice price.
-- No default row, discount, rate, reviewer, fiscal type or payer.
-- Apply only after 2026_10_27_000093_uc090_postpayment_request.sql
-- and 2026_10_27_000095_uc090_commercial_authorities.sql.
CREATE TABLE IF NOT EXISTS uc090_postpayment_approved_price (
    REQUEST_ID CHAR(36) NOT NULL PRIMARY KEY,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    UUID_PAYMENT CHAR(36) NOT NULL,
    INTAKE_SOURCE_HASH CHAR(64) NOT NULL,
    DISCOUNT_TYPE SMALLINT UNSIGNED NOT NULL,
    RULE_REF VARCHAR(80) NOT NULL,
    RULE_VERSION VARCHAR(80) NOT NULL,
    ORIGINAL_QUOTE_HASH CHAR(64) NOT NULL,
    BEFORE_NET_CENTS BIGINT UNSIGNED NOT NULL,
    REDUCTION_CENTS BIGINT UNSIGNED NOT NULL,
    AFTER_NET_CENTS BIGINT UNSIGNED NOT NULL,
    APPROVED_BY VARCHAR(100) NOT NULL,
    APPROVED_AT DATETIME NOT NULL,
    CURRENCY CHAR(3) NOT NULL DEFAULT 'EUR',
    STATUS VARCHAR(20) NOT NULL DEFAULT 'APPROVED',
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_uc090_approved_price_enrollment (ID_INSC, REQUEST_ID),
    CONSTRAINT fk_uc090_approved_price_request FOREIGN KEY (REQUEST_ID)
        REFERENCES uc090_postpayment_request(REQUEST_ID),
    CONSTRAINT fk_uc090_approved_price_rule FOREIGN KEY
        (DISCOUNT_TYPE, RULE_REF, RULE_VERSION)
        REFERENCES uc090_postpayment_rule_registry(DISCOUNT_TYPE, RULE_REF, RULE_VERSION),
    CONSTRAINT chk_uc090_price_origin CHECK
        (BEFORE_NET_CENTS BETWEEN 1 AND 999999999999),
    CONSTRAINT chk_uc090_price_amounts CHECK
        (REDUCTION_CENTS > 0 AND REDUCTION_CENTS <= BEFORE_NET_CENTS
            AND BEFORE_NET_CENTS = REDUCTION_CENTS + AFTER_NET_CENTS),
    CONSTRAINT chk_uc090_price_currency CHECK (CURRENCY = 'EUR'),
    CONSTRAINT chk_uc090_price_state CHECK (STATUS = 'APPROVED'),
    CONSTRAINT chk_uc090_price_type CHECK (DISCOUNT_TYPE BETWEEN 1 AND 99)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
