-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_23_000002_uc023_human_bank_review.sql
-- Canonical SHA256: f01ddc33e2084a11dd40c09403d72ab52c8d725f314812eceef231b39dc60e86
-- Review group: 59_additive_sources

-- UC-023 / Passar pagaments: only the immutable operator check record.
-- DO NOT APPLY until a separate deployment authorization and MySQL8 review.
-- The record is not independently bank-signed and cannot unlock #929 issuer.
CREATE TABLE IF NOT EXISTS manual_bank_human_review (
    UUID_REVIEW CHAR(36) COLLATE utf8mb4_bin NOT NULL,
    REVIEW_KEY VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
    COMMAND_ID CHAR(36) COLLATE utf8mb4_bin NOT NULL,
    BANK_NAME VARCHAR(10) COLLATE utf8mb4_bin NOT NULL,
    BANK_ACCOUNT_CODE VARCHAR(40) COLLATE utf8mb4_bin NULL,
    BANK_REFERENCE VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    AMOUNT DECIMAL(12,2) NOT NULL,
    MOVEMENT_DATE DATE NOT NULL,
    UUID_OPERATION CHAR(36) COLLATE utf8mb4_bin NOT NULL,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    IDPAG BIGINT UNSIGNED NOT NULL,
    ACTOR_ID VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    ACTOR_ROLE VARCHAR(80) COLLATE utf8mb4_bin NOT NULL,
    REVIEW_KIND VARCHAR(40) COLLATE utf8mb4_bin NOT NULL,
    DOCUMENT_SHA256 CHAR(64) COLLATE utf8mb4_bin NULL,
    FACTS_SHA256 CHAR(64) COLLATE utf8mb4_bin NOT NULL,
    FACTS_JSON JSON NOT NULL,
    REVIEWED_AT DATETIME(6) NOT NULL,
    PRIMARY KEY (UUID_REVIEW),
    UNIQUE KEY uq_uc023_human_review_receipt (REVIEW_KEY),
    UNIQUE KEY uq_uc023_human_review_command (COMMAND_ID),
    KEY ix_uc023_human_review_enrollment (ID_INSC, IDPAG),
    CONSTRAINT chk_uc023_human_review_source CHECK (
        BANK_NAME IN ('BBVA','CAIXA')
        AND REVIEW_KIND = 'OPERATOR_BANK_VIEWED'
        AND AMOUNT > 0 AND ID_INSC > 0 AND IDPAG > 0
        AND CHAR_LENGTH(BANK_REFERENCE) > 0
        AND CHAR_LENGTH(FACTS_SHA256) = 64
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Provision a restricted SIF role: INSERT and SELECT only on this table,
-- no UPDATE/DELETE. Keep bank documents in private custody, not FACTS_JSON.
-- A human verification is NOT an external bank signature or automatic
-- authorization to mint an F1; the #929 independently signed reader remains
-- fail closed until the business-controlled evidence bridge is approved.
