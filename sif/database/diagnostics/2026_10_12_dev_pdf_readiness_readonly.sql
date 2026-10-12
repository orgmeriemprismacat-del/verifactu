-- DEV ONLY / READ ONLY. Does not mutate fiscal ledger, chain, documents or queues.
-- Output is limited to UUID, visible number, type, and missing field names.
-- Queries are gated by DATABASE() = 'sif_dev' to avoid browsing real customer
-- invoices on production or preproduction by mistake.
SELECT DATABASE() AS checked_schema,
       IF(DATABASE() = 'sif_dev', 'DEV_DIAGNOSTIC_ONLY', 'WRONG_SCHEMA_NO_RESULTS') AS guard;

SELECT COUNT(*) AS invalid_frozen_payload_rows
FROM factura_registres
WHERE DATABASE() = 'sif_dev' AND TIPUS_REGISTRE = 'ALTA'
  AND JSON_VALID(PAYLOAD_JSON) = 0;

WITH frozen AS (
    SELECT f.UUID_FACTURA, f.NUM_VISIBLE, f.TIPUS_FACTURA,
      JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.issuer.address')) AS issuer_address,
      JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.issuer.postal_code')) AS issuer_postal,
      JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.issuer.city')) AS issuer_city,
      JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.issuer.country')) AS issuer_country,
      JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.invoice.billing.name')) AS billing_name,
      JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.invoice.billing.address')) AS billing_address,
      JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.invoice.billing.cp')) AS billing_cp,
      JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.invoice.billing.city')) AS billing_city,
      JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.invoice.billing.country')) AS billing_country,
      JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.totals.taxable_base')) AS taxable_base,
      JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.totals.iva_import')) AS vat_quota,
      JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.totals.iva_regim')) AS vat_regime
    FROM factura_registres fr
    JOIN factura f ON f.UUID_FACTURA = fr.UUID_FACTURA
    WHERE DATABASE() = 'sif_dev'
      AND fr.TIPUS_REGISTRE = 'ALTA' AND JSON_VALID(fr.PAYLOAD_JSON) = 1
), problems AS (
    SELECT UUID_FACTURA, NUM_VISIBLE, TIPUS_FACTURA,
      CONCAT_WS(', ',
        IF(NULLIF(TRIM(issuer_address), '') IS NULL OR LENGTH(issuer_address) > 250, 'issuer.address', NULL),
        IF(NULLIF(TRIM(issuer_postal), '') IS NULL OR LENGTH(issuer_postal) > 250, 'issuer.postal_code', NULL),
        IF(NULLIF(TRIM(issuer_city), '') IS NULL OR LENGTH(issuer_city) > 250, 'issuer.city', NULL),
        IF(NULLIF(TRIM(issuer_country), '') IS NULL OR LENGTH(issuer_country) > 250, 'issuer.country', NULL),
        IF(TIPUS_FACTURA <> 'F2' AND NULLIF(TRIM(billing_name), '') IS NULL, 'billing.name', NULL),
        IF(TIPUS_FACTURA <> 'F2' AND NULLIF(TRIM(billing_address), '') IS NULL, 'billing.address', NULL),
        IF(TIPUS_FACTURA <> 'F2' AND NULLIF(TRIM(billing_cp), '') IS NULL, 'billing.cp', NULL),
        IF(TIPUS_FACTURA <> 'F2' AND NULLIF(TRIM(billing_city), '') IS NULL, 'billing.city', NULL),
        IF(TIPUS_FACTURA <> 'F2' AND NULLIF(TRIM(billing_country), '') IS NULL, 'billing.country', NULL),
        IF(NULLIF(TRIM(taxable_base), '') IS NULL, 'totals.taxable_base', NULL),
        IF(NULLIF(TRIM(vat_quota), '') IS NULL, 'totals.iva_import', NULL),
        IF(NULLIF(TRIM(vat_regime), '') IS NULL, 'totals.iva_regim', NULL)
      ) AS missing_or_invalid_pdf_fields
    FROM frozen
)
SELECT UUID_FACTURA, NUM_VISIBLE, TIPUS_FACTURA, missing_or_invalid_pdf_fields
FROM problems
WHERE missing_or_invalid_pdf_fields <> ''
ORDER BY NUM_VISIBLE;
