-- UC-011: each legacy web.factures row may govern exactly one historical
-- SIF invoice. The claim is written in the same transaction as the imported
-- invoice, so concurrent attempts fail closed instead of creating two SIF
-- invoices for one legacy origin.
--
-- Existing UC-011 rows are backfilled from fact_rels. If the current data
-- already contains more than one UUID_FACTURA for the same legacy source ID,
-- or one UUID/idempotency key points to more than one legacy source ID, the
-- UNIQUE constraints intentionally make this migration fail. Reconcile the
-- ambiguity before applying the migration.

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

INSERT INTO historical_invoice_legacy_coverage (
    SOURCE_TYPE,
    SOURCE_ID,
    UUID_FACTURA,
    IDEMPOTENCY_KEY
)
-- Deliberately do not use DISTINCT: duplicate source rows must trigger the
-- UNIQUE constraint and fail the migration rather than silently disappear.
-- The read-only UC-011 preflight must be clean before an operator runs DDL.
SELECT
    'HISTORIC_WEB_FACTURES',
    fr.SOURCE_ID,
    fr.UUID_FACTURA,
    f.IDEMPOTENCY_KEY
FROM fact_rels AS fr
LEFT JOIN factura AS f
    ON f.UUID_FACTURA = fr.UUID_FACTURA
-- Retain invalid/null source IDs, and use LEFT JOIN so missing invoice
-- targets yield NULL IDEMPOTENCY_KEY: target NOT NULL/CHECK/FK will reject
-- the entire backfill instead of dropping legacy rows unnoticed.
WHERE fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES';
