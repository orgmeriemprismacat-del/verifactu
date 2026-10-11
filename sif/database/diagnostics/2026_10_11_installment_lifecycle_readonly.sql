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


-- 4. Global CHARGE audit per UUID_PAYMENT. Crucially this starts at the
--    real receipt table: missing invoice allocations or missing fund lots
--    must be visible. GIFTS, other non-enrollment charges and historical
--    unbackfilled records require classification, NOT automatic reconstruction.
--    Never join payment_allocation directly to fund rows: NxM multiplies money.
WITH invoice_totals AS (
    SELECT UUID_PAYMENT, SUM(IMPORT_ASSIGNAT) AS INVOICE_AMOUNT
    FROM payment_allocation
    GROUP BY UUID_PAYMENT
), enrollment_totals AS (
    SELECT UUID_PAYMENT, SUM(IMPORT) AS FUND_AMOUNT
    FROM enrollment_fund_movement
    WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
      AND UUID_PAYMENT IS NOT NULL
    GROUP BY UUID_PAYMENT
)
SELECT pt.UUID_PAYMENT, pt.IMPORT AS REAL_CHARGE,
       COALESCE(pa.INVOICE_AMOUNT, 0.00) AS INVOICE_AMOUNT,
       COALESCE(fm.FUND_AMOUNT, 0.00) AS FUND_AMOUNT,
       CASE
           WHEN COALESCE(pa.INVOICE_AMOUNT, 0.00) <> pt.IMPORT
               THEN 'PAYMENT_ALLOCATION_MISMATCH'
           WHEN COALESCE(fm.FUND_AMOUNT, 0.00) <> pt.IMPORT
               THEN 'ENROLLMENT_LOTS_UNRECONCILED_OR_OUT_OF_SCOPE'
           ELSE 'BALANCED'
       END AS REVIEW_REASON
FROM payment_transaction pt
LEFT JOIN invoice_totals pa ON pa.UUID_PAYMENT = pt.UUID_PAYMENT
LEFT JOIN enrollment_totals fm ON fm.UUID_PAYMENT = pt.UUID_PAYMENT
WHERE pt.ESTAT = 'CONFIRMED'
  AND pt.TIPUS_MOVIMENT = 'CHARGE'
  AND (
      COALESCE(pa.INVOICE_AMOUNT, 0.00) <> pt.IMPORT
      OR COALESCE(fm.FUND_AMOUNT, 0.00) <> pt.IMPORT
  )
ORDER BY pt.UUID_PAYMENT;

-- 5. A positive fund movement must reference a line of the SAME invoice.
--    Foreign keys on ID_FACTURA_LINIA and UUID_FACTURA alone cannot prove
--    that they belong to each other.
SELECT m.UUID_MOVEMENT, m.UUID_PAYMENT, m.UUID_FACTURA,
       m.ID_FACTURA_LINIA, fl.UUID_FACTURA AS ACTUAL_LINE_INVOICE,
       m.ID_INSC_DESTI, m.IMPORT
FROM enrollment_fund_movement m
LEFT JOIN factura_linia fl ON fl.ID = m.ID_FACTURA_LINIA
WHERE m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION')
  AND (fl.ID IS NULL OR fl.UUID_FACTURA <> m.UUID_FACTURA)
ORDER BY m.UUID_PAYMENT, m.UUID_FACTURA, m.ID;
