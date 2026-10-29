-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql
-- Canonical SHA256: 04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7
-- Review group: 29_review_fragments

-- Canonical source lines 12-28
CREATE TABLE IF NOT EXISTS historical_invoice_legacy_coverage (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    SOURCE_TYPE VARCHAR(30) NOT NULL,
    SOURCE_ID BIGINT NOT NULL,
    UUID_FACTURA CHAR(36) NOT NULL,
    IDEMPOTENCY_KEY VARCHAR(100) NOT NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_historical_invoice_legacy_source (SOURCE_TYPE, SOURCE_ID),
    UNIQUE KEY uq_historical_invoice_legacy_uuid (UUID_FACTURA),
    UNIQUE KEY uq_historical_invoice_legacy_idempotency (IDEMPOTENCY_KEY),
    CONSTRAINT chk_historical_invoice_legacy_source_type
        CHECK (SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'),
    CONSTRAINT chk_historical_invoice_legacy_source_id
        CHECK (SOURCE_ID > 0),
    CONSTRAINT fk_historical_invoice_legacy_factura
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
