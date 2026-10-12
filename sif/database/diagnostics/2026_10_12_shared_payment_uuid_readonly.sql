-- UC-023 / shared payment-global reconciliation, READ ONLY, MySQL 8.
-- Select the SIF database explicitly before executing. Run in sif_dev
-- with a read-only account. These results need human classification:
-- historical data and non-enrollment CHARGE can lack enrollment lots.
-- NEVER backfill or refund automatically based on this output.

-- 1. All confirmed real CHARGE events are listed from payment_transaction,
-- so missing invoice allocations are NOT silently excluded. Aggregate each
-- child ledger independently: direct N:M joins would multiply amounts.
WITH invoice_totals AS (
    SELECT UUID_PAYMENT, SUM(IMPORT_ASSIGNAT) AS INVOICE_AMOUNT
    FROM payment_allocation
    GROUP BY UUID_PAYMENT
), fund_totals AS (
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
           ELSE 'ENROLLMENT_LOTS_UNRECONCILED_OR_OUT_OF_SCOPE'
       END AS REVIEW_REASON
FROM payment_transaction pt
LEFT JOIN invoice_totals pa ON pa.UUID_PAYMENT = pt.UUID_PAYMENT
LEFT JOIN fund_totals fm ON fm.UUID_PAYMENT = pt.UUID_PAYMENT
WHERE pt.ESTAT = 'CONFIRMED' AND pt.TIPUS_MOVIMENT = 'CHARGE'
  AND (
    COALESCE(pa.INVOICE_AMOUNT, 0.00) <> pt.IMPORT
    OR COALESCE(fm.FUND_AMOUNT, 0.00) <> pt.IMPORT
  )
ORDER BY pt.UUID_PAYMENT;

-- 2. Per-payment / per-invoice mismatch, including any missing fund rows.
WITH assigned AS (
    SELECT pa.UUID_PAYMENT, pa.UUID_FACTURA, SUM(pa.IMPORT_ASSIGNAT) AS AMOUNT
    FROM payment_allocation pa
    JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
    WHERE pt.ESTAT = 'CONFIRMED' AND pt.TIPUS_MOVIMENT = 'CHARGE'
    GROUP BY pa.UUID_PAYMENT, pa.UUID_FACTURA
), lots AS (
    SELECT UUID_PAYMENT, UUID_FACTURA, SUM(IMPORT) AS AMOUNT
    FROM enrollment_fund_movement
    WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
    GROUP BY UUID_PAYMENT, UUID_FACTURA
)
SELECT a.UUID_PAYMENT, a.UUID_FACTURA, a.AMOUNT AS INVOICE_AMOUNT,
       COALESCE(l.AMOUNT, 0.00) AS LOT_AMOUNT
FROM assigned a LEFT JOIN lots l
  ON l.UUID_PAYMENT = a.UUID_PAYMENT
 AND l.UUID_FACTURA = a.UUID_FACTURA
WHERE a.AMOUNT <> COALESCE(l.AMOUNT, 0.00)
ORDER BY a.UUID_PAYMENT, a.UUID_FACTURA;

-- 3. A fund movement line must be owned by its own invoice.
-- Separate foreign keys do not guarantee this compound relationship.
SELECT m.UUID_MOVEMENT, m.UUID_PAYMENT, m.UUID_FACTURA,
       m.ID_FACTURA_LINIA, fl.UUID_FACTURA AS ACTUAL_LINE_INVOICE,
       m.ID_INSC_DESTI, m.IMPORT
FROM enrollment_fund_movement m
LEFT JOIN factura_linia fl ON fl.ID = m.ID_FACTURA_LINIA
WHERE m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION')
  AND (fl.ID IS NULL OR fl.UUID_FACTURA <> m.UUID_FACTURA)
ORDER BY m.UUID_PAYMENT, m.UUID_FACTURA, m.ID;
