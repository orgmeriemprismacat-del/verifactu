-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_11_000002_course_redsys_fiscal_links.sql
-- Canonical SHA256: 4f05770fabc0ccefec39976fdcc334a473628e6ff665f5f87b00758986930972
-- Review group: 59_additive_sources

-- UC-014: immutable correspondence bank receipt -> course enrollment -> fiscal invoice.
-- Apply to sif_dev first; never classify an old invoice as an advance by guesswork.
-- One DS_ORDER = one payment_transaction and one fiscal relation for CURS.
CREATE TABLE IF NOT EXISTS course_payment_fiscal_link (
    DS_ORDER VARCHAR(40) NOT NULL,
    ID_INSC BIGINT NOT NULL,
    IDPAG BIGINT NOT NULL,
    UUID_FACTURA CHAR(36) NOT NULL,
    UUID_PAYMENT CHAR(36) NOT NULL,
    IMPORT DECIMAL(12,2) NOT NULL,
    TOTAL_CONTRACTE DECIMAL(12,2) NOT NULL,
    FISCAL_TYPE VARCHAR(32) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),

    PRIMARY KEY (DS_ORDER),
    UNIQUE KEY uq_course_payment_fiscal_payment (UUID_PAYMENT),
    KEY idx_course_payment_fiscal_enrolment (ID_INSC, CREATED_AT),
    KEY idx_course_payment_fiscal_idpag (IDPAG, CREATED_AT),
    KEY idx_course_payment_fiscal_invoice (UUID_FACTURA),
    CONSTRAINT fk_course_payment_fiscal_invoice
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT fk_course_payment_fiscal_payment
        FOREIGN KEY (UUID_PAYMENT) REFERENCES payment_transaction(UUID_PAYMENT),
    CONSTRAINT chk_course_payment_fiscal_positive
        CHECK (IMPORT > 0 AND TOTAL_CONTRACTE >= IMPORT),
    CONSTRAINT chk_course_payment_fiscal_type
        CHECK (FISCAL_TYPE IN ('ADVANCE', 'INSTALLMENT_INVOICE', 'FULL_PAYMENT_INVOICE', 'INVOICE_COLLECTION'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
