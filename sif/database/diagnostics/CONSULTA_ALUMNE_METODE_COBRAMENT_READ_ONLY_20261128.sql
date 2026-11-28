-- #2005 · SIF DEV read-only preflight. Run separately from WEB.
-- Select sif_dev manually and use a read-only account. No UUIDs, IDs or PII output.
SELECT DATABASE() AS selected_schema;
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
AND TABLE_NAME IN ('payment_transaction','payment_allocation','fact_rels','enrollment_fund_movement');
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
AND TABLE_NAME IN ('payment_transaction','payment_allocation','fact_rels','enrollment_fund_movement')
AND COLUMN_NAME IN ('UUID_PAYMENT','UUID_FACTURA','IDPAG','TIPUS_MOVIMENT','METODE','ESTAT',
'IMPORT','IMPORT_ASSIGNAT','TIPUS_ASSIGNACIO','SOURCE_TYPE','SOURCE_ID','RELATION_TYPE',
'ID_FACTURA_LINIA','ID_INSC_ORIGEN','ID_INSC_DESTI','MOVEMENT_TYPE')
ORDER BY TABLE_NAME, ORDINAL_POSITION;
-- Inspect actual enums before defining the search mapping.
SELECT TIPUS_MOVIMENT, METODE, ESTAT, COUNT(*) AS total
FROM payment_transaction GROUP BY TIPUS_MOVIMENT, METODE, ESTAT;
SELECT TIPUS_ASSIGNACIO, COUNT(*) AS total FROM payment_allocation GROUP BY TIPUS_ASSIGNACIO;
SELECT SOURCE_TYPE, RELATION_TYPE, COUNT(*) AS total FROM fact_rels GROUP BY SOURCE_TYPE, RELATION_TYPE;
SELECT MOVEMENT_TYPE, COUNT(*) AS total FROM enrollment_fund_movement GROUP BY MOVEMENT_TYPE;
-- Coverage checks only. An invoice relationship is NOT enough to prove
-- a specific participant received money from a specific payment.
SELECT p.TIPUS_MOVIMENT, p.METODE, p.ESTAT, COUNT(*) AS total,
COALESCE(SUM(EXISTS (SELECT 1 FROM payment_allocation a WHERE a.UUID_PAYMENT=p.UUID_PAYMENT)),0) AS amb_assignacio,
COALESCE(SUM(EXISTS (SELECT 1 FROM enrollment_fund_movement m
  WHERE m.UUID_PAYMENT=p.UUID_PAYMENT AND m.ID_INSC_DESTI IS NOT NULL)),0) AS amb_matricula_desti,
COALESCE(SUM(p.IDPAG IS NOT NULL AND p.IDPAG > 0),0) AS amb_idpag
FROM payment_transaction p
GROUP BY p.TIPUS_MOVIMENT, p.METODE, p.ESTAT;
-- A shared IDPAG or multiple invoice allocations can be valid (PACK/GRUP,
-- partial payments, third-party payer). Do not assign by DNI or IDPAG alone.
SELECT COUNT(*) AS cobraments_amb_mes_d_una_factura FROM (
  SELECT UUID_PAYMENT FROM payment_allocation GROUP BY UUID_PAYMENT
  HAVING COUNT(DISTINCT UUID_FACTURA)>1
) AS multi;
