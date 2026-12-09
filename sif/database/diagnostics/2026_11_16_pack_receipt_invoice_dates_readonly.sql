-- PACK / sif_dev: SELECT-only audit of one Redsys order.
-- Replace the marker with the real DS_ORDER, without a NIF, card number or token.
-- The queries do NOT create/reissue an invoice, modify fiscal ALTA/AEAT/PDF,
-- update WEB, or mark a payment as settled.
-- DATA_MOVIMENT = verified/recorded charge timestamp.
-- DATA_PAGAMENT = full cash settlement of that invoice (NULL for partial).
-- DATA_OPERACIO = distinct fiscal event date: NULL requires classification,
-- NOT an automatic copy of the date of payment.
SET @pack_ds_order = 'REPLACE_WITH_DS_ORDER';

-- 1. Signed callback, recorded money, invoice allocation, and immutable ALTA.
-- One row per original payment allocation: a receipt can pay several invoices.
SELECT
    i.DS_ORDER,
    i.IDPAG,
    i.STATUS AS INTENT_STATUS,
    n.STATUS AS NOTIFICATION_STATUS,
    n.SIGNATURE_VALID,
    n.RESPONSE_CODE,
    q.STATUS AS CALLBACK_WORKER_STATUS,
    q.ATTEMPTS AS CALLBACK_WORKER_ATTEMPTS,
    q.PROCESSED_AT AS CALLBACK_WORKER_PROCESSED_AT,
    p.UUID_PAYMENT,
    p.ESTAT AS PAYMENT_STATUS,
    p.IMPORT AS RECEIPT_AMOUNT,
    p.DATA_MOVIMENT,
    a.UUID_FACTURA AS ALLOCATED_INVOICE_UUID,
    a.IMPORT_ASSIGNAT,
    f.NUM_VISIBLE,
    f.CREATED_BY AS FISCAL_ISSUER_ROUTE,
    f.DATA_EMISSIO,
    f.DATA_OPERACIO,
    f.DATA_PAGAMENT,
    f.ESTAT_FACTURA,
    f.ESTAT_COBRAMENT,
    f.ESTAT_AEAT,
    JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.invoice.operation_date'))
        AS FROZEN_ALTA_OPERATION_DATE,
    JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.aeat.record.FechaOperacion'))
        AS FROZEN_AEAT_OPERATION_DATE,
    CASE
        WHEN n.ID IS NULL THEN 'NO_CALLBACK'
        WHEN n.STATUS <> 'VALIDATED' OR n.SIGNATURE_VALID <> 1 THEN 'CALLBACK_NOT_VALIDATED'
        WHEN p.UUID_PAYMENT IS NULL THEN 'NO_SIF_CHARGE_YET'
        WHEN p.ESTAT <> 'CONFIRMED' THEN 'SIF_CHARGE_NOT_CONFIRMED'
        WHEN a.UUID_FACTURA IS NULL THEN 'CHARGE_WITHOUT_INVOICE_ALLOCATION'
        WHEN f.UUID_FACTURA IS NULL THEN 'ALLOCATION_WITHOUT_INVOICE'
        ELSE 'ALLOCATED'
    END AS PAYMENT_INVOICE_LINK,
    CASE
        WHEN f.UUID_FACTURA IS NULL THEN 'NO_INVOICE'
        WHEN fr.ID IS NULL THEN 'NO_IMMUTABLE_ALTA'
        WHEN f.DATA_OPERACIO IS NULL
          AND JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.invoice.operation_date') IS NULL
          THEN 'UNCLASSIFIED_OR_SAME_DAY_NOT_PROVEN'
        WHEN DATE(f.DATA_OPERACIO) =
          JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.invoice.operation_date'))
          THEN 'PERSISTED_DATE_MATCHES_IMMUTABLE_ALTA'
        ELSE 'FROZEN_OPERATION_DATE_DIVERGENCE'
    END AS FISCAL_DATE_DIAGNOSIS
FROM redsys_payment_intent AS i
LEFT JOIN redsys_notifications AS n
    ON n.DS_ORDER = i.DS_ORDER
LEFT JOIN redsys_callback_queue AS q
    ON q.NOTIFICATION_ID = n.ID
   AND q.UUID_INTENT = i.UUID_INTENT
LEFT JOIN payment_transaction AS p
    ON p.DS_ORDER = i.DS_ORDER
   AND p.TIPUS_MOVIMENT = 'CHARGE'
LEFT JOIN payment_allocation AS a
    ON a.UUID_PAYMENT = p.UUID_PAYMENT
LEFT JOIN factura AS f
    ON f.UUID_FACTURA = a.UUID_FACTURA
LEFT JOIN factura_registres AS fr
    ON fr.ID = (
        SELECT fr2.ID
        FROM factura_registres AS fr2
        WHERE fr2.UUID_FACTURA = f.UUID_FACTURA
          AND fr2.TIPUS_REGISTRE = 'ALTA'
        ORDER BY fr2.FISCAL_ORDER, fr2.ID
        LIMIT 1
    )
WHERE i.SOURCE_TYPE = 'PACK'
  AND i.DS_ORDER = @pack_ds_order
ORDER BY a.UUID_FACTURA, a.ID
LIMIT 100;

-- 2. Distinguish a missing CHARGE from missing payment allocations.
SELECT
    i.DS_ORDER,
    i.IDPAG,
    COUNT(DISTINCT p.UUID_PAYMENT) AS SIF_CHARGE_COUNT,
    COUNT(a.UUID_FACTURA) AS INVOICE_ALLOCATION_COUNT,
    COUNT(DISTINCT a.UUID_FACTURA) AS DISTINCT_INVOICES_PAID,
    COALESCE(SUM(a.IMPORT_ASSIGNAT), 0) AS TOTAL_ALLOCATED,
    MAX(p.DATA_MOVIMENT) AS RECORDED_MOVEMENT_DATE
FROM redsys_payment_intent AS i
LEFT JOIN payment_transaction AS p
    ON p.DS_ORDER = i.DS_ORDER
   AND p.TIPUS_MOVIMENT = 'CHARGE'
LEFT JOIN payment_allocation AS a
    ON a.UUID_PAYMENT = p.UUID_PAYMENT
WHERE i.SOURCE_TYPE = 'PACK'
  AND i.DS_ORDER = @pack_ds_order
GROUP BY i.DS_ORDER, i.IDPAG;

 
-- 3. UC-088 scoped recipient: a successful SIF COMMIT can precede a failed
-- postcommit WEB projection, leaving the CALLBACK worker in RETRY.
-- Read the bounded LAST_ERROR only on a trusted internal SQL console. It may
-- contain environment identifiers; redact sensitive content before sharing.
-- Never change STATUS, replay a Redsys charge, or UPDATE fiscal records here.
SELECT
    i.SOURCE_TYPE,
    i.DS_ORDER,
    i.IDPAG,
    n.STATUS AS NOTIFICATION_STATUS,
    q.STATUS AS WORKER_STATUS,
    q.ATTEMPTS,
    q.AVAILABLE_AT AS NEXT_ATTEMPT_AT,
    q.PROCESSED_AT,
    LEFT(q.LAST_ERROR, 500) AS LAST_WORKER_ERROR,
    sr.STATUS AS RECIPIENT_REQUEST_STATUS,
    sr.UUID_PAYMENT AS RECIPIENT_REQUEST_PAYMENT,
    CASE
        WHEN sr.STATUS = 'SETTLED'
             AND q.STATUS IN ('RETRY', 'INCIDENT', 'PROCESSING')
            THEN 'SIF_SETTLED_WORKER_NOT_TERMINAL_INSPECT_POSTCOMMIT'
        WHEN sr.STATUS = 'SETTLED' AND q.STATUS = 'PROCESSED'
            THEN 'SIF_SETTLED_WORKER_PROCESSED'
        WHEN sr.STATUS IS NULL THEN 'NOT_SCOPED_OR_REQUEST_MISSING'
        ELSE 'INSPECT_SCOPED_REQUEST_AND_WORKER'
    END AS RECOVERY_STAGE
FROM redsys_payment_intent AS i
LEFT JOIN redsys_notifications AS n
    ON n.DS_ORDER = i.DS_ORDER
LEFT JOIN redsys_callback_queue AS q
    ON q.NOTIFICATION_ID = n.ID
   AND q.UUID_INTENT = i.UUID_INTENT
LEFT JOIN shared_recipient_payment_request AS sr
    ON sr.DS_ORDER = i.DS_ORDER
   AND sr.UUID_INTENT = i.UUID_INTENT
WHERE i.SOURCE_TYPE = 'PACK'
  AND i.DS_ORDER = @pack_ds_order
LIMIT 5;
