-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_12_000005_shared_receipt_fund_ownership.sql
-- Canonical SHA256: cad8d21f97592c5e80516f9b8665bd5236ae2775014167ec38f304275976bf6f
-- Review group: 59_additive_sources

-- DEC-INT-PACK-GRUP-2026-10-12-01 / UC-015 / UC-016
-- Additive, immutable ownership evidence for each confirmed shared-receipt
-- EXTERNAL_ALLOCATION. The original payment and enrollment fund movement
-- continue to be the financial ledger; this table is its audit evidence.
-- Requires the existing enrollment_fund_movement schema and InnoDB.

CREATE TABLE IF NOT EXISTS shared_receipt_fund_ownership (
    UUID_MOVEMENT CHAR(36) NOT NULL,
    UUID_PAYMENT CHAR(36) NOT NULL,
    SOURCE_TYPE VARCHAR(8) NOT NULL,
    PAYER_TYPE VARCHAR(10) NOT NULL,
    PAYER_REF VARCHAR(120) NOT NULL,
    FUND_OWNER_TYPE VARCHAR(10) NOT NULL,
    FUND_OWNER_REF VARCHAR(120) NOT NULL,
    OWNERSHIP_BASIS VARCHAR(20) NOT NULL,
    EVIDENCE_REF VARCHAR(120) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (UUID_MOVEMENT),
    KEY idx_shared_receipt_owner_payment (UUID_PAYMENT, CREATED_AT),
    CONSTRAINT fk_shared_receipt_owner_movement
        FOREIGN KEY (UUID_MOVEMENT)
        REFERENCES enrollment_fund_movement(UUID_MOVEMENT),
    CONSTRAINT fk_shared_receipt_owner_payment
        FOREIGN KEY (UUID_PAYMENT)
        REFERENCES payment_transaction(UUID_PAYMENT),
    CONSTRAINT chk_shared_receipt_owner_source
        CHECK (SOURCE_TYPE IN ('PACK', 'GRUP')),
    CONSTRAINT chk_shared_receipt_owner_parties
        CHECK (PAYER_TYPE IN ('PERSON', 'ENTITY')
           AND FUND_OWNER_TYPE IN ('PERSON', 'ENTITY')
           AND CHAR_LENGTH(PAYER_REF) > 0
           AND CHAR_LENGTH(FUND_OWNER_REF) > 0),
    CONSTRAINT chk_shared_receipt_owner_evidence
        CHECK (
            (OWNERSHIP_BASIS = 'DIRECT'
                AND PAYER_TYPE = FUND_OWNER_TYPE
                AND PAYER_REF = FUND_OWNER_REF)
            OR
            (OWNERSHIP_BASIS IN ('THIRD_PARTY', 'ASSIGNMENT')
                AND EVIDENCE_REF IS NOT NULL
                AND CHAR_LENGTH(EVIDENCE_REF) > 0)
        )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
