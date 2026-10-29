-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_12_000008_manual_shared_receipt_payer_source.sql
-- Canonical SHA256: 9f671ff6cffe9373bcba0569c79615bddd01dcce0d13fb29de53a43756d8ac0f
-- Review group: 59_additive_sources

-- UC-006 / DEC-MANUAL-SHARED-ORDER-2026-10-12-01
-- Operative declaration of the transfer payer, immutable by receipt identity.
-- Not a bank ownership certification, accounting approval, or refund authority.
CREATE TABLE IF NOT EXISTS manual_shared_receipt_payer_source (
    RECEIPT_TYPE VARCHAR(16) NOT NULL,
    RECEIPT_ID VARCHAR(120) NOT NULL,
    SOURCE_TYPE VARCHAR(8) NOT NULL,
    UUID_OPERATION CHAR(36) NOT NULL,
    IDPAG INT NOT NULL,
    PAYER_TYPE VARCHAR(10) NOT NULL,
    PAYER_REF VARCHAR(120) NOT NULL,
    RECORDED_BY VARCHAR(120) NOT NULL,
    RECORDED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (RECEIPT_TYPE, RECEIPT_ID),
    KEY idx_manual_shared_payer_operation (UUID_OPERATION, IDPAG),
    CONSTRAINT chk_manual_shared_payer_receipt CHECK (
        RECEIPT_TYPE IN ('BANK_REFERENCE', 'PROVIDER_REF')
        AND CHAR_LENGTH(RECEIPT_ID) > 0
        AND SOURCE_TYPE IN ('PACK', 'GRUP')
        AND IDPAG > 0
    ),
    CONSTRAINT chk_manual_shared_payer_identity CHECK (
        PAYER_TYPE IN ('PERSON', 'ENTITY')
        AND CHAR_LENGTH(TRIM(PAYER_REF)) > 0
        AND CHAR_LENGTH(TRIM(RECORDED_BY)) > 0
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
