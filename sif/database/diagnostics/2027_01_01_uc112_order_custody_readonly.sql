-- UC112: contrast privat i de només lectura d'una DS_ORDER concreta.
-- Seleccioneu factures (PROD) o sif_dev (DEV) a phpMyAdmin.
-- Substituir el valor de mostra per la comanda real; no compartir snapshots.
-- SET només afecta aquesta connexió MySQL. Cap canvi persistent.
SET @uc112_order = '000000000000';

WITH scoped AS (
    SELECT i.UUID_INTENT, i.DS_ORDER, i.IDPAG, i.SOURCE_TYPE, i.SOURCE_ID,
           i.EXPECTED_AMOUNT, i.CURRENCY, i.TERMINAL, i.STATUS,
           i.CREATED_AT, i.EXPIRES_AT,
           (SELECT COUNT(*) FROM commercial_operation o WHERE o.UUID_INTENT=i.UUID_INTENT) AS OWNERS,
           (SELECT COUNT(*) FROM commercial_operation o WHERE o.UUID_INTENT=i.UUID_INTENT AND o.STATUS='INTENT_CREATED' AND o.UUID_FACTURA IS NULL AND o.UUID_PAYMENT IS NULL) AS UNBILLED_OWNERS,
           (SELECT COUNT(*) FROM redsys_notifications n WHERE n.DS_ORDER=i.DS_ORDER) AS NOTIFICATIONS,
           (SELECT COUNT(*) FROM redsys_signed_callback_evidence e WHERE e.DS_ORDER=i.DS_ORDER) AS SIGNED_EVIDENCE,
           (SELECT COUNT(*) FROM payment_transaction p WHERE p.DS_ORDER=i.DS_ORDER) AS PAYMENTS,
           (SELECT COUNT(*) FROM redsys_callback_queue q WHERE q.UUID_INTENT=i.UUID_INTENT) AS QUEUE_ROWS,
           (SELECT COUNT(*) FROM payment_external_receipt_claim c WHERE c.RECEIPT_KEY=CONCAT('DS_ORDER|',i.DS_ORDER)) AS CLAIMS,
           (SELECT COUNT(*) FROM course_payment_fiscal_link f WHERE f.DS_ORDER=i.DS_ORDER) AS FISCAL_LINKS,
           (SELECT COUNT(*) FROM redsys_verified_intent_retirement r WHERE r.UUID_INTENT=i.UUID_INTENT OR r.DS_ORDER=i.DS_ORDER) AS RETIREMENTS,
           (SELECT COUNT(*) FROM redsys_payment_intent_revocation v WHERE v.UUID_INTENT=i.UUID_INTENT) AS REVOCATIONS
    FROM redsys_payment_intent i
    WHERE i.DS_ORDER=@uc112_order AND HEX(i.DS_ORDER)=HEX(@uc112_order)
)
SELECT scoped.*, UTC_TIMESTAMP() AS NOW_UTC,
       CASE
         WHEN SOURCE_TYPE NOT IN ('CURS','PACK','GRUP','USOC_ALUMNE','REGAL') THEN 'OUT_OF_SCOPE'
         WHEN PAYMENTS+QUEUE_ROWS+CLAIMS+FISCAL_LINKS>0 THEN 'MONEY_OR_CUSTODY_RECONCILIATION'
         WHEN RETIREMENTS+REVOCATIONS>0 THEN 'RETIREMENT_OR_REVOCATION_RECONCILIATION'
         WHEN NOTIFICATIONS+SIGNED_EVIDENCE>0 THEN 'BANK_RESULT_RECONCILIATION'
         WHEN STATUS<>'PENDING' THEN 'STATUS_RECONCILIATION'
         WHEN EXPIRES_AT IS NULL OR EXPIRES_AT>UTC_TIMESTAMP() THEN 'NOT_CONFIRMED_EXPIRED'
         ELSE 'EXPIRED_NO_LOCAL_EVIDENCE_BANK_NOT_PROVEN'
       END AS DIAGNOSTIC
FROM scoped;

-- Contrast independent de l'owner, sense mostrar SNAPSHOT_JSON ni dades fiscals.
SELECT o.UUID_OPERATION, o.SOURCE_TYPE, o.SOURCE_ID, o.STATUS,
       o.UUID_INTENT, o.UUID_FACTURA, o.UUID_PAYMENT
FROM commercial_operation o
JOIN redsys_payment_intent i ON i.UUID_INTENT=o.UUID_INTENT
WHERE i.DS_ORDER=@uc112_order AND HEX(i.DS_ORDER)=HEX(@uc112_order);

-- Els zeros, un timeout i un PENDING caducat no acrediten no-exposició al TPV.
-- No usar el resultat per escriure CANCELLED, generar proves o crear una nova ordre.
