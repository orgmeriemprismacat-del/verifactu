-- UC-011. SELECT-only fiscal token canonicality; aggregate counts, no PII.
-- Run with a reviewed SIF snapshot and verify source SHA / ledger separately.
-- A zero conflict count is not by itself fiscal authorization to import.
-- No DDL, no UPDATE, no payment, no AEAT submission.

SELECT
    COUNT(*) AS historical_migration_invoice_candidates,
    COALESCE(SUM(CASE WHEN
        CAST(COALESCE(f.ESTAT_FACTURA, '') AS BINARY) <> CAST('HISTORICAL' AS BINARY)
        OR CAST(COALESCE(f.SOURCE_CHANNEL, '') AS BINARY) <> CAST('MIGRACIO' AS BINARY)
        OR CAST(COALESCE(f.ESTAT_AEAT, '') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY)
    THEN 1 ELSE 0 END), 0) AS noncanonical_historical_invoice_tokens
FROM factura f
WHERE UPPER(TRIM(f.ESTAT_FACTURA)) = 'HISTORICAL'
  AND UPPER(TRIM(f.SOURCE_CHANNEL)) = 'MIGRACIO';

SELECT
    COUNT(*) AS historical_migration_rectification_candidates,
    COALESCE(SUM(CASE WHEN
        CAST(COALESCE(r.ESTAT_FACTURA, '') AS BINARY) <> CAST('HISTORICAL' AS BINARY)
        OR CAST(COALESCE(r.SOURCE_CHANNEL, '') AS BINARY) <> CAST('MIGRACIO' AS BINARY)
        OR CAST(COALESCE(r.ESTAT_AEAT, '') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY)
        OR CAST(COALESCE(r.TIPUS_SERIE, '') AS BINARY) <> CAST('R' AS BINARY)
        OR CAST(COALESCE(r.TIPUS_FACTURA, '') AS BINARY) NOT IN
            (CAST('R1' AS BINARY), CAST('R2' AS BINARY), CAST('R3' AS BINARY),
             CAST('R4' AS BINARY), CAST('R5' AS BINARY))
    THEN 1 ELSE 0 END), 0) AS noncanonical_R_fiscal_tokens
FROM factura r
WHERE UPPER(TRIM(r.ESTAT_FACTURA)) = 'HISTORICAL'
  AND UPPER(TRIM(r.SOURCE_CHANNEL)) = 'MIGRACIO'
  AND UPPER(TRIM(r.TIPUS_SERIE)) = 'R';

SELECT
    COUNT(*) AS rectification_original_links_in_scope,
    COALESCE(SUM(CASE WHEN
        CAST(COALESCE(rr.MODE_RECTIFICACIO, '') AS BINARY) NOT IN
            (CAST('DIFERENCIES' AS BINARY), CAST('SUBSTITUCIO' AS BINARY))
        OR original.UUID_FACTURA IS NULL
        OR CAST(COALESCE(original.ESTAT_FACTURA, '') AS BINARY) <> CAST('HISTORICAL' AS BINARY)
        OR CAST(COALESCE(original.SOURCE_CHANNEL, '') AS BINARY) <> CAST('MIGRACIO' AS BINARY)
        OR CAST(COALESCE(original.ESTAT_AEAT, '') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY)
        OR CAST(COALESCE(original.TIPUS_SERIE, '') AS BINARY) NOT IN
            (CAST('A' AS BINARY), CAST('D' AS BINARY))
    THEN 1 ELSE 0 END), 0) AS noncanonical_R_mode_or_original_tokens
FROM factura_rectificacio rr
INNER JOIN factura r ON r.UUID_FACTURA = rr.UUID_FACTURA_RECTIFICATIVA
LEFT JOIN factura original ON original.UUID_FACTURA = rr.UUID_FACTURA_RECTIFICADA
WHERE UPPER(TRIM(r.ESTAT_FACTURA)) = 'HISTORICAL'
  AND UPPER(TRIM(r.SOURCE_CHANNEL)) = 'MIGRACIO';
