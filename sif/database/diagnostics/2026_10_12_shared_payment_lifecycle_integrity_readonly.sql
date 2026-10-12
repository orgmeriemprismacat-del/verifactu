-- UC-006 / UC-023: transversal economic lifecycle for shared receipts.
-- READ ONLY; MySQL 8. Run with a read-only account on a controlled SIF copy.
-- Requires the corresponding deployed schema. Rows are anomalies for REVIEW,
-- never an instruction to backfill or authorize a bank refund.
-- Exact DECIMAL aggregation: do not convert monetary columns to FLOAT.

-- A. A physical CONFIRMED UUID_PAYMENT must reconcile to ALL of its
-- invoice allocations, even when the same receipt covers several invoices.
SELECT p.UUID_PAYMENT, p.TIPUS_MOVIMENT, p.IMPORT AS PAYMENT_AMOUNT,
       COALESCE(SUM(a.IMPORT_ASSIGNAT), 0.00) AS ALLOCATED,
       COUNT(a.UUID_FACTURA) AS ALLOCATION_ROWS,
       COUNT(DISTINCT a.UUID_FACTURA) AS INVOICES
FROM payment_transaction p
LEFT JOIN payment_allocation a ON a.UUID_PAYMENT = p.UUID_PAYMENT
WHERE p.ESTAT = 'CONFIRMED'
  AND p.TIPUS_MOVIMENT IN ('CHARGE', 'REFUND', 'COMPENSATION')
GROUP BY p.UUID_PAYMENT, p.TIPUS_MOVIMENT, p.IMPORT
HAVING PAYMENT_AMOUNT <> ALLOCATED
    OR PAYMENT_AMOUNT <= 0
    OR ALLOCATION_ROWS = 0
ORDER BY p.UUID_PAYMENT;

-- B. FULL per-invoice, per-payment check. A naive LEFT JOIN only from
-- payment_allocation misses orphan lots that have no allocation. This
-- UNION includes BOTH allocation-only and lot-only invoice pairs.
WITH assigned AS (
    SELECT a.UUID_PAYMENT, a.UUID_FACTURA, p.TIPUS_MOVIMENT,
           SUM(a.IMPORT_ASSIGNAT) AS EXPECTED
    FROM payment_allocation a
    JOIN payment_transaction p ON p.UUID_PAYMENT = a.UUID_PAYMENT
    WHERE p.ESTAT = 'CONFIRMED'
      AND p.TIPUS_MOVIMENT IN ('CHARGE', 'REFUND', 'COMPENSATION')
    GROUP BY a.UUID_PAYMENT, a.UUID_FACTURA, p.TIPUS_MOVIMENT
), attributed AS (
    SELECT m.UUID_PAYMENT, m.UUID_FACTURA,
           CASE m.MOVEMENT_TYPE
             WHEN 'EXTERNAL_ALLOCATION' THEN 'CHARGE'
             WHEN 'REFUND_EXIT' THEN 'REFUND'
             WHEN 'COMPENSATION_ALLOCATION' THEN 'COMPENSATION'
           END AS TIPUS_MOVIMENT,
           SUM(m.IMPORT) AS ACTUAL, COUNT(*) AS LOT_COUNT
    FROM enrollment_fund_movement m
    WHERE m.MOVEMENT_TYPE IN (
        'EXTERNAL_ALLOCATION', 'REFUND_EXIT', 'COMPENSATION_ALLOCATION'
    )
    GROUP BY m.UUID_PAYMENT, m.UUID_FACTURA, TIPUS_MOVIMENT
)
SELECT a.UUID_PAYMENT, a.UUID_FACTURA, a.TIPUS_MOVIMENT,
       a.EXPECTED, COALESCE(l.ACTUAL, 0.00) AS ACTUAL,
       COALESCE(l.LOT_COUNT, 0) AS LOT_COUNT,
       'ALLOCATION_WITHOUT_MATCHING_LOTS' AS FINDING
FROM assigned a
LEFT JOIN attributed l ON l.UUID_PAYMENT = a.UUID_PAYMENT
                      AND l.UUID_FACTURA = a.UUID_FACTURA
                      AND l.TIPUS_MOVIMENT = a.TIPUS_MOVIMENT
WHERE l.UUID_PAYMENT IS NULL OR a.EXPECTED <> l.ACTUAL
UNION ALL
SELECT l.UUID_PAYMENT, l.UUID_FACTURA, l.TIPUS_MOVIMENT,
       0.00 AS EXPECTED, l.ACTUAL, l.LOT_COUNT,
       'LOTS_WITHOUT_MATCHING_ALLOCATION' AS FINDING
FROM attributed l
LEFT JOIN assigned a ON a.UUID_PAYMENT = l.UUID_PAYMENT
                    AND a.UUID_FACTURA = l.UUID_FACTURA
                    AND a.TIPUS_MOVIMENT = l.TIPUS_MOVIMENT
WHERE a.UUID_PAYMENT IS NULL
ORDER BY UUID_PAYMENT, UUID_FACTURA, FINDING;

-- C. A confirmed external receipt cannot claim the same line and
-- enrollment twice. Repeated payment_allocation rows may be legitimate,
-- but repeated EXTERNAL_ALLOCATION lots for one exact key are not.
SELECT m.UUID_PAYMENT, m.UUID_FACTURA, m.ID_FACTURA_LINIA,
       m.ID_INSC_DESTI, COUNT(*) AS LOTS,
       SUM(m.IMPORT) AS AMOUNT_CLAIMED
FROM enrollment_fund_movement m
WHERE m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
GROUP BY m.UUID_PAYMENT, m.UUID_FACTURA, m.ID_FACTURA_LINIA,
         m.ID_INSC_DESTI
HAVING LOTS > 1
ORDER BY m.UUID_PAYMENT, m.UUID_FACTURA;

-- D. External and compensation lots must have a real invoice line
-- belonging to that invoice and a proven inscription link. A line whose
-- SOURCE_TYPE is not INSCRIPCIO needs an exact fact_rels record.
SELECT m.UUID_MOVEMENT, m.UUID_PAYMENT, m.UUID_FACTURA,
       m.ID_FACTURA_LINIA, m.ID_INSC_DESTI,
       fl.UUID_FACTURA AS REAL_LINE_INVOICE,
       fl.SOURCE_TYPE AS REAL_LINE_SOURCE, fl.SOURCE_ID AS REAL_LINE_SOURCE_ID
FROM enrollment_fund_movement m
LEFT JOIN factura_linia fl ON fl.ID = m.ID_FACTURA_LINIA
WHERE m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION')
  AND (
      m.ID_INSC_DESTI IS NULL OR m.ID_INSC_DESTI <= 0
      OR fl.ID IS NULL OR fl.UUID_FACTURA <> m.UUID_FACTURA
      OR NOT (
          (UPPER(COALESCE(fl.SOURCE_TYPE, '')) = 'INSCRIPCIO'
           AND fl.SOURCE_ID = m.ID_INSC_DESTI)
          OR EXISTS (
              SELECT 1 FROM fact_rels r
              WHERE r.UUID_FACTURA = m.UUID_FACTURA
                AND r.ID_FACTURA_LINIA = m.ID_FACTURA_LINIA
                AND UPPER(r.SOURCE_TYPE) = 'INSCRIPCIO'
                AND r.SOURCE_ID = m.ID_INSC_DESTI
          )
      )
  )
ORDER BY m.UUID_PAYMENT, m.UUID_MOVEMENT;

-- E. Lifecycle lots must point to confirmed payment of the matching
-- economic type. This also flags REFUND_EXIT without source inscription.
SELECT m.UUID_MOVEMENT, m.UUID_PAYMENT, m.UUID_FACTURA,
       m.MOVEMENT_TYPE, m.IMPORT, m.ID_INSC_ORIGEN, m.ID_INSC_DESTI,
       p.ESTAT, p.TIPUS_MOVIMENT
FROM enrollment_fund_movement m
LEFT JOIN payment_transaction p ON p.UUID_PAYMENT = m.UUID_PAYMENT
WHERE m.MOVEMENT_TYPE IN (
    'EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION', 'REFUND_EXIT'
)
AND (
    p.UUID_PAYMENT IS NULL OR p.ESTAT <> 'CONFIRMED'
    OR p.TIPUS_MOVIMENT <> CASE m.MOVEMENT_TYPE
        WHEN 'EXTERNAL_ALLOCATION' THEN 'CHARGE'
        WHEN 'COMPENSATION_ALLOCATION' THEN 'COMPENSATION'
        WHEN 'REFUND_EXIT' THEN 'REFUND'
    END
    OR m.IMPORT <= 0
    OR (m.MOVEMENT_TYPE = 'REFUND_EXIT'
        AND (m.ID_INSC_ORIGEN IS NULL OR m.ID_INSC_ORIGEN <= 0
             OR m.ID_INSC_DESTI IS NOT NULL))
    OR (m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION')
        AND m.ID_INSC_ORIGEN IS NOT NULL)
)
ORDER BY m.UUID_PAYMENT, m.UUID_MOVEMENT;

-- F. Net funds per inscription, after excluding reversed movements,
-- as defined in EnrollmentFundMovementRepository::availableAmountForInscription.
-- Negative totals indicate funds exited/transferred more than recorded.
WITH active AS (
    SELECT m.ID_INSC_ORIGEN, m.ID_INSC_DESTI,
           m.MOVEMENT_TYPE, m.IMPORT
    FROM enrollment_fund_movement m
    WHERE m.MOVEMENT_TYPE <> 'REVERSAL'
      AND NOT EXISTS (
          SELECT 1 FROM enrollment_fund_movement r
          WHERE r.MOVEMENT_TYPE = 'REVERSAL'
            AND r.REVERSES_UUID_MOVEMENT = m.UUID_MOVEMENT
      )
), deltas AS (
    SELECT ID_INSC_DESTI AS ID_INSC, IMPORT AS DELTA
    FROM active
    WHERE MOVEMENT_TYPE IN (
        'EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION', 'INTERNAL_TRANSFER'
    ) AND ID_INSC_DESTI IS NOT NULL
    UNION ALL
    SELECT ID_INSC_ORIGEN, -IMPORT
    FROM active
    WHERE MOVEMENT_TYPE IN (
        'INTERNAL_TRANSFER', 'REFUND_EXIT', 'CREDIT_CREATE', 'NON_RETURN_EXIT'
    ) AND ID_INSC_ORIGEN IS NOT NULL
)
SELECT ID_INSC, SUM(DELTA) AS NET_AVAILABLE
FROM deltas
GROUP BY ID_INSC
HAVING NET_AVAILABLE < 0
ORDER BY ID_INSC;

-- G. A movement can only be reversed once. Multiple REVERSAL records
-- against one original movement can conceal duplicate lifecycle effects.
SELECT REVERSES_UUID_MOVEMENT, COUNT(*) AS REVERSALS
FROM enrollment_fund_movement
WHERE MOVEMENT_TYPE = 'REVERSAL'
GROUP BY REVERSES_UUID_MOVEMENT
HAVING REVERSES_UUID_MOVEMENT IS NULL OR REVERSALS > 1
ORDER BY REVERSES_UUID_MOVEMENT;

-- H. Reversal must reference a real, non-reversal original movement.
SELECT r.UUID_MOVEMENT, r.REVERSES_UUID_MOVEMENT
FROM enrollment_fund_movement r
LEFT JOIN enrollment_fund_movement original
  ON original.UUID_MOVEMENT = r.REVERSES_UUID_MOVEMENT
WHERE r.MOVEMENT_TYPE = 'REVERSAL'
  AND (original.UUID_MOVEMENT IS NULL OR original.MOVEMENT_TYPE = 'REVERSAL')
ORDER BY r.UUID_MOVEMENT;
