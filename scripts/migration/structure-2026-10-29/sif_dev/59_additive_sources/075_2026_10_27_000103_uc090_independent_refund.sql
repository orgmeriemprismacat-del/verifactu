-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_27_000103_uc090_independent_refund.sql
-- Canonical SHA256: 6c9f1d773255518713d41f3b392089a5e6baf3b84e1d2b3094c3d14019daa8b4
-- Review group: 59_additive_sources

-- UC090: independent refund-bank confirmation. PREPARED ONLY; do not
-- apply without schema review and separate bank collector/SELECT-ONLY grants.
-- The web, Secretariat and fiscal application CANNOT mint a bank ACK.
-- Signature: Ed25519 over "UC090\0EXTERNAL_REFUND\0" + canonical EVIDENCE_JSON.
CREATE TABLE IF NOT EXISTS uc090_refund_attested_confirmation (
    EVIDENCE_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    CASE_ID VARCHAR(100) NOT NULL,
    SETTLEMENT_REQUEST_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    EXTERNAL_REFERENCE VARCHAR(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    ENVIRONMENT VARCHAR(20) NOT NULL,
    KEY_ID VARCHAR(40) NOT NULL,
    STATUS VARCHAR(20) NOT NULL,
    EVIDENCE_JSON LONGTEXT NOT NULL,
    EVIDENCE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    EXTERNAL_SIGNATURE CHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    BANK_RECEIPT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PAYER_ACCOUNT_PROOF_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    IMPORTED_BY VARCHAR(120) NOT NULL,
    IMPORTED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (EVIDENCE_ID),
    UNIQUE KEY uq_uc090_refund_case (CASE_ID),
    UNIQUE KEY uq_uc090_refund_bank_reference (EXTERNAL_REFERENCE),
    UNIQUE KEY uq_uc090_refund_request (SETTLEMENT_REQUEST_ID),
    CONSTRAINT fk_uc090_refund_choice FOREIGN KEY (CASE_ID)
        REFERENCES uc090_late_discount_choice(CASE_ID),
    CONSTRAINT chk_uc090_refund_confirmed CHECK (
        ENVIRONMENT = 'development'
        AND STATUS = 'CONFIRMED'
        AND JSON_VALID(EVIDENCE_JSON)
        AND OCTET_LENGTH(EVIDENCE_JSON) <= 8192
        AND CHAR_LENGTH(EVIDENCE_HASH) = 64
        AND CHAR_LENGTH(EXTERNAL_SIGNATURE) = 128
        AND CHAR_LENGTH(BANK_RECEIPT_SHA256) = 64
        AND CHAR_LENGTH(PAYER_ACCOUNT_PROOF_SHA256) = 64
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Principle of least privilege: the independent evidence-importer MySQL user
-- may SELECT+INSERT here, no UPDATE/DELETE; PAY runtime may SELECT only.
-- Neither user may possess the external Ed25519 private signing key.
-- The signer independently verifies actual bank funds leaving the original
-- payer account, stores evidence privately, and signs exactly one immutable
-- settlement record. No seed rows, auto-import, bank transfer or deployment.
