-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_23_000001_uc023_independent_attested_receipt.sql
-- Canonical SHA256: 2debf5da91f55b1286646effd7372692bbb4bc4a636f0b689eb3b10c3f3de8a5
-- Review group: 59_additive_sources

-- UC-023 first MANUAL F1: durable evidence from an INDEPENDENT signer.
-- Schema only; MUST NOT be applied or exposed without explicit authorization.
-- A user-entered receipt, browser form, invoice or claim is NOT bank evidence.
CREATE TABLE IF NOT EXISTS manual_first_fraction_attested_receipt (
    EVIDENCE_ID CHAR(36) COLLATE utf8mb4_bin NOT NULL,
    VERSION VARCHAR(40) COLLATE utf8mb4_bin NOT NULL,
    KEY_ID VARCHAR(40) COLLATE utf8mb4_bin NOT NULL,
    ENVIRONMENT VARCHAR(20) COLLATE utf8mb4_bin NOT NULL,
    STATUS VARCHAR(20) COLLATE utf8mb4_bin NOT NULL,
    PROVENANCE VARCHAR(40) COLLATE utf8mb4_bin NOT NULL,
    UUID_OPERATION CHAR(36) COLLATE utf8mb4_bin NOT NULL,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    IDPAG BIGINT UNSIGNED NOT NULL,
    RECEIPT_REFERENCE VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    METHOD VARCHAR(20) COLLATE utf8mb4_bin NOT NULL,
    SOURCE_CHANNEL VARCHAR(20) COLLATE utf8mb4_bin NOT NULL,
    AMOUNT DECIMAL(12,2) NOT NULL,
    MOVEMENT_DATE VARCHAR(19) COLLATE utf8mb4_bin NOT NULL,
    BANK_NAME VARCHAR(120) COLLATE utf8mb4_bin NULL,
    EVIDENCE_SHA256 CHAR(64) COLLATE utf8mb4_bin NOT NULL,
    VERIFIED_BY VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    VERIFIED_AT VARCHAR(19) COLLATE utf8mb4_bin NOT NULL,
    ATTESTATION_MAC CHAR(64) COLLATE utf8mb4_bin NOT NULL,
    EXTERNAL_SIGNATURE CHAR(128) COLLATE utf8mb4_bin NOT NULL,
    EXTERNAL_KEY_ID VARCHAR(40) COLLATE utf8mb4_bin NOT NULL,
    IMPORTED_BY VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    IMPORTED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (EVIDENCE_ID),
    UNIQUE KEY uq_uc023_attested_reference (RECEIPT_REFERENCE),
    KEY idx_uc023_attested_operation (UUID_OPERATION, ID_INSC, IDPAG),
    CONSTRAINT chk_uc023_attested_status CHECK (
        VERSION = 'UC023-MANUAL-RECEIPT-v1'
        AND STATUS = 'CONFIRMED'
        AND ENVIRONMENT IN ('development', 'test', 'preproduction')
        AND PROVENANCE IN ('BANK_RECONCILIATION', 'ACCOUNTING_RECEIPT_VERIFIED')
        AND METHOD IN ('MANUAL', 'TRANSFERENCIA')
        AND SOURCE_CHANNEL = 'INTRANET'
        AND ID_INSC > 0 AND IDPAG > 0 AND AMOUNT > 0
        AND CHAR_LENGTH(RECEIPT_REFERENCE) > 0
        AND CHAR_LENGTH(EVIDENCE_SHA256) = 64
        AND CHAR_LENGTH(ATTESTATION_MAC) = 64
        AND CHAR_LENGTH(EXTERNAL_SIGNATURE) = 128
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- REQUIRE separate MySQL users/grants: PAY fiscal runtime SELECT ONLY,
-- independent accounting importer SELECT+INSERT ONLY, no UPDATE/DELETE.
-- An application-layer policy cannot make a shared privileged DB user immutable.
-- Bank/source original must remain in the external collector's immutable custody.
