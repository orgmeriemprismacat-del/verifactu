-- UC-015/016 PACK/GRUP: diagnostics read-only for phpMyAdmin / MySQL 8.
-- Run ONLY in sif_dev or sif_test after deploying code and applying reviewed
-- migrations. Never modify main fiscal ledger or set activation flags here.
-- Expected result of anomaly queries: zero rows. Transitional VALIDATED
-- receipts with no payment may require normal worker retry rather than a bug.
-- This file contains SELECT statements only; no DDL/DML or session changes.

-- 1. Confirmed bank callbacks with no SIF payment_transaction.
SELECT i.SOURCE_TYPE, i.IDPAG, i.DS_ORDER, n.STATUS AS CALLBACK_STATUS,
       i.STATUS AS INTENT_STATUS, i.EXPECTED_AMOUNT, n.IMPORT AS REDSYS_AMOUNT
FROM redsys_payment_intent i
JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
LEFT JOIN payment_transaction pt ON pt.DS_ORDER = i.DS_ORDER
WHERE i.SOURCE_TYPE IN ('PACK', 'GRUP')
  AND n.STATUS = 'VALIDATED'
  AND pt.UUID_PAYMENT IS NULL
ORDER BY i.DS_ORDER;

-- 2. Same DS_ORDER attached to multiple economic charges.
SELECT pt.DS_ORDER, COUNT(*) AS CHARGES,
       COUNT(DISTINCT pt.UUID_PAYMENT) AS DISTINCT_PAYMENTS,
       SUM(pt.IMPORT) AS TOTAL_RECORDED
FROM payment_transaction pt
WHERE pt.DS_ORDER IS NOT NULL AND pt.DS_ORDER <> ''
  AND pt.TIPUS_MOVIMENT = 'CHARGE'
  AND pt.SOURCE_CHANNEL = 'REDSYS'
GROUP BY pt.DS_ORDER
HAVING COUNT(*) > 1
ORDER BY pt.DS_ORDER;

-- 3. Charge amount does not exactly equal all its invoice allocations.
SELECT pt.UUID_PAYMENT, pt.DS_ORDER, pt.IDPAG, pt.IMPORT AS CHARGE_AMOUNT,
       COALESCE(SUM(pa.IMPORT_ASSIGNAT), 0.00) AS ALLOCATED_AMOUNT,
       COUNT(pa.UUID_FACTURA) AS INVOICE_ALLOCATIONS
FROM payment_transaction pt
JOIN redsys_payment_intent i ON i.DS_ORDER = pt.DS_ORDER
LEFT JOIN payment_allocation pa ON pa.UUID_PAYMENT = pt.UUID_PAYMENT
WHERE i.SOURCE_TYPE IN ('PACK', 'GRUP')
  AND pt.TIPUS_MOVIMENT = 'CHARGE'
GROUP BY pt.UUID_PAYMENT, pt.DS_ORDER, pt.IDPAG, pt.IMPORT
HAVING pt.IMPORT <> COALESCE(SUM(pa.IMPORT_ASSIGNAT), 0.00)
    OR COUNT(pa.UUID_FACTURA) = 0
ORDER BY pt.DS_ORDER;

-- 4. Recorded receipt does not equal its external enrollment funds.
SELECT pt.UUID_PAYMENT, pt.DS_ORDER, pt.IMPORT AS CHARGE_AMOUNT,
       COALESCE(SUM(fm.IMPORT), 0.00) AS FUND_AMOUNT,
       COUNT(fm.UUID_MOVEMENT) AS LOTS
FROM payment_transaction pt
JOIN redsys_payment_intent i ON i.DS_ORDER = pt.DS_ORDER
LEFT JOIN enrollment_fund_movement fm
  ON fm.UUID_PAYMENT = pt.UUID_PAYMENT
 AND fm.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
WHERE i.SOURCE_TYPE IN ('PACK', 'GRUP')
  AND pt.TIPUS_MOVIMENT = 'CHARGE'
GROUP BY pt.UUID_PAYMENT, pt.DS_ORDER, pt.IMPORT
HAVING pt.IMPORT <> COALESCE(SUM(fm.IMPORT), 0.00)
    OR COUNT(fm.UUID_MOVEMENT) = 0
ORDER BY pt.DS_ORDER;

-- 5. Fund lot missing immutable ownership evidence or attached elsewhere.
SELECT pt.DS_ORDER, fm.UUID_PAYMENT, fm.UUID_MOVEMENT,
       fm.ID_INSC_ORIGEN, fm.ID_INSC_DESTI, fm.IMPORT AS LOT_AMOUNT,
       o.PAYER_TYPE, o.PAYER_REF, o.EVIDENCE_REF
FROM enrollment_fund_movement fm
JOIN payment_transaction pt ON pt.UUID_PAYMENT = fm.UUID_PAYMENT
JOIN redsys_payment_intent i ON i.DS_ORDER = pt.DS_ORDER
LEFT JOIN shared_receipt_fund_ownership o
  ON o.UUID_MOVEMENT = fm.UUID_MOVEMENT
 AND o.UUID_PAYMENT = fm.UUID_PAYMENT
WHERE i.SOURCE_TYPE IN ('PACK', 'GRUP')
  AND fm.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
  AND (o.UUID_MOVEMENT IS NULL OR o.PAYER_REF IS NULL OR o.PAYER_REF = '')
ORDER BY pt.DS_ORDER, fm.UUID_MOVEMENT;

-- 6. One Redsys payment with conflicting declared/recorded operational payers.
SELECT pt.DS_ORDER, pt.UUID_PAYMENT,
       COUNT(DISTINCT CONCAT(o.PAYER_TYPE, ':', o.PAYER_REF)) AS DISTINCT_PAYERS,
       COUNT(*) AS LOTS
FROM shared_receipt_fund_ownership o
JOIN payment_transaction pt ON pt.UUID_PAYMENT = o.UUID_PAYMENT
JOIN redsys_payment_intent i ON i.DS_ORDER = pt.DS_ORDER
WHERE i.SOURCE_TYPE IN ('PACK', 'GRUP')
GROUP BY pt.DS_ORDER, pt.UUID_PAYMENT
HAVING COUNT(DISTINCT CONCAT(o.PAYER_TYPE, ':', o.PAYER_REF)) <> 1
ORDER BY pt.DS_ORDER;
