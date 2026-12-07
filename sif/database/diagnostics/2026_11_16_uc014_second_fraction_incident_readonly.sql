-- PAY-DEV / UC-014 -- 16/11/2026 -- ONLY SELECT -- select sif_dev in phpMyAdmin.
-- Signed second installment, approved Redsys, queue INCIDENT:
-- DS_ORDER 837771993415, SOURCE_ID 125374, IDPAG 2000074, 10.00 EUR.
-- Earlier confirmed receipt 437501748788 -> A2026/2942, 10.00 EUR.
-- Do not mutate bank callback, queue, invoices, invoice coverage or payments.
--
-- This locates the exact branch in CommercialCourseInvoiceCoverageRepository:
-- (a) covered_amount <= 0, or (b) old coverage NIF != current billing NIF.
-- Compare NIFs by equality only; the report intentionally does NOT disclose them.

SELECT
    i.DS_ORDER,
    i.SOURCE_ID AS ID_INSC,
    i.IDPAG,
    n.STATUS AS REDSYS_STATUS,
    n.RESPONSE_CODE,
    n.SIGNATURE_VALID,
    q.ID AS QUEUE_ID,
    q.STATUS AS QUEUE_STATUS,
    q.ATTEMPTS,
    q.LAST_ERROR,
    c.UUID_FACTURA AS PREVIOUS_INVOICE_UUID,
    f.NUM_VISIBLE AS PREVIOUS_INVOICE_NUMBER,
    c.COVERED_AMOUNT,
    f.TOTAL AS PREVIOUS_INVOICE_TOTAL,
    COALESCE((
        SELECT SUM(pa.IMPORT_ASSIGNAT)
        FROM payment_allocation pa
        JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
        WHERE pa.UUID_FACTURA = c.UUID_FACTURA
          AND pt.ESTAT = 'CONFIRMED'
          AND pt.TIPUS_MOVIMENT = 'CHARGE'
    ), 0) AS PREVIOUS_CONFIRMED_CHARGES,
    CASE
        WHEN c.UUID_FACTURA IS NULL THEN 'NO_COVERAGE_ROW'
        WHEN c.COVERED_AMOUNT <= 0 THEN 'INVALID_NONPOSITIVE_COVERAGE'
        ELSE 'POSITIVE_COVERAGE'
    END AS COVERAGE_DIAGNOSIS,
    CASE
        WHEN c.UUID_FACTURA IS NULL THEN 'NO_COVERAGE_ROW'
        WHEN BINARY c.BILLING_NIF_CIF = BINARY f.BILLING_NIF_CIF
            THEN 'OLD_LEDGER_MATCHES_OLD_INVOICE'
        ELSE 'OLD_LEDGER_MISMATCH'
    END AS OLD_INVOICE_IDENTITY,
    CASE
        WHEN JSON_UNQUOTE(JSON_EXTRACT(i.SNAPSHOT_JSON, '$.confirmed_billing.nif')) IS NULL
            THEN 'NEW_INTENT_HAS_NO_CONFIRMED_NIF'
        WHEN BINARY c.BILLING_NIF_CIF = BINARY JSON_UNQUOTE(
            JSON_EXTRACT(i.SNAPSHOT_JSON, '$.confirmed_billing.nif')
        ) THEN 'SAME_RECIPIENT_AS_OLD'
        ELSE 'DIFFERENT_RECIPIENT_FROM_OLD'
    END AS NEW_VS_OLD_RECIPIENT
FROM redsys_payment_intent i
LEFT JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
LEFT JOIN redsys_callback_queue q ON q.NOTIFICATION_ID = n.ID
    AND q.UUID_INTENT = i.UUID_INTENT
LEFT JOIN commercial_course_invoice_coverage c
    ON c.SOURCE_TYPE = 'CURS' AND c.SOURCE_ID = i.SOURCE_ID
LEFT JOIN factura f ON f.UUID_FACTURA = c.UUID_FACTURA
WHERE BINARY i.DS_ORDER = BINARY '837771993415'
ORDER BY c.UUID_FACTURA;

-- Current monetary persistence must remain empty until an authorized
-- exact-DS_ORDER reconciliation/settlement has succeeded.
SELECT
    DS_ORDER, UUID_PAYMENT, ESTAT, TIPUS_MOVIMENT, IMPORT
FROM payment_transaction
WHERE BINARY DS_ORDER = BINARY '837771993415';
