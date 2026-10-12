-- UC-006 / UC-023 / PR #629 selective reconciliation against current main.
-- READ ONLY. Run in MySQL 8 on a controlled SIF copy before any historical backfill.
-- Findings signal REVIEW, NEVER automatically authorize a refund, transfer or invoice.
-- Amounts use DECIMAL aggregation, not PHP float; historic data may be incomplete.

-- A. Every confirmed physical receipt/refund/compensation must equal the sum
--    of its invoice-level payment_allocation rows (including split receipts).
SELECT pt.UUID_PAYMENT, pt.TIPUS_MOVIMENT, pt.ESTAT,
       pt.IMPORT AS PAYMENT_AMOUNT,
       COALESCE(SUM(pa.IMPORT_ASSIGNAT), 0.00) AS INVOICE_ALLOCATED,
       COUNT(pa.UUID_FACTURA) AS ALLOCATION_ROWS
FROM payment_transaction pt
LEFT JOIN payment_allocation pa ON pa.UUID_PAYMENT = pt.UUID_PAYMENT
WHERE pt.ESTAT = 'CONFIRMED'
  AND pt.TIPUS_MOVIMENT IN ('CHARGE', 'REFUND', 'COMPENSATION')
GROUP BY pt.UUID_PAYMENT, pt.TIPUS_MOVIMENT, pt.ESTAT, pt.IMPORT
HAVING PAYMENT_AMOUNT <> INVOICE_ALLOCATED
ORDER BY pt.UUID_PAYMENT;

-- B. Per physical payment and invoice the canonical enrollment lots must
--    reconcile exactly. Transfer/credit creation are NOT new external cash.
WITH invoice_allocated AS (
    SELECT pa.UUID_PAYMENT, pa.UUID_FACTURA, pt.TIPUS_MOVIMENT,
           SUM(pa.IMPORT_ASSIGNAT) AS ASSIGNED
    FROM payment_allocation pa
    JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
    WHERE pt.ESTAT = 'CONFIRMED'
      AND pt.TIPUS_MOVIMENT IN ('CHARGE', 'REFUND', 'COMPENSATION')
    GROUP BY pa.UUID_PAYMENT, pa.UUID_FACTURA, pt.TIPUS_MOVIMENT
), fund_lots AS (
    SELECT UUID_PAYMENT, UUID_FACTURA, MOVEMENT_TYPE,
           SUM(IMPORT) AS ATTRIBUTED,
           COUNT(*) AS LOT_COUNT,
           COUNT(DISTINCT COALESCE(ID_INSC_DESTI, ID_INSC_ORIGEN)) AS ENROLLMENT_COUNT
    FROM enrollment_fund_movement
    WHERE MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION', 'REFUND_EXIT', 'COMPENSATION_ALLOCATION')
    GROUP BY UUID_PAYMENT, UUID_FACTURA, MOVEMENT_TYPE
)
SELECT a.UUID_PAYMENT, a.UUID_FACTURA, a.TIPUS_MOVIMENT,
       a.ASSIGNED, COALESCE(l.ATTRIBUTED, 0.00) AS ATTRIBUTED,
       COALESCE(l.LOT_COUNT, 0) AS LOT_COUNT,
       COALESCE(l.ENROLLMENT_COUNT, 0) AS ENROLLMENT_COUNT
FROM invoice_allocated a
LEFT JOIN fund_lots l
  ON l.UUID_PAYMENT = a.UUID_PAYMENT
 AND l.UUID_FACTURA = a.UUID_FACTURA
 AND l.MOVEMENT_TYPE = CASE a.TIPUS_MOVIMENT
      WHEN 'CHARGE' THEN 'EXTERNAL_ALLOCATION'
      WHEN 'REFUND' THEN 'REFUND_EXIT'
      WHEN 'COMPENSATION' THEN 'COMPENSATION_ALLOCATION'
 END
WHERE COALESCE(l.ATTRIBUTED, 0.00) <> a.ASSIGNED
ORDER BY a.UUID_PAYMENT, a.UUID_FACTURA;

-- C. Orphan lots: a payment lot references a pair not present on the
--    confirmed payment's invoice allocation, or the wrong movement type.
SELECT m.UUID_MOVEMENT, m.UUID_PAYMENT, m.UUID_FACTURA,
       m.ID_FACTURA_LINIA, m.ID_INSC_ORIGEN, m.ID_INSC_DESTI, m.IMPORT,
       m.MOVEMENT_TYPE, pt.ESTAT, pt.TIPUS_MOVIMENT
FROM enrollment_fund_movement m
LEFT JOIN payment_transaction pt ON pt.UUID_PAYMENT = m.UUID_PAYMENT
WHERE m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION', 'REFUND_EXIT', 'COMPENSATION_ALLOCATION')
  AND (
      pt.UUID_PAYMENT IS NULL
      OR pt.ESTAT <> 'CONFIRMED'
      OR pt.TIPUS_MOVIMENT <> CASE m.MOVEMENT_TYPE
          WHEN 'EXTERNAL_ALLOCATION' THEN 'CHARGE'
          WHEN 'REFUND_EXIT' THEN 'REFUND'
          WHEN 'COMPENSATION_ALLOCATION' THEN 'COMPENSATION'
        END
      OR NOT EXISTS (
          SELECT 1 FROM payment_allocation pa
          WHERE pa.UUID_PAYMENT = m.UUID_PAYMENT
            AND pa.UUID_FACTURA = m.UUID_FACTURA
      )
  )
ORDER BY m.UUID_PAYMENT, m.ID;

-- D. Orphan invoice-line references: the recorded lot must point to a line
--    of the same invoice; direct INSCRIPCIO line sources must match ID_INSC.
SELECT m.UUID_MOVEMENT, m.UUID_PAYMENT, m.UUID_FACTURA,
       m.ID_FACTURA_LINIA, m.ID_INSC_DESTI, fl.UUID_FACTURA AS LINE_INVOICE,
       fl.SOURCE_TYPE, fl.SOURCE_ID
FROM enrollment_fund_movement m
LEFT JOIN factura_linia fl ON fl.ID = m.ID_FACTURA_LINIA
WHERE m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION')
  AND (
      fl.ID IS NULL
      OR fl.UUID_FACTURA <> m.UUID_FACTURA
      OR (fl.SOURCE_TYPE = 'INSCRIPCIO'
          AND (fl.SOURCE_ID IS NULL OR fl.SOURCE_ID <> m.ID_INSC_DESTI))
  )
ORDER BY m.UUID_PAYMENT, m.ID;

-- E. A fiscal rectification is not evidence of money returned: list the
--    original/rectifying invoices to audit their separate economic actions.
SELECT r.UUID_FACTURA_RECTIFICADA AS ORIGINAL_INVOICE,
       r.UUID_FACTURA_RECTIFICATIVA AS RECTIFYING_INVOICE,
       r.MODE_RECTIFICACIO,
       (SELECT COUNT(*) FROM payment_allocation pa
         WHERE pa.UUID_FACTURA = r.UUID_FACTURA_RECTIFICADA) AS ORIGINAL_PAYMENT_ROWS,
       (SELECT COUNT(*) FROM enrollment_fund_movement m
         WHERE m.UUID_FACTURA = r.UUID_FACTURA_RECTIFICADA) AS ORIGINAL_LOT_ROWS
FROM factura_rectificacio r
ORDER BY r.CREATED_AT DESC, r.ID DESC;
