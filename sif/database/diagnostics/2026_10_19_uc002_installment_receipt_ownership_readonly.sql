-- UC-002 / UC-023 · READ ONLY, MySQL 8 diagnostic (19/10/2026).
-- NEVER run this as a migration. Execute against the intended SIF schema with
-- SELECT-only credentials after checking the actual environment and privileges.
-- No CHARGE, backfill, invoice, refund, transfer, flag or SMTP is authorized.
-- A returned row means REVIEW, not automatic correction of historical data.
--
-- In main@2e896a69, PaymentPayloadValidator recognizes INSTALLMENT_PAYMENT
-- after UPPER(TRIM()), while PaymentRepository tested exact uppercase text.
-- PR #929 fixes the repository ONLY IN ITS BRANCH; this inventory tests data,
-- not whether that code is merged or a deployment was performed.

-- Q1. Case, padding or other byte differences that normalized PHP may treat
-- as INSTALLMENT_PAYMENT but the old exact comparison skipped. HEX() gives
-- a byte-exact string check even on case-insensitive MySQL collations.
SELECT pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.TIPUS_ASSIGNACIO, pt.ESTAT
FROM payment_allocation AS pa
JOIN payment_transaction AS pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
WHERE UPPER(TRIM(pa.TIPUS_ASSIGNACIO)) = 'INSTALLMENT_PAYMENT'
  AND HEX(pa.TIPUS_ASSIGNACIO) <> HEX('INSTALLMENT_PAYMENT')
ORDER BY pa.UUID_PAYMENT, pa.UUID_FACTURA;

-- Q2. Confirmed installment entries that cannot prove the required single
-- source fund lot belonging to a DIRECT INSCRIPCIO fiscal origin. This also
-- flags an unexpected movement type. This is a conservative reconciliation
-- list: it does NOT authorize backfilling or silently changing a receipt.
SELECT pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.TIPUS_ASSIGNACIO,
       pa.IMPORT_ASSIGNAT, pt.ESTAT, pt.TIPUS_MOVIMENT
FROM payment_allocation AS pa
JOIN payment_transaction AS pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
WHERE UPPER(TRIM(pa.TIPUS_ASSIGNACIO)) = 'INSTALLMENT_PAYMENT'
  AND pt.ESTAT = 'CONFIRMED'
  AND (
      pt.TIPUS_MOVIMENT <> 'CHARGE'
      OR (SELECT COUNT(*) FROM payment_allocation AS pa2
          WHERE pa2.UUID_PAYMENT = pa.UUID_PAYMENT) <> 1
      OR (SELECT COUNT(*) FROM enrollment_fund_movement AS m2
          WHERE m2.UUID_PAYMENT = pa.UUID_PAYMENT
            AND m2.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION') <> 1
      OR NOT EXISTS (
          SELECT 1
          FROM enrollment_fund_movement AS m
          JOIN fact_rels AS fr
            ON fr.UUID_FACTURA = pa.UUID_FACTURA
           AND fr.SOURCE_TYPE = 'INSCRIPCIO'
           AND fr.RELATION_TYPE = 'ORIGIN'
           AND fr.SOURCE_ID = m.ID_INSC_DESTI
          WHERE m.UUID_PAYMENT = pa.UUID_PAYMENT
            AND m.UUID_FACTURA = pa.UUID_FACTURA
            AND m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
            AND m.ID_INSC_DESTI IS NOT NULL
            AND m.IMPORT = pa.IMPORT_ASSIGNAT
      )
  )
ORDER BY pa.UUID_PAYMENT, pa.UUID_FACTURA;
