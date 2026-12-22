-- Manual invoice DEV readiness: READ-ONLY checks, no DDL or real data.
-- Run in phpMyAdmin/Comvive only with the right information_schema grants.
-- This does NOT prove business correctness, fiscal validity or API permissions.
SELECT TABLE_SCHEMA, TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA IN ('sif_dev','intra_dev')
  AND ((TABLE_SCHEMA='sif_dev' AND TABLE_NAME IN (
        'factura','factura_linia','factura_documents','factura_registres',
        'payment_transaction','payment_allocation',
        'payment_external_receipt_claim','notification_outbox',
        'billing_profile_history','sif_audit_event',
        'manual_invoice_independent_bank_audit',
        'manual_invoice_independent_pending_audit'
      ))
      OR (TABLE_SCHEMA='intra_dev' AND TABLE_NAME IN (
        'apartats','rols','entitats','entitats_resp',
        'intra_manual_invoice_entity_fiscal'
      )))
ORDER BY TABLE_SCHEMA,TABLE_NAME;

-- Expected structural fields (all must exist before a live test).
SELECT TABLE_SCHEMA, TABLE_NAME, COLUMN_NAME, DATA_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE (TABLE_SCHEMA='sif_dev' AND (
    (TABLE_NAME='factura' AND COLUMN_NAME IN (
       'UUID_FACTURA','IDEMPOTENCY_KEY','EMESA_ABANS_COBRAMENT',
       'ESTAT_COBRAMENT','DATA_OPERACIO','BILLING_EMAIL','TOTAL'
    ))
 OR (TABLE_NAME='manual_invoice_independent_pending_audit' AND COLUMN_NAME IN (
       'COMMAND_ID','UUID_FACTURA','OPERATION_REASON','OPERATION_DATE',
       'TOTAL','DRAFT_SHA256','ACTOR_ID','ATTESTATION_SOURCE'
    ))
 OR (TABLE_NAME='manual_invoice_independent_bank_audit' AND COLUMN_NAME IN (
       'COMMAND_ID','UUID_FACTURA','UUID_PAYMENT','OPERATION_REASON',
       'BANK_REFERENCE','DRAFT_SHA256'
    ))
 OR (TABLE_NAME='notification_outbox' AND COLUMN_NAME IN (
       'UUID_NOTIFICATION','UUID_FACTURA','UUID_PAYMENT','TEMPLATE_CODE',
       'STATUS','IDEMPOTENCY_KEY'
    ))
  ))
 OR (TABLE_SCHEMA='intra_dev' AND TABLE_NAME='apartats'
     AND COLUMN_NAME IN ('URL','ROLS_VISUALITZAR','ROLS_EDITAR'))
ORDER BY TABLE_SCHEMA,TABLE_NAME,COLUMN_NAME;

-- Locking/idempotency indexes expected on SIF audit tables.
SELECT TABLE_SCHEMA,TABLE_NAME,INDEX_NAME,NON_UNIQUE,COLUMN_NAME,SEQ_IN_INDEX
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='sif_dev'
  AND TABLE_NAME IN (
     'manual_invoice_independent_pending_audit',
     'manual_invoice_independent_bank_audit',
     'payment_external_receipt_claim','factura','notification_outbox'
  )
  AND (INDEX_NAME='PRIMARY' OR NON_UNIQUE=0)
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;

-- Check whether the Intranet menu path is unique, without changing ACLs.
SELECT URL,COUNT(*) AS MATCHES
FROM intra_dev.apartats
WHERE BINARY URL=BINARY '/facturacio/factures/crear-factura-manual/'
GROUP BY URL;
