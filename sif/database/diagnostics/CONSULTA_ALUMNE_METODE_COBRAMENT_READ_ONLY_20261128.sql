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

-- #2005 continued: exact per-invoice receipt coverage, no UUID/PII in output.
-- Use an approved read-only DEV account. No repair, migration or DDL here.
WITH allocations AS (
 SELECT UUID_PAYMENT, UUID_FACTURA, SUM(IMPORT_ASSIGNAT) AS assigned,
        SUM(IMPORT_ASSIGNAT <= 0) AS invalid_allocations
 FROM payment_allocation GROUP BY UUID_PAYMENT, UUID_FACTURA
), receipt_totals AS (
 SELECT UUID_PAYMENT, SUM(assigned) AS assigned FROM allocations GROUP BY UUID_PAYMENT
), lots AS (
 SELECT UUID_PAYMENT, UUID_FACTURA, MOVEMENT_TYPE, SUM(IMPORT) AS attributed
 FROM enrollment_fund_movement
 WHERE MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION')
 GROUP BY UUID_PAYMENT, UUID_FACTURA, MOVEMENT_TYPE
)
SELECT p.METODE, p.TIPUS_MOVIMENT, COUNT(*) AS enrollment_invoice_allocations,
 SUM(CASE WHEN t.assigned <> p.IMPORT OR a.invalid_allocations > 0 THEN 1 ELSE 0 END) AS receipt_total_conflicts,
 SUM(CASE WHEN COALESCE(m.attributed,0)=0 THEN 1 ELSE 0 END) AS absent_lots,
 SUM(CASE WHEN m.attributed>0 AND m.attributed<a.assigned THEN 1 ELSE 0 END) AS partial_lots,
 SUM(CASE WHEN m.attributed>a.assigned THEN 1 ELSE 0 END) AS excessive_lots
FROM allocations a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
JOIN receipt_totals t ON t.UUID_PAYMENT=p.UUID_PAYMENT
LEFT JOIN lots m ON m.UUID_PAYMENT=a.UUID_PAYMENT AND m.UUID_FACTURA=a.UUID_FACTURA
 AND m.MOVEMENT_TYPE=CASE p.TIPUS_MOVIMENT WHEN 'CHARGE' THEN 'EXTERNAL_ALLOCATION' ELSE 'COMPENSATION_ALLOCATION' END
WHERE p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT IN ('CHARGE','COMPENSATION')
 AND (EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=a.UUID_FACTURA AND r.SOURCE_TYPE='INSCRIPCIO')
   OR EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=a.UUID_FACTURA AND l.SOURCE_TYPE='INSCRIPCIO'))
GROUP BY p.METODE,p.TIPUS_MOVIMENT;

-- Confirmed receipts with no invoice allocation are not evidence of payment
-- by any particular student; inspect separately, including non-course origins.
SELECT p.METODE,p.TIPUS_MOVIMENT,p.SOURCE_CHANNEL,COUNT(*) AS without_invoice_allocation
FROM payment_transaction p
WHERE p.ESTAT='CONFIRMED' AND p.IMPORT>0 AND p.TIPUS_MOVIMENT IN ('CHARGE','COMPENSATION')
 AND NOT EXISTS (SELECT 1 FROM payment_allocation a WHERE a.UUID_PAYMENT=p.UUID_PAYMENT)
GROUP BY p.METODE,p.TIPUS_MOVIMENT,p.SOURCE_CHANNEL;

-- Historical invoice import is not receipt import. Counts only; a claim
-- and a document number do not establish the method of a historical payment.
SELECT f.ESTAT_FACTURA,f.ESTAT_AEAT,COUNT(*) AS historical_claims,
 SUM(EXISTS (SELECT 1 FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
   WHERE a.UUID_FACTURA=f.UUID_FACTURA AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT IN ('CHARGE','COMPENSATION'))) AS with_registered_receipts,
 SUM((SELECT COUNT(DISTINCT r.SOURCE_ID) FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
   AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID>0)=1) AS one_explicit_enrollment
FROM historical_invoice_legacy_coverage h JOIN factura f ON f.UUID_FACTURA=h.UUID_FACTURA
WHERE h.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
GROUP BY f.ESTAT_FACTURA,f.ESTAT_AEAT;
