-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_26_000092_uc090_canonical_outcome.sql
-- Canonical SHA256: a2429fa96394ceca66ecc3de5292b085e2c3eba7b57c846e8ee767780015c64f
-- Review group: 59_additive_sources

-- UC-090: additive preparation, not executed. DO NOT APPLY without approval.
-- Terminal evidence of a canonical financial effect that has ALREADY happened.
-- No bank transfer, credit creation, invoice change or notification is caused
-- by this table. The source choice remains immutable and retains its status;
-- a separate terminal row denotes confirmed execution, never a new mandate.
-- Requires 2026_10_24_000090_uc090_late_discount_customer_choice.sql.
CREATE TABLE IF NOT EXISTS uc090_canonical_outcome (
    CASE_ID VARCHAR(100) NOT NULL PRIMARY KEY,
    SETTLEMENT_REQUEST_ID VARCHAR(120) NOT NULL,
    CHOICE_REQUEST_ID VARCHAR(120) NOT NULL,
    CHOICE_PAYLOAD_HASH CHAR(64) NOT NULL,
    SOURCE_FINGERPRINT CHAR(64) NOT NULL,
    PAYER_PARTY_KEY VARCHAR(100) NOT NULL,
    CHOICE_OPTION VARCHAR(30) NOT NULL,
    AMOUNT_CENTS BIGINT UNSIGNED NOT NULL,
    CERTIFICATE_HASH CHAR(64) NOT NULL,
    CERTIFICATE_JSON LONGTEXT NOT NULL,
    STATUS VARCHAR(40) NOT NULL DEFAULT 'CANONICAL_EFFECTS_RECORDED',
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_uc090_canonical_request (SETTLEMENT_REQUEST_ID),
    KEY idx_uc090_canonical_choice_request (CHOICE_REQUEST_ID),
    CONSTRAINT fk_uc090_canonical_choice FOREIGN KEY (CASE_ID)
        REFERENCES uc090_late_discount_choice(CASE_ID),
    CONSTRAINT chk_uc090_canonical_option CHECK
        (CHOICE_OPTION IN ('REFUND','CREDIT_BALANCE')),
    CONSTRAINT chk_uc090_canonical_amount CHECK (AMOUNT_CENTS > 0),
    CONSTRAINT chk_uc090_canonical_state CHECK
        (STATUS = 'CANONICAL_EFFECTS_RECORDED'),
    CONSTRAINT chk_uc090_canonical_json CHECK
        (JSON_VALID(CERTIFICATE_JSON)),
    CONSTRAINT chk_uc090_canonical_bytes CHECK
        (OCTET_LENGTH(CERTIFICATE_JSON) <= 262144)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
