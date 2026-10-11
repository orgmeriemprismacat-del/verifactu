-- UC-016 / post-#655: inspect historical FIRST partial GRUP Redsys intents.
-- ONLY READS. MySQL 8, SIF schema. No DDL, UPDATE, refund, cancellation, or reissue.
-- Run on sif_test/sif_dev before enabling new GROUP settlement.
-- No rows is NOT sufficient for GO without checking real Redsys/preproduction.

SELECT
    i.UUID_INTENT,
    i.DS_ORDER,
    i.IDPAG,
    i.SOURCE_ID,
    i.EXPECTED_AMOUNT AS RECEIPT_AMOUNT,
    o.NET_AMOUNT AS COMMERCIAL_TOTAL,
    o.UUID_OPERATION,
    o.UUID_FACTURA AS LINKED_FULL_INVOICE,
    i.STATUS AS INTENT_STATUS,
    n.STATUS AS NOTIFICATION_STATUS,
    n.RESPONSE_CODE AS NOTIFICATION_CODE
FROM redsys_payment_intent AS i
JOIN commercial_operation AS o
  ON o.UUID_OPERATION = JSON_UNQUOTE(JSON_EXTRACT(i.SNAPSHOT_JSON, '$.operation.uuid'))
LEFT JOIN redsys_notifications AS n
  ON n.DS_ORDER = i.DS_ORDER
WHERE i.SOURCE_TYPE = 'GRUP'
  AND o.SOURCE_TYPE = 'GRUP_INVOICE'
  AND o.UUID_FACTURA IS NULL
  AND i.EXPECTED_AMOUNT < o.NET_AMOUNT
ORDER BY i.DS_ORDER;

-- Interpretation:
-- VALIDATED notification: financial receipt MAY have reached Redsys; inspect
-- DS_ORDER against signed notification and payment ledger before any remedy.
-- No validated notification: intent can still be pending externally; verify
-- expiration and gateway status; do not infer no payment from SIF alone.
-- NEVER fabricate CHARGE, issue the full invoice, or refund solely from this
-- report. Route each discrepancy to the approved incident/reconciliation flow.
