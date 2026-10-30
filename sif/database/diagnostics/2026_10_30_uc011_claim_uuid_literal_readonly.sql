-- UC-011 / SELECT-ONLY / review-only: exact historical UUID lineage.
-- Execute ONLY when the canonical historical_invoice_legacy_coverage table
-- exists, in an isolated MySQL8 test copy or explicitly approved read-only
-- diagnostic. This SQL does not create, modify or import any fiscal records.
-- Collation-based UUID equality is not enough to prove byte-exact lineage.
-- Aggregate output only: no names, NIF, invoice IDs or private row details.

SELECT
    COUNT(*) AS claims_total,
    COALESCE(SUM(CASE WHEN
        f.UUID_FACTURA IS NULL
        OR CAST(c.UUID_FACTURA AS BINARY) <> CAST(f.UUID_FACTURA AS BINARY)
        THEN 1 ELSE 0 END), 0) AS claim_invoice_uuid_literal_mismatches,
    COALESCE(SUM(CASE WHEN NOT EXISTS (
        SELECT 1 FROM fact_rels fr
        WHERE fr.SOURCE_TYPE = c.SOURCE_TYPE
          AND fr.SOURCE_ID = c.SOURCE_ID
          AND fr.UUID_FACTURA = c.UUID_FACTURA
          AND CAST(fr.UUID_FACTURA AS BINARY) = CAST(c.UUID_FACTURA AS BINARY)
          AND fr.RELATION_TYPE = 'HISTORIC_LINK'
    ) THEN 1 ELSE 0 END), 0) AS claim_relation_uuid_literal_mismatches,
    COALESCE(SUM(CASE WHEN
        c.IDEMPOTENCY_KEY IS NULL OR f.IDEMPOTENCY_KEY IS NULL
        OR CAST(c.IDEMPOTENCY_KEY AS BINARY) <> CAST(f.IDEMPOTENCY_KEY AS BINARY)
        THEN 1 ELSE 0 END), 0) AS idempotency_literal_mismatches,
    COALESCE(SUM(CASE WHEN
        c.SOURCE_TYPE IS NULL
        OR CAST(c.SOURCE_TYPE AS BINARY) <> CAST('HISTORIC_WEB_FACTURES' AS BINARY)
        OR c.SOURCE_ID IS NULL OR c.SOURCE_ID <= 0
        THEN 1 ELSE 0 END), 0) AS invalid_claim_origin_rows
FROM historical_invoice_legacy_coverage c
LEFT JOIN factura f ON f.UUID_FACTURA = c.UUID_FACTURA;
