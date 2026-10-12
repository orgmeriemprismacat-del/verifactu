-- UC-006 / UC-015 / UC-016 — preflight read-only post-commit WEB projection.
-- MySQL 8, on an isolated validated sif_dev/sif_test schema only.
-- NO UPDATE/DELETE/INSERT, no auto-repair and no backfill of owner evidence.
-- Zero rows are expected. Any row => REVIEW, never infer fund ownership.

-- A. Payment allocation vs original enrollment lots by SIF commercial
--    operation, UUID_PAYMENT and UUID_FACTURA. Detects MISSING lots entirely,
--    not only incorrect existing lots. Compare DECIMAL, not PHP float.
WITH family AS (
    SELECT DISTINCT col.UUID_OPERATION, fl.UUID_FACTURA
    FROM commercial_operation_line col
    JOIN operation_line_invoice_link l ON l.UUID_LINE = col.UUID_LINE
    JOIN factura_linia fl ON fl.ID = l.FACTURA_LINE_ID
    JOIN commercial_operation op ON op.UUID_OPERATION = col.UUID_OPERATION
    WHERE op.SOURCE_TYPE IN ('PACK_PAYMENT', 'GRUP_INVOICE')
), alloc AS (
    SELECT f.UUID_OPERATION, pa.UUID_PAYMENT, pa.UUID_FACTURA,
           SUM(pa.IMPORT_ASSIGNAT) AS ALLOCATED
    FROM family f
    JOIN payment_allocation pa ON pa.UUID_FACTURA = f.UUID_FACTURA
    GROUP BY f.UUID_OPERATION, pa.UUID_PAYMENT, pa.UUID_FACTURA
), funds AS (
    SELECT fm.UUID_OPERATION, fm.UUID_PAYMENT, fm.UUID_FACTURA,
           SUM(fm.IMPORT) AS FUNDED
    FROM enrollment_fund_movement fm
    JOIN commercial_operation co ON co.UUID_OPERATION = fm.UUID_OPERATION
    WHERE fm.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
      AND co.SOURCE_TYPE IN ('PACK_PAYMENT', 'GRUP_INVOICE')
    GROUP BY fm.UUID_OPERATION, fm.UUID_PAYMENT, fm.UUID_FACTURA
)
SELECT a.UUID_OPERATION, a.UUID_PAYMENT, a.UUID_FACTURA,
       a.ALLOCATED, COALESCE(f.FUNDED, 0.00) AS FUNDED,
       'MISSING_OR_PARTIAL_FUND_LOTS' AS REASON
FROM alloc a
LEFT JOIN funds f ON f.UUID_OPERATION = a.UUID_OPERATION
 AND f.UUID_PAYMENT = a.UUID_PAYMENT AND f.UUID_FACTURA = a.UUID_FACTURA
WHERE COALESCE(f.FUNDED, 0.00) <> a.ALLOCATED
UNION ALL
SELECT f.UUID_OPERATION, f.UUID_PAYMENT, f.UUID_FACTURA,
       CAST(0.00 AS DECIMAL(12,2)), f.FUNDED,
       'ORPHAN_FUND_LOTS'
FROM funds f
LEFT JOIN alloc a ON a.UUID_OPERATION = f.UUID_OPERATION
 AND a.UUID_PAYMENT = f.UUID_PAYMENT AND a.UUID_FACTURA = f.UUID_FACTURA
WHERE a.UUID_PAYMENT IS NULL
ORDER BY UUID_OPERATION, UUID_PAYMENT, UUID_FACTURA;

-- B. Missing or wrong immutable original money-owner evidence.
SELECT fm.UUID_OPERATION, fm.UUID_PAYMENT, fm.UUID_FACTURA,
       fm.UUID_MOVEMENT, fm.ID_INSC_DESTI, fm.IMPORT,
       co.SOURCE_TYPE, own.SOURCE_TYPE AS OWNER_SOURCE_TYPE
FROM enrollment_fund_movement fm
JOIN commercial_operation co ON co.UUID_OPERATION = fm.UUID_OPERATION
LEFT JOIN shared_receipt_fund_ownership own
 ON own.UUID_MOVEMENT = fm.UUID_MOVEMENT
 AND own.UUID_PAYMENT = fm.UUID_PAYMENT
WHERE co.SOURCE_TYPE IN ('PACK_PAYMENT', 'GRUP_INVOICE')
  AND fm.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
  AND (own.UUID_MOVEMENT IS NULL OR
       own.SOURCE_TYPE <> CASE co.SOURCE_TYPE
         WHEN 'PACK_PAYMENT' THEN 'PACK' ELSE 'GRUP' END)
ORDER BY fm.UUID_OPERATION, fm.UUID_PAYMENT, fm.UUID_MOVEMENT;

-- C. Fund lot does not point to a fiscal line of this same operation
--    and enrollment, or is a movement type requiring separate handling.
SELECT fm.UUID_MOVEMENT, fm.UUID_OPERATION, fm.UUID_PAYMENT,
       fm.UUID_FACTURA, fm.ID_FACTURA_LINIA, fm.ID_INSC_DESTI,
       fm.MOVEMENT_TYPE, fl.SOURCE_TYPE AS LINE_SOURCE_TYPE,
       fl.SOURCE_ID AS LINE_SOURCE_ID, col.UUID_OPERATION AS LINK_OPERATION
FROM enrollment_fund_movement fm
JOIN commercial_operation op ON op.UUID_OPERATION = fm.UUID_OPERATION
LEFT JOIN factura_linia fl ON fl.ID = fm.ID_FACTURA_LINIA
 AND fl.UUID_FACTURA = fm.UUID_FACTURA
LEFT JOIN operation_line_invoice_link l ON l.FACTURA_LINE_ID = fl.ID
LEFT JOIN commercial_operation_line col ON col.UUID_LINE = l.UUID_LINE
WHERE op.SOURCE_TYPE IN ('PACK_PAYMENT', 'GRUP_INVOICE')
  AND (fm.MOVEMENT_TYPE <> 'EXTERNAL_ALLOCATION'
       OR fl.ID IS NULL OR fl.SOURCE_TYPE <> 'INSCRIPCIO'
       OR fl.SOURCE_ID <> fm.ID_INSC_DESTI
       OR col.UUID_OPERATION IS NULL OR col.UUID_OPERATION <> fm.UUID_OPERATION)
ORDER BY fm.UUID_OPERATION, fm.UUID_MOVEMENT;

-- D. Globally unbalanced CHARGE, including allocations outside the operation.
SELECT pt.UUID_PAYMENT, pt.IMPORT,
       COALESCE(SUM(pa.IMPORT_ASSIGNAT), 0.00) AS GLOBAL_ALLOCATED
FROM payment_transaction pt
LEFT JOIN payment_allocation pa ON pa.UUID_PAYMENT = pt.UUID_PAYMENT
WHERE pt.TIPUS_MOVIMENT = 'CHARGE' AND pt.ESTAT = 'CONFIRMED'
GROUP BY pt.UUID_PAYMENT, pt.IMPORT
HAVING GLOBAL_ALLOCATED <> pt.IMPORT
ORDER BY pt.UUID_PAYMENT;
