-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_24_000001_uc023_fiscal_approval.sql
-- Canonical SHA256: 3ab11af5e2de2c9d21cf986b51f0d35b5898912b2cfbafa58dd1b3b1a2ed7fb0
-- Review group: 59_additive_sources

-- UC-023: immutable fiscal receiver approval per first manual F1 candidate.
-- VERSION ONLY: never apply without an expressly authorized DEV/TEST deployment,
-- schema/grants review, actor/fiscal acceptance and the joint UC002/023/047/058 tests.
-- Approval of a recipient DOES NOT prove that a bank transfer settled.
CREATE TABLE IF NOT EXISTS uc023_fiscal_approval (
    UUID_OPERATION CHAR(36) COLLATE utf8mb4_bin NOT NULL,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    IDPAG BIGINT UNSIGNED NOT NULL,
    RECEIPT_AMOUNT DECIMAL(12,2) NOT NULL,
    STATUS VARCHAR(16) COLLATE utf8mb4_bin NOT NULL,
    SNAPSHOT_JSON JSON NOT NULL,
    SNAPSHOT_HASH CHAR(64) COLLATE utf8mb4_bin NOT NULL,
    ACTOR_ID VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    ACTOR_ROLE VARCHAR(80) COLLATE utf8mb4_bin NOT NULL,
    APPROVAL_SOURCE VARCHAR(48) COLLATE utf8mb4_bin NOT NULL,
    REQUEST_ID VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    APPROVED_AT DATETIME(6) NOT NULL,
    PRIMARY KEY (UUID_OPERATION),
    UNIQUE KEY uq_uc023_fiscal_approval_request (REQUEST_ID),
    KEY ix_uc023_fiscal_approval_enrollment (ID_INSC, IDPAG),
    CONSTRAINT chk_uc023_fiscal_approval_identity CHECK (
        ID_INSC > 0 AND IDPAG > 0 AND RECEIPT_AMOUNT > 0
        AND STATUS IN ('APPROVED', 'REVOKED')
        AND APPROVAL_SOURCE = 'SIF_VERIFIED_INTRANET_FISCAL'
        AND CHAR_LENGTH(SNAPSHOT_HASH) = 64
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- The future authorized recorder may INSERT an approved version only after
-- reading the canonical server fiscal proposal, verifying current ACL/HMAC,
-- actor/role, explicit recipient confirmation, and an immutable matching
-- SIF audit event in the SAME transaction. No update/delete/read-by-browser.
-- The current fiscal issuance gate only READS/LOCKS an existing approval.
