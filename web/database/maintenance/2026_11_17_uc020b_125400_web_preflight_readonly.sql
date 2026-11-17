-- WEB-DEV / PAY-DEV · 17/11/2026 · UC020b, orphan 125400
-- READ ONLY. Run ONLY on WEB-DEV with access to web_dev. SIF is a different host.
-- Run the SIF queries from the separately versioned sif_preflight_readonly.sql.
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

