-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_27_000098_uc090_price_authority.sql
-- Canonical SHA256: f08e76f4cdb173568facd7c2947f523a15362dd8b0e24e0ca533af30dca1faac
-- Review group: 59_additive_sources

-- UC-090: explicit signed, human-authorized price source for a paid F1.
-- PREPARED ONLY: DO NOT APPLY automatically. No rule/role/price seeds.
-- Depends on 000093 request and 000095 rule/case-grant tables.
-- Amount is an approved commercial price, NOT a fiscal correction, refund,
-- credit, customer consent, or proof of source-bank ownership.
CREATE TABLE IF NOT EXISTS uc090_postpayment_price_authority (
    REQUEST_ID CHAR(36) NOT NULL PRIMARY KEY,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    UUID_PAYMENT CHAR(36) NOT NULL,
    INTAKE_SOURCE_HASH CHAR(64) NOT NULL,
    DISCOUNT_TYPE SMALLINT UNSIGNED NOT NULL,
    RULE_REF VARCHAR(80) NOT NULL,
    RULE_VERSION VARCHAR(80) NOT NULL,
    ORIGINAL_QUOTE_HASH CHAR(64) NOT NULL,
    BEFORE_NET_CENTS BIGINT UNSIGNED NOT NULL,
    AFTER_NET_CENTS BIGINT UNSIGNED NOT NULL,
    APPROVED_BY VARCHAR(100) NOT NULL,
    APPROVED_AT DATETIME NOT NULL,
    STATUS VARCHAR(20) NOT NULL DEFAULT 'AUTHORIZED',
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_uc090_price_authority_enrollment (ID_INSC, REQUEST_ID),
    CONSTRAINT fk_uc090_price_auth_request FOREIGN KEY (REQUEST_ID)
        REFERENCES uc090_postpayment_request(REQUEST_ID),
    CONSTRAINT fk_uc090_price_auth_rule FOREIGN KEY
        (DISCOUNT_TYPE,RULE_REF,RULE_VERSION)
        REFERENCES uc090_postpayment_rule_registry(DISCOUNT_TYPE,RULE_REF,RULE_VERSION),
    CONSTRAINT chk_uc090_price_auth_value CHECK
        (BEFORE_NET_CENTS BETWEEN 1 AND 999999999999
         AND AFTER_NET_CENTS < BEFORE_NET_CENTS),
    CONSTRAINT chk_uc090_price_auth_type CHECK (DISCOUNT_TYPE BETWEEN 1 AND 99),
    CONSTRAINT chk_uc090_price_auth_state CHECK (STATUS='AUTHORIZED')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
