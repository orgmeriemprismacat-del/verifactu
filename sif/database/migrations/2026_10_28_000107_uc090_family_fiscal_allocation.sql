-- UC090 family allocation: additive, PREPARED ONLY / DO NOT AUTO-DEPLOY.
-- One independently human-approved, immutable split of one commercial
-- reduction among every original invoice line and any unbilled contract.
-- The per-invoice UC074 decision and UC005 fiscal emission are separate.
CREATE TABLE IF NOT EXISTS uc090_family_fiscal_allocation (
    REQUEST_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    APPROVAL_ID VARCHAR(100) NOT NULL,
    ID_INSC INT UNSIGNED NOT NULL,
    INTAKE_SOURCE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    FAMILY_QUOTE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    GRANT_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PLAN_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PLAN_JSON LONGTEXT NOT NULL,
    APPROVED_BY VARCHAR(100) NOT NULL,
    STATUS VARCHAR(40) NOT NULL DEFAULT 'ALLOCATED_FISCAL_REVIEW',
    RECORDED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (REQUEST_ID),
    UNIQUE KEY uq_uc090_family_allocation_grant (APPROVAL_ID),
    CONSTRAINT chk_uc090_family_allocation CHECK (
        ID_INSC > 0 AND STATUS = 'ALLOCATED_FISCAL_REVIEW'
        AND JSON_VALID(PLAN_JSON) AND OCTET_LENGTH(PLAN_JSON) <= 1048576
        AND CHAR_LENGTH(PLAN_HASH) = 64
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Applied AFTER 000105. Never inherit commercial price permission as
-- UC005 fiscal authorisation or as a right to create a payer credit.
ALTER TABLE uc090_postpayment_reviewer_grant
    DROP CHECK chk_uc090_review_action,
    ADD CONSTRAINT chk_uc090_review_action CHECK (ACTION_CODE IN (
        'UC090_APPROVE_POSTPAY','UC090_AUTHORIZE_PRICE',
        'UC090_ATTACH_PROOF','UC090_REVIEW_PROOF',
        'UC090_AUTHORIZE_PAYER','UC090_SETTLE_CREDIT','UC090_SETTLE_REFUND',
        'UC090_RECONCILE_NOTIFICATION',
        'UC090_AUTHORIZE_FAMILY_FISCAL','UC090_EXECUTE_FAMILY_FISCAL',
        'UC090_SETTLE_FAMILY_PAYER'
    ));
-- No grants, private data, bank evidence, timestamps or bootstrap rows
-- are inserted. Different actors can be granted individual actions.
