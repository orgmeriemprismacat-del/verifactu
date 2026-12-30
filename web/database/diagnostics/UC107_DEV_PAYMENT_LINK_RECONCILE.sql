-- WEB DEV only. Run in a fresh session. Default is inspection only.
-- A timestamp or RuntimeException alone is NEVER evidence of a pre-mail stop.
-- Match the private UC107_COURSE_FAILURE (stage=IDPAG_RESERVED committed=0)
-- to exactly one attempt. Reconcile SMTP, any prior academic row and PAY
-- independently. If the correlation is uncertain leave the inputs NULL.
-- Example log reference 4ba2dbf76a46a7de, 2026-12-29 03:20:12 CET.
SELECT r.REQUEST_HASH, r.IDPAG, r.UPDATED_AT AS RECEIPT_AT, j.ATTEMPT_ID,
       j.UPDATED_AT AS JOURNAL_AT, j.ERROR_KIND, @@session.time_zone AS SESSION_ZONE
FROM web_dev.uc107_enrollment_receipt r
JOIN web_dev.course_enrollment_attempt_journal j
  ON j.IDPAG=r.IDPAG AND j.ACADEMIC_LOCK_KEY=r.ACADEMIC_KEY
WHERE DATABASE()='web_dev' AND r.CHANNEL='CURS' AND r.STATUS='ID_RESERVED'
  AND r.ID_INSC IS NULL AND r.RETURN_TOKEN IS NULL AND r.RESOLUTION_JSON IS NULL
  AND j.STATE='REVIEW_REQUIRED' AND j.ID_INSC IS NULL AND j.ERROR_KIND='RuntimeException'
  AND NOT EXISTS (SELECT 1 FROM web_dev.inscripcions i WHERE i.IDPAG=r.IDPAG)
ORDER BY r.UPDATED_AT DESC;

-- Operator only. Fill these locally for ONE verified attempt. Never store
-- live identifiers in Git. Evidence is the private reconciliation ticket.
SET @receipt=NULL, @attempt=NULL, @reserved=NULL, @log_ref=NULL, @evidence=NULL,
    @verified_stage=NULL, @no_mail_no_enrollment_no_pay=NULL;
SET @academic=NULL, @held=0;
SELECT ACADEMIC_KEY INTO @academic FROM web_dev.uc107_enrollment_receipt
 WHERE DATABASE()='web_dev' AND REQUEST_HASH=@receipt AND IDPAG=@reserved
   AND STATUS='ID_RESERVED' AND CHANNEL='CURS';
SET @held=IF(@academic REGEXP '^uc107:reg:[0-9a-f]{54}$'
             AND IS_FREE_LOCK(@academic)=1,GET_LOCK(@academic,0),0);

-- Single atomic InnoDB update. Keep UC106 evidence unchanged, and attach
-- the adjudication to UC107. Never reset a sequence, token or payment.
UPDATE web_dev.uc107_enrollment_receipt r
JOIN web_dev.course_enrollment_attempt_journal j
  ON j.ACADEMIC_LOCK_KEY=r.ACADEMIC_KEY AND j.IDPAG=r.IDPAG
LEFT JOIN web_dev.inscripcions i ON i.IDPAG=r.IDPAG
LEFT JOIN web_dev.uc107_enrollment_receipt sibling
  ON sibling.REQUEST_HASH<>r.REQUEST_HASH AND
     (sibling.IDPAG=r.IDPAG OR (sibling.ACADEMIC_KEY=r.ACADEMIC_KEY
      AND sibling.STATUS<>'RECONCILED_ABORTED'))
LEFT JOIN web_dev.course_enrollment_attempt_journal other_j
  ON other_j.ATTEMPT_ID<>j.ATTEMPT_ID AND
     (other_j.IDPAG=r.IDPAG OR other_j.ACADEMIC_LOCK_KEY=r.ACADEMIC_KEY)
SET r.STATUS='RECONCILED_ABORTED', r.UPDATED_AT=CURRENT_TIMESTAMP(6),
    r.RESOLUTION_JSON=JSON_OBJECT('actor',CURRENT_USER(),'action','ABORT_WITHOUT_ENROLLMENT',
      'reason','UC107_PAYMENT_LINK_PRE_SMTP','attempt',j.ATTEMPT_ID,
      'reference',@log_ref,'evidence',@evidence,'at_utc',UTC_TIMESTAMP(6))
WHERE DATABASE()='web_dev' AND @@autocommit=1 AND @held=1
  AND IS_USED_LOCK(@academic)=CONNECTION_ID() AND r.ACADEMIC_KEY=@academic
  AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='web_dev'
       AND TABLE_NAME IN ('inscripcions','uc107_enrollment_receipt','course_enrollment_attempt_journal')
       AND ENGINE='InnoDB')=3
  AND @verified_stage='IDPAG_RESERVED' AND @no_mail_no_enrollment_no_pay=1
  AND @receipt REGEXP '^[0-9a-f]{64}$' AND @attempt REGEXP '^[0-9a-f]{32}$'
  AND @log_ref REGEXP '^[0-9a-f]{16}$' AND @evidence REGEXP '^[A-Za-z0-9_-]{6,80}$'
  AND r.REQUEST_HASH=@receipt AND j.ATTEMPT_ID=@attempt AND r.IDPAG=@reserved AND r.IDPAG>0
  AND r.STATUS='ID_RESERVED' AND r.CHANNEL='CURS'
  AND r.ID_INSC IS NULL AND r.RETURN_TOKEN IS NULL AND r.RESOLUTION_JSON IS NULL
  AND j.STATE='REVIEW_REQUIRED' AND j.ERROR_KIND='RuntimeException' AND j.ID_INSC IS NULL
  AND sibling.REQUEST_HASH IS NULL AND other_j.ATTEMPT_ID IS NULL AND i.ID IS NULL;
SELECT ROW_COUNT() AS RECONCILED; -- 0 = refused/already processed, 1 = retired
SELECT IF(@held=1,RELEASE_LOCK(@academic),NULL) AS RELEASED;
