-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_12_000007_shared_verified_receipt_owner.sql
-- Canonical SHA256: ec8c0d48cefddadb2d3d3764a24fe275209ad507fcb056de294c43fec7e365f2
-- Review group: 59_additive_sources

-- Approval records must be supplied by a separate authenticated provider/accounting
-- verification workflow. Never populated from browser values or fiscal PAYER.
CREATE TABLE IF NOT EXISTS shared_receipt_verified_owner (
    DS_ORDER VARCHAR(40) NOT NULL,
    UUID_OPERATION CHAR(36) NOT NULL,
    IDPAG INT NOT NULL,
    ID_INSC INT NOT NULL,
    PAYER_TYPE VARCHAR(10) NOT NULL,
    PAYER_REF VARCHAR(120) NOT NULL,
    OWNER_TYPE VARCHAR(10) NOT NULL,
    OWNER_REF VARCHAR(120) NOT NULL,
    OWNERSHIP_BASIS VARCHAR(20) NOT NULL,
    EVIDENCE_SOURCE VARCHAR(30) NOT NULL,
    EVIDENCE_REF VARCHAR(120) NOT NULL,
    VERIFIED_BY VARCHAR(120) NOT NULL,
    VERIFIED_AT DATETIME(6) NOT NULL,
    PRIMARY KEY (DS_ORDER, ID_INSC),
    KEY idx_verified_shared_owner_operation (UUID_OPERATION, IDPAG),
    CONSTRAINT fk_verified_shared_owner_intent FOREIGN KEY (DS_ORDER)
      REFERENCES redsys_payment_intent (DS_ORDER),
    CONSTRAINT fk_verified_shared_owner_operation FOREIGN KEY (UUID_OPERATION)
      REFERENCES commercial_operation (UUID_OPERATION),
    CONSTRAINT chk_verified_owner_identity CHECK (
      IDPAG > 0 AND ID_INSC > 0 AND
      PAYER_TYPE IN ('PERSON', 'ENTITY') AND OWNER_TYPE IN ('PERSON', 'ENTITY') AND
      CHAR_LENGTH(PAYER_REF) > 0 AND CHAR_LENGTH(OWNER_REF) > 0
    ),
    CONSTRAINT chk_verified_owner_origin CHECK (
      EVIDENCE_SOURCE IN ('PROVIDER_VERIFIED', 'ACCOUNTING_APPROVED')
      AND CHAR_LENGTH(EVIDENCE_REF) > 0
      AND CHAR_LENGTH(VERIFIED_BY) > 0
    ),
    CONSTRAINT chk_verified_owner_basis CHECK (
      (OWNERSHIP_BASIS='DIRECT' AND PAYER_TYPE=OWNER_TYPE AND PAYER_REF=OWNER_REF)
      OR (OWNERSHIP_BASIS IN ('THIRD_PARTY','ASSIGNMENT') AND CHAR_LENGTH(EVIDENCE_REF)>0)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
