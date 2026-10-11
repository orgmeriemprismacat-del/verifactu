-- PAY-DEV / sif_dev. READ ONLY. No changes to invoices, payments or funds.
-- Execute in a MySQL 8 session with the target SIF database selected.
-- A flagged row is a reconciliation question, NOT authorization for refund.

-- 1. Confirmed invoice-level payment amounts not fully attributed to
--    canonical enrollment ledger, separately for CHARGE, REFUND, COMPENSATION.
--    Particularly important when an invoice covers multiple registrations.
WITH assigned AS (
    SELECT pa.UUID_PAYMENT, pa.UUID_FACTURA, pt.TIPUS_MOVIMENT,
           SUM(pa.IMPORT_ASSIGNAT) AS PAYMENT_ALLOCATED
    FROM payment_allocation pa
    JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
    WHERE pt.ESTAT = 'CONFIRMED'
      AND pt.TIPUS_MOVIMENT IN ('CHARGE', 'REFUND', 'COMPENSATION')
    GROUP BY pa.UUID_PAYMENT, pa.UUID_FACTURA, pt.TIPUS_MOVIMENT
),
attributed AS (
    SELECT UUID_PAYMENT, UUID_FACTURA, MOVEMENT_TYPE, SUM(IMPORT) AS FUND_AMOUNT,
           COUNT(*) AS FUND_ROWS, COUNT(DISTINCT CASE WHEN MOVEMENT_TYPE = 'REFUND_EXIT' THEN ID_INSC_ORIGEN ELSE ID_INSC_DESTI END) AS ENROLLMENTS
    FROM enrollment_fund_movement
    WHERE MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION', 'REFUND_EXIT', 'COMPENSATION_ALLOCATION')
      AND UUID_PAYMENT IS NOT NULL AND UUID_FACTURA IS NOT NULL
    GROUP BY UUID_PAYMENT, UUID_FACTURA, MOVEMENT_TYPE
)
SELECT a.UUID_PAYMENT, a.UUID_FACTURA, a.TIPUS_MOVIMENT,
       a.PAYMENT_ALLOCATED, COALESCE(f.FUND_AMOUNT, 0.00) AS FUND_AMOUNT,
       COALESCE(f.FUND_ROWS, 0) AS FUND_ROWS,
       COALESCE(f.ENROLLMENTS, 0) AS ENROLLMENTS
FROM assigned a
LEFT JOIN attributed f
       ON f.UUID_PAYMENT = a.UUID_PAYMENT
      AND f.UUID_FACTURA = a.UUID_FACTURA
      AND f.MOVEMENT_TYPE = CASE a.TIPUS_MOVIMENT
          WHEN 'CHARGE' THEN 'EXTERNAL_ALLOCATION'
          WHEN 'REFUND' THEN 'REFUND_EXIT'
          WHEN 'COMPENSATION' THEN 'COMPENSATION_ALLOCATION'
      END
WHERE COALESCE(f.FUND_AMOUNT, 0.00) <> a.PAYMENT_ALLOCATED
ORDER BY a.UUID_FACTURA, a.UUID_PAYMENT;

-- 2. Multiple claims on the SAME physical installment (including aliases
--    with different idempotency keys). This does not count internal transfers
--    as new money.
SELECT pt.UUID_PAYMENT, pt.IMPORT AS PAYMENT_AMOUNT,
       COUNT(m.ID) AS ALLOCATION_ROWS, SUM(m.IMPORT) AS ATTRIBUTED_AMOUNT
FROM payment_transaction pt
JOIN enrollment_fund_movement m
  ON m.UUID_PAYMENT = pt.UUID_PAYMENT
 AND m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
WHERE pt.TIPUS_MOVIMENT = 'CHARGE'
GROUP BY pt.UUID_PAYMENT, pt.IMPORT
HAVING SUM(m.IMPORT) > pt.IMPORT;

-- 3. Rectificatives linked to an original invoice: show payment count and
--    monetary movement count separately. A fiscal correction is NEVER itself
--    proof that the money was returned or transferred.
SELECT r.UUID_FACTURA_RECTIFICADA AS UUID_FACTURA_ORIGINAL,
       r.UUID_FACTURA_RECTIFICATIVA AS UUID_FACTURA_RECTIFICATIVA,
       r.MODE_RECTIFICACIO,
       (SELECT COUNT(*) FROM payment_allocation pa
         WHERE pa.UUID_FACTURA = r.UUID_FACTURA_RECTIFICADA) AS ORIGINAL_PAYMENT_ALLOCATIONS,
       (SELECT COUNT(*) FROM enrollment_fund_movement m
         WHERE m.UUID_FACTURA = r.UUID_FACTURA_RECTIFICADA) AS ORIGINAL_FUND_MOVEMENTS,
       (SELECT COUNT(*) FROM payment_allocation pa
         WHERE pa.UUID_FACTURA = r.UUID_FACTURA_RECTIFICATIVA) AS RECTIFICATION_PAYMENT_ALLOCATIONS
FROM factura_rectificacio r
ORDER BY r.CREATED_AT DESC, r.ID DESC;
