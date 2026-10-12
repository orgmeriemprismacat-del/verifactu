-- UC-006 / PACK-GRUP manual original receipts; MySQL 8; SELECT only.
-- Run through phpMyAdmin on the selected SIF database after deploying schema.
-- No migration/backfill, no bank calls, no original evidence references in output.
-- This checks original receipt attribution, not complete descendant provenance.
WITH manual_receipts AS (
    SELECT UUID_PAYMENT, IMPORT, TIPUS_MOVIMENT, ESTAT, DATA_MOVIMENT, IDPAG
    FROM payment_transaction
    WHERE LOCATE('MANUAL_SHARED|', IDEMPOTENCY_KEY) = 1
),
invoice_totals AS (
    SELECT pa.UUID_PAYMENT, SUM(pa.IMPORT_ASSIGNAT) AS ALLOCATED,
           COUNT(*) AS ALLOCATION_COUNT
    FROM payment_allocation pa
    JOIN manual_receipts p ON p.UUID_PAYMENT = pa.UUID_PAYMENT
    GROUP BY pa.UUID_PAYMENT
),
original_lots AS (
    SELECT m.UUID_PAYMENT, SUM(m.IMPORT) AS ORIGINAL_AMOUNT,
           COUNT(*) AS LOT_COUNT,
           SUM(CASE WHEN
               m.IMPORT <= 0 OR m.ID_FACTURA_LINIA IS NULL
               OR m.ID_INSC_DESTI IS NULL OR m.ID_INSC_DESTI <= 0
               OR m.UUID_OPERATION IS NULL OR co.UUID_OPERATION IS NULL
               OR o.UUID_MOVEMENT IS NULL
               OR COALESCE(o.SOURCE_TYPE, '') NOT IN ('PACK', 'GRUP')
               OR COALESCE(o.SOURCE_TYPE, '') <> COALESCE(co.PRODUCT_TYPE, '')
               OR COALESCE(o.PAYER_TYPE, '') NOT IN ('PERSON', 'ENTITY')
               OR COALESCE(o.FUND_OWNER_TYPE, '') NOT IN ('PERSON', 'ENTITY')
               OR LENGTH(TRIM(COALESCE(o.PAYER_REF, ''))) = 0
               OR LENGTH(TRIM(COALESCE(o.FUND_OWNER_REF, ''))) = 0
               OR LENGTH(TRIM(COALESCE(o.EVIDENCE_REF, ''))) = 0
               OR CASE WHEN o.PAYER_TYPE = o.FUND_OWNER_TYPE
                             AND o.PAYER_REF = o.FUND_OWNER_REF
                       THEN COALESCE(o.OWNERSHIP_BASIS, '') <> 'DIRECT'
                       ELSE COALESCE(o.OWNERSHIP_BASIS, '') NOT IN ('THIRD_PARTY', 'ASSIGNMENT')
                  END
               THEN 1 ELSE 0 END) AS INVALID_ORIGINAL_OWNERSHIP
    FROM enrollment_fund_movement m
    JOIN manual_receipts p ON p.UUID_PAYMENT = m.UUID_PAYMENT
    LEFT JOIN shared_receipt_fund_ownership o
      ON o.UUID_MOVEMENT = m.UUID_MOVEMENT AND o.UUID_PAYMENT = m.UUID_PAYMENT
    LEFT JOIN commercial_operation co ON co.UUID_OPERATION = m.UUID_OPERATION
    WHERE m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
    GROUP BY m.UUID_PAYMENT
)
SELECT p.UUID_PAYMENT, p.TIPUS_MOVIMENT, p.ESTAT, p.DATA_MOVIMENT,
       p.IMPORT AS PAYMENT_AMOUNT,
       COALESCE(a.ALLOCATED, 0.00) AS INVOICE_AMOUNT,
       COALESCE(l.ORIGINAL_AMOUNT, 0.00) AS ORIGINAL_LOT_AMOUNT,
       COALESCE(a.ALLOCATION_COUNT, 0) AS ALLOCATION_COUNT,
       COALESCE(l.LOT_COUNT, 0) AS ORIGINAL_LOT_COUNT,
       COALESCE(l.INVALID_ORIGINAL_OWNERSHIP, 0) AS INVALID_ORIGINAL_OWNERSHIP,
       CASE WHEN p.TIPUS_MOVIMENT = 'CHARGE' AND p.ESTAT = 'CONFIRMED'
                 AND p.IMPORT > 0 AND p.DATA_MOVIMENT IS NOT NULL
                 AND p.IMPORT = a.ALLOCATED AND p.IMPORT = l.ORIGINAL_AMOUNT
                 AND l.LOT_COUNT > 0 AND l.INVALID_ORIGINAL_OWNERSHIP = 0
            THEN 'ORIGINAL_TOTALS_CONSISTENT'
            ELSE 'REVIEW_REQUIRED'
       END AS ORIGINAL_RECEIPT_CHECK
FROM manual_receipts p
LEFT JOIN invoice_totals a ON a.UUID_PAYMENT = p.UUID_PAYMENT
LEFT JOIN original_lots l ON l.UUID_PAYMENT = p.UUID_PAYMENT
ORDER BY p.UUID_PAYMENT;
