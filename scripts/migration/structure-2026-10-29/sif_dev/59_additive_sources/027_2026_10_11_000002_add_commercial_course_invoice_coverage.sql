-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_11_000002_add_commercial_course_invoice_coverage.sql
-- Canonical SHA256: 1a5428a82b20478d2c0199f0e1e23e632bc38974a76aa34a787cf7f78907cc53
-- Review group: 59_additive_sources

-- UC-023: one commercial enrollment may be covered by successive partial invoices.
-- Additive and intentionally NOT backfilled: historic issued invoices must be
-- reconciled before their source can opt into partial-invoice issuance.
-- Requires MySQL 8/InnoDB and an explicit deploy/migration approval.
CREATE TABLE IF NOT EXISTS commercial_course_invoice_coverage (
    UUID_FACTURA CHAR(36) NOT NULL PRIMARY KEY,
    UUID_OPERATION CHAR(36) NOT NULL,
    SOURCE_TYPE VARCHAR(40) NOT NULL,
    SOURCE_ID VARCHAR(80) NOT NULL,
    COVERED_AMOUNT DECIMAL(12,2) NOT NULL,
    ISSUANCE_KEY VARCHAR(100) NOT NULL,
    BILLING_NIF_CIF VARCHAR(20) NOT NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_course_invoice_coverage_issue (ISSUANCE_KEY),
    KEY idx_course_invoice_coverage_source (SOURCE_TYPE, SOURCE_ID),
    KEY idx_course_invoice_coverage_operation (UUID_OPERATION),
    CONSTRAINT fk_course_invoice_coverage_invoice
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT fk_course_invoice_coverage_operation
        FOREIGN KEY (UUID_OPERATION) REFERENCES commercial_operation(UUID_OPERATION)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- No attempt to add a uniqueness constraint on SOURCE_ID:
-- multiple partial fiscal invoices for the same enrollment are intentional.
-- Prior commercial_operation.UUID_FACTURA remains a legacy FIRST-invoice
-- projection and MUST NOT be overwritten for subsequent installments.
-- Rectifications are not a positive new claim in this table:
-- first settle the invoice family, then version/approve net coverage.
