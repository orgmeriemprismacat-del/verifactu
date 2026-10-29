-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_27_000095_uc090_commercial_authorities.sql
-- Canonical SHA256: cff14eed7fd3ce8bd202b4e51e5ae727fb1b7f73bd5dc8859ae63462bf4c2054
-- Review group: 59_additive_sources

-- UC-090 conservative commercial grant sources. PREPARATION ONLY. DO NOT APPLY.
-- Must follow 2026_10_27_000093_uc090_postpayment_request.sql.
-- No permissive seed data. Business rules and case grants require explicit,
-- independently authorized provisioning; SQL data are not proof of a right.
CREATE TABLE IF NOT EXISTS uc090_postpayment_reviewer_grant (
    REQUEST_ID CHAR(36) NOT NULL,
    ACTOR_ID VARCHAR(100) NOT NULL,
    ACTION_CODE VARCHAR(30) NOT NULL,
    GRANTED_BY VARCHAR(100) NOT NULL,
    EXPIRES_AT DATETIME NOT NULL,
    REVOKED_AT DATETIME NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (REQUEST_ID, ACTOR_ID, ACTION_CODE),
    KEY idx_uc090_review_expiry (EXPIRES_AT, REVOKED_AT),
    CONSTRAINT fk_uc090_review_request FOREIGN KEY (REQUEST_ID)
        REFERENCES uc090_postpayment_request(REQUEST_ID),
    CONSTRAINT chk_uc090_review_action CHECK
        (ACTION_CODE IN ('UC090_APPROVE_POSTPAY',
          'UC090_AUTHORIZE_PRICE','UC090_ATTACH_PROOF','UC090_REVIEW_PROOF',
          'UC090_AUTHORIZE_PAYER','UC090_SETTLE_CREDIT','UC090_SETTLE_REFUND'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS uc090_postpayment_rule_registry (
    DISCOUNT_TYPE SMALLINT UNSIGNED NOT NULL,
    RULE_REF VARCHAR(80) NOT NULL,
    RULE_VERSION VARCHAR(80) NOT NULL,
    VALID_FROM DATETIME NOT NULL,
    VALID_TO DATETIME NOT NULL,
    MAX_RETROACTIVE_DAYS SMALLINT UNSIGNED NOT NULL,
    ALLOWS_STACKING TINYINT UNSIGNED NOT NULL,
    APPROVED_BY VARCHAR(100) NOT NULL,
    APPROVED_AT DATETIME NOT NULL,
    STATUS VARCHAR(20) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (DISCOUNT_TYPE, RULE_REF, RULE_VERSION),
    KEY idx_uc090_rule_dates (DISCOUNT_TYPE, STATUS, VALID_FROM, VALID_TO),
    CONSTRAINT chk_uc090_rule_type CHECK (DISCOUNT_TYPE BETWEEN 1 AND 99),
    CONSTRAINT chk_uc090_rule_days CHECK (MAX_RETROACTIVE_DAYS BETWEEN 1 AND 3650),
    CONSTRAINT chk_uc090_rule_stacking CHECK (ALLOWS_STACKING IN (0,1)),
    CONSTRAINT chk_uc090_rule_dates CHECK (VALID_FROM <= VALID_TO),
    CONSTRAINT chk_uc090_rule_status CHECK (STATUS='APPROVED')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
