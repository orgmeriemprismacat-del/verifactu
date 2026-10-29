-- UC-011 R REVIEW. Export same-cut SIF provenance via join, not a NUMBER-only match.
-- Includes audit-relevant fiscal status, never customer names/NIF.
-- LEFT JOIN deliberately keeps orphan legacy relations visible for REVIEW.
SELECT
  fr.SOURCE_TYPE, fr.SOURCE_ID, fr.RELATION_TYPE, fr.UUID_FACTURA,
  f.NUM_VISIBLE, f.TIPUS_SERIE, f.ESTAT_FACTURA, f.ESTAT_AEAT, f.SOURCE_CHANNEL
FROM fact_rels AS fr
LEFT JOIN factura AS f ON f.UUID_FACTURA = fr.UUID_FACTURA
WHERE UPPER(TRIM(fr.SOURCE_TYPE)) = 'HISTORIC_WEB_FACTURES'
ORDER BY fr.SOURCE_ID, fr.UUID_FACTURA;
