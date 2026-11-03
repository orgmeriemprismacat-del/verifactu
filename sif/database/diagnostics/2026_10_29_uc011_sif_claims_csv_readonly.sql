-- UC-011 REVIEW ONLY. Requires verified historical_invoice_legacy_coverage.
-- If the table is missing/DDL partial, stop: never fabricate an empty export.
SELECT SOURCE_TYPE, SOURCE_ID, UUID_FACTURA, IDEMPOTENCY_KEY
FROM historical_invoice_legacy_coverage
WHERE UPPER(TRIM(SOURCE_TYPE)) = 'HISTORIC_WEB_FACTURES'
ORDER BY SOURCE_ID, UUID_FACTURA;
