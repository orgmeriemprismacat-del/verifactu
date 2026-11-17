-- WEB-DEV / PAY-DEV · 17/11/2026 · UC020b, orphan 125400
-- READ ONLY. REFERENCE ONLY: do NOT execute this whole file across separate hosts.
-- Use ...web_preflight_readonly.sql on WEB-DEV and ...sif_preflight_readonly.sql on PAY-DEV.
-- This file performs NO mutation, creates NO IDPAG, and authorizes NO payment.

-- WEB-DEV: the original receipt and whether its enrollment still exists.
SELECT r.ID_INSC, r.CREATED_AT, r.DISCOUNT_TYPE,
       r.GROSS_AMOUNT, r.NET_AMOUNT,
       IF(i.ID IS NULL, 'ORPHAN', 'HAS_ENROLLMENT') AS WEB_BINDING,
       i.IDPAG, i.FRACCIONAT, i.VALID_DESC
FROM web_dev.uc020b_pending_enrollment_request r
LEFT JOIN web_dev.inscripcions i ON i.ID = r.ID_INSC
WHERE r.ID_INSC = 125400;

-- WEB-DEV: all referenced state must be absent before releasing a key.
-- Any count above zero means STOP / investigate the existing workflow.
SELECT
  (SELECT COUNT(*) FROM web_dev.uc020b_web_projection_receipt WHERE ID_INSC=125400)
    AS WEB_PROJECTION,
  (SELECT COUNT(*) FROM web_dev.uc020b_document_ready_notification WHERE ID_INSC=125400)
    AS WEB_NOTIFICATIONS,
  (SELECT COUNT(*) FROM web_dev.uc107_enrollment_receipt x
    WHERE x.ID_INSC=125400 OR (x.ACADEMIC_KEY = (
       SELECT ACADEMIC_KEY FROM web_dev.uc020b_pending_enrollment_request WHERE ID_INSC=125400
    ) AND x.STATUS <> 'RECONCILED_ABORTED')) AS UC107_RECEIPTS,
  (SELECT COUNT(*) FROM web_dev.course_enrollment_attempt_journal x
    WHERE x.ID_INSC=125400 OR (x.ACADEMIC_LOCK_KEY = (
       SELECT ACADEMIC_KEY FROM web_dev.uc020b_pending_enrollment_request WHERE ID_INSC=125400
    ) AND x.STATE IN ('STARTED','PERSISTED','REVIEW_REQUIRED'))) AS UC106_ATTEMPTS;

-- PAY-DEV, execute with the sif_dev database account: a WEB-side orphan
-- is NOT proof that the SIF has no operation or document/case.
-- ANY returned row means STOP. Do not delete or quarantine its WEB receipt.
SELECT o.UUID_OPERATION, o.SOURCE_CHANNEL, o.SOURCE_TYPE, o.SOURCE_ID,
       o.STATUS, o.UUID_INTENT, o.UUID_PAYMENT, o.UUID_FACTURA
FROM sif_dev.commercial_operation o
WHERE o.SOURCE_ID='125400'
   OR EXISTS (
       SELECT 1 FROM sif_dev.commercial_operation_party p
       WHERE p.UUID_OPERATION=o.UUID_OPERATION
         AND p.PARTY_KEY='INSCRIPCIO:125400'
   )
ORDER BY o.CREATED_AT DESC;

-- Also verify that no independent beneficiary binding remains.
SELECT COUNT(*) AS SIF_PARTIES
FROM sif_dev.commercial_operation_party
WHERE PARTY_KEY='INSCRIPCIO:125400';

-- Only if WEB_BINDING='ORPHAN', all four WEB counts are zero, both SIF
-- queries return zero and operators checked storage/recovery history:
-- authorize the separately gated quarantine script. Otherwise STOP.
