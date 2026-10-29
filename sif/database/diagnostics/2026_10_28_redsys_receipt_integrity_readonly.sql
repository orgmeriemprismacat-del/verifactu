-- 28/10/2026 · Redsys -> confirmation -> SIF economic funds, SELECT-ONLY.
-- No inferred payments from a declared WEB method. No retrospective
-- payment_transaction, credit balance, refund or invoice write.
-- Run ONLY after the physical migration preflight confirms ALL tables below
-- exist. Export technical IDs/aggregates to private evidence; no PII.
SELECT DATABASE() AS selected_schema,
       CASE WHEN DATABASE()='sif_dev' THEN 'EXPECTED_DEV'
            ELSE 'STOP_WRONG_DATABASE' END AS environment_gate;

-- Every DS_ORDER refers to at most one independent Redsys intent. Duplicate
-- result rows are not financial evidence; compare signed callback source.
SELECT DS_ORDER,COUNT(*) AS intent_rows,COUNT(DISTINCT UUID_INTENT) AS intents
FROM redsys_payment_intent
GROUP BY DS_ORDER HAVING COUNT(*)<>1 OR COUNT(DISTINCT UUID_INTENT)<>1;
SELECT DS_ORDER,COUNT(*) AS notification_rows,
       SUM(CASE WHEN SIGNATURE_VALID=1 THEN 1 ELSE 0 END)
         AS signed_notification_rows
FROM redsys_notifications GROUP BY DS_ORDER HAVING COUNT(*)<>1;

-- A signed callback for an order should have an intent with the same
-- DS_ORDER and expected amount. Missing/amount mismatch requires REVIEW;
-- an early callback, stale order, split payment or error state must not
-- be "repaired" by inventing CHARGE or a second invoice.
SELECT n.DS_ORDER,n.IMPORT AS notified_amount,
       i.EXPECTED_AMOUNT AS intended_amount,
       n.STATUS AS notification_status,
       i.STATUS AS intent_status,
       CASE WHEN i.UUID_INTENT IS NULL THEN 'MISSING_INTENT'
            WHEN n.IMPORT<>i.EXPECTED_AMOUNT THEN 'AMOUNT_CONFLICT_REVIEW'
            ELSE 'MATCHED_AMOUNT_NOT_PROOF_OF_SETTLEMENT'
       END AS review_class
FROM redsys_notifications AS n
LEFT JOIN redsys_payment_intent AS i ON i.DS_ORDER=n.DS_ORDER
WHERE n.SIGNATURE_VALID=1
  AND (i.UUID_INTENT IS NULL OR n.IMPORT<>i.EXPECTED_AMOUNT)
ORDER BY n.DS_ORDER;

-- Queued callback must point to an existing signed notification and its
-- selected commercial intent. Compare the exact order, not only IDPAG,
-- because PACK/GRUP may share the same IDPAG.
SELECT q.ID AS queue_id,q.NOTIFICATION_ID,q.UUID_INTENT,
       q.STATUS,q.ATTEMPTS,q.UUID_FACTURA,q.UUID_PAYMENT,
       CASE WHEN n.ID IS NULL THEN 'ORPHAN_NOTIFICATION'
            WHEN i.UUID_INTENT IS NULL THEN 'ORPHAN_INTENT'
            WHEN n.DS_ORDER<>i.DS_ORDER THEN 'ORDER_SCOPE_MISMATCH'
            WHEN n.SIGNATURE_VALID<>1 AND q.STATUS='PROCESSED'
              THEN 'PROCESSED_WITHOUT_VERIFIED_SIGNATURE'
            ELSE 'REVIEW' END AS review_class
FROM redsys_callback_queue AS q
LEFT JOIN redsys_notifications AS n ON n.ID=q.NOTIFICATION_ID
LEFT JOIN redsys_payment_intent AS i ON i.UUID_INTENT=q.UUID_INTENT
WHERE n.ID IS NULL OR i.UUID_INTENT IS NULL
   OR n.DS_ORDER<>i.DS_ORDER
   OR (n.SIGNATURE_VALID<>1 AND q.STATUS='PROCESSED')
ORDER BY q.ID;

-- A callback may complete with payment/invoice UUIDs later. Flag broken
-- physical pointers, NOT unprocessed pending jobs.
SELECT q.ID AS callback_queue_id,q.STATUS,q.UUID_PAYMENT,q.UUID_FACTURA
FROM redsys_callback_queue AS q
LEFT JOIN payment_transaction AS p ON p.UUID_PAYMENT=q.UUID_PAYMENT
LEFT JOIN factura AS f ON f.UUID_FACTURA=q.UUID_FACTURA
WHERE (q.UUID_PAYMENT IS NOT NULL AND p.UUID_PAYMENT IS NULL)
   OR (q.UUID_FACTURA IS NOT NULL AND f.UUID_FACTURA IS NULL)
ORDER BY q.ID;

-- A DS_ORDER may appear in multiple economic movements in exceptional cases:
-- report the full type/method classification; do not assume duplication
-- without reviewing refund/charge provenance and original bank evidence.
SELECT DS_ORDER,TIPUS_MOVIMENT,METODE,ESTAT,
       COUNT(*) AS movement_rows,
       COUNT(DISTINCT UUID_PAYMENT) AS payment_uuids,
       COALESCE(SUM(IMPORT),0) AS movement_amount
FROM payment_transaction
WHERE DS_ORDER IS NOT NULL
GROUP BY DS_ORDER,TIPUS_MOVIMENT,METODE,ESTAT
HAVING COUNT(DISTINCT UUID_PAYMENT)>1;

-- Cross-channel duplicate receipts may have distinct payment IDs;
-- inspect the explicit external receipt claim contract before filling
-- claims. The payment method recorded on a WEB enrollment is NOT a claim.
SELECT RECEIPT_TYPE,RECEIPT_VALUE,
       COUNT(*) AS receipt_claim_rows,
       COUNT(DISTINCT UUID_PAYMENT) AS payment_uuids
FROM payment_external_receipt_claim
GROUP BY RECEIPT_TYPE,RECEIPT_VALUE
HAVING COUNT(*)>1 OR COUNT(DISTINCT UUID_PAYMENT)>1;
SELECT COUNT(*) AS receipt_claims_without_payment
FROM payment_external_receipt_claim AS c
LEFT JOIN payment_transaction AS p ON p.UUID_PAYMENT=c.UUID_PAYMENT
WHERE p.UUID_PAYMENT IS NULL;

-- Allocation references and DECIMAL sums: differences may represent an
-- unallocated balance, an incomplete import, a refund or a valid offset.
-- Always review the actual movement type and origin, never auto-create rows.
SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.IMPORT,
       COALESCE(SUM(a.IMPORT_ASSIGNAT),0) AS invoice_allocation_total
FROM payment_transaction AS p
LEFT JOIN payment_allocation AS a ON a.UUID_PAYMENT=p.UUID_PAYMENT
GROUP BY p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.IMPORT
HAVING ABS(p.IMPORT-COALESCE(SUM(a.IMPORT_ASSIGNAT),0))>=0.01;
SELECT COUNT(*) AS orphan_shared_receipt_ownership
FROM shared_receipt_fund_ownership AS o
LEFT JOIN payment_transaction AS p ON p.UUID_PAYMENT=o.UUID_PAYMENT
LEFT JOIN enrollment_fund_movement AS m ON m.UUID_MOVEMENT=o.UUID_MOVEMENT
WHERE p.UUID_PAYMENT IS NULL OR m.UUID_MOVEMENT IS NULL;

SELECT SOURCE_TYPE,PAYER_TYPE,FUND_OWNER_TYPE,OWNERSHIP_BASIS,
       COUNT(*) AS rows_with_attested_fund_owner
FROM shared_receipt_fund_ownership
GROUP BY SOURCE_TYPE,PAYER_TYPE,FUND_OWNER_TYPE,OWNERSHIP_BASIS;
-- No results here proves live bank settlement or E2E readiness.
