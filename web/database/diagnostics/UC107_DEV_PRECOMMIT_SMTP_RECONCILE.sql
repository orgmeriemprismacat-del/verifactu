-- DEV only: operator reconciliation of a CURS receipt after a PRECOMMIT_SMTP
-- failure (one or more recovery messages could already be handed to SMTP).
-- DO NOT upload this file to WEB or run it against PRE/PROD.
-- First run ONLY the inspection SELECT. Do not equate time with identity.
-- Reference: 2026-12-30 17:41:16 CET, 44eb27ada7a7ca09,
-- PRECOMMIT_SMTP_SECRETARIA committed=0; later retry f45af1d26f2b8fbd
-- is UC107_LOCK_AND_RECEIPT (it establishes no new attempt).
SELECT r.REQUEST_HASH, r.IDPAG, r.STATUS, r.UPDATED_AT AS RECEIPT_AT,
       j.ATTEMPT_ID, j.STATE, j.UPDATED_AT AS JOURNAL_AT,
       @@session.time_zone AS SESSION_ZONE,
       (SELECT COUNT(*) FROM web_dev.inscripcions i WHERE i.IDPAG=r.IDPAG) AS ENROLLMENTS_BY_IDPAG,
       (SELECT COUNT(*) FROM web_dev.uc107_enrollment_receipt s
        WHERE s.REQUEST_HASH<>r.REQUEST_HASH
          AND (s.IDPAG=r.IDPAG OR (s.ACADEMIC_KEY=r.ACADEMIC_KEY
                AND s.STATUS<>'RECONCILED_ABORTED'))) AS OTHER_RECEIPTS,
       (SELECT COUNT(*) FROM web_dev.course_enrollment_attempt_journal k
        WHERE k.ATTEMPT_ID<>j.ATTEMPT_ID
          AND (k.IDPAG=r.IDPAG OR k.ACADEMIC_LOCK_KEY=r.ACADEMIC_KEY)) AS OTHER_JOURNALS
FROM web_dev.uc107_enrollment_receipt r
JOIN web_dev.course_enrollment_attempt_journal j
  ON j.IDPAG=r.IDPAG AND j.ACADEMIC_LOCK_KEY=r.ACADEMIC_KEY
WHERE DATABASE()='web_dev' AND r.CHANNEL='CURS' AND r.STATUS='ID_RESERVED'
  AND r.IDPAG>0 AND r.ID_INSC IS NULL AND r.RETURN_TOKEN IS NULL
  AND r.RESOLUTION_JSON IS NULL AND j.STATE='REVIEW_REQUIRED'
  AND j.ID_INSC IS NULL AND j.ERROR_KIND='RuntimeException'
ORDER BY j.UPDATED_AT DESC;

-- The next block is an EXPLICIT PRIVATE OPERATOR action, not the inspection.
-- Match the receipt, journal, academic identity and reserved IDPAG to the
-- original PRECOMMIT_SMTP log and the QA copy / private SMTP evidence.
-- Inspect SIF DEV using UC107_DEV_PRECOMMIT_SMTP_PAY_READ_ONLY.sql and
-- reconcile any other bank/legacy evidence. Confirm zero payment activity.
-- Confirm the original recipient(s) were exclusively QA, and that no
-- matrícula was created. Retain the QA copy and the original reservation.
-- Input exact values locally (never publish DNI or tokens to Git/chat).
-- NULL/0 defaults REFUSE the operation. Do not guess missing inputs.
SET @receipt=NULL, @attempt=NULL, @reserved=NULL,
    @dni=NULL, @course=NULL, @year=NULL, @edition=NULL,
    @original_log_ref=NULL, @verified_stage=NULL, @original_committed=NULL, @evidence=NULL,
    @qa_copy_idpag=NULL, @qa_only_confirmed=0, @pay_absent_confirmed=0,
    @original_attempt_correlated=0;
SET @academic=NULL, @held=0, @expected_academic=NULL;

-- Replicate UC107EnrollmentMutex::lockName for the strictly restricted
-- ASCII input subset below (no JSON escapes or slash ambiguity).
-- Unsupported identities are refused: use the existing private operator
-- workflow rather than broadening this SQL or guessing a key.
SET @expected_academic=IF(
    @dni REGEXP '^[A-Za-z0-9._-]{1,30}$'
    AND @course REGEXP '^[A-Za-z0-9._-]{1,10}$'
    AND @edition REGEXP '^[A-Za-z0-9._-]{1,2}$'
    AND CAST(@year AS CHAR) REGEXP '^[1-9][0-9]{3}$',
    CONVERT(CONCAT('uc107:reg:',LEFT(SHA2(CONCAT(
        '["web_dev",',JSON_QUOTE(UPPER(@dni)),',',JSON_QUOTE(UPPER(@course)),',',
        CAST(@year AS UNSIGNED),',',JSON_QUOTE(UPPER(@edition)),']'
    ),256),54)) USING ascii) COLLATE ascii_bin,NULL);

SELECT ACADEMIC_KEY INTO @academic
FROM web_dev.uc107_enrollment_receipt
WHERE DATABASE()='web_dev' AND REQUEST_HASH=@receipt AND IDPAG=@reserved
  AND STATUS='ID_RESERVED' AND CHANNEL='CURS' AND ACADEMIC_KEY=@expected_academic;
SET @held=IF(@academic REGEXP '^uc107:reg:[0-9a-f]{54}$'
             AND @academic=@expected_academic,GET_LOCK(@academic,0),0);

-- ONE statement, under the same academic named lock as the enrollment writer.
-- Retire only the exact UC107 receipt. NO DELETE, sequence reset, new IDPAG,
-- new matrícula, resend, token creation, fiscal or PAY mutation.
-- The original UC106 REVIEW_REQUIRED journal remains intact for audit.
UPDATE web_dev.uc107_enrollment_receipt r
JOIN web_dev.course_enrollment_attempt_journal j
  ON j.ACADEMIC_LOCK_KEY=r.ACADEMIC_KEY AND j.IDPAG=r.IDPAG
LEFT JOIN web_dev.inscripcions by_idpag ON by_idpag.IDPAG=r.IDPAG
LEFT JOIN web_dev.inscripcions by_academic
  ON CONVERT(by_academic.DNI USING utf8mb4) COLLATE utf8mb4_unicode_ci
       = CONVERT(@dni USING utf8mb4) COLLATE utf8mb4_unicode_ci
 AND CONVERT(by_academic.CURS USING utf8mb4) COLLATE utf8mb4_unicode_ci
       = CONVERT(@course USING utf8mb4) COLLATE utf8mb4_unicode_ci
 AND by_academic.`ANY`=CAST(@year AS UNSIGNED)
 AND CONVERT(by_academic.MES USING utf8mb4) COLLATE utf8mb4_unicode_ci
       = CONVERT(@edition USING utf8mb4) COLLATE utf8mb4_unicode_ci
 AND by_academic.`INSC CURS` IN ('0','1')
LEFT JOIN web_dev.uc107_enrollment_receipt sibling
  ON sibling.REQUEST_HASH<>r.REQUEST_HASH
 AND (sibling.IDPAG=r.IDPAG OR (sibling.ACADEMIC_KEY=r.ACADEMIC_KEY
      AND sibling.STATUS<>'RECONCILED_ABORTED'))
LEFT JOIN web_dev.course_enrollment_attempt_journal other_j
  ON other_j.ATTEMPT_ID<>j.ATTEMPT_ID
 AND (other_j.IDPAG=r.IDPAG OR other_j.ACADEMIC_LOCK_KEY=r.ACADEMIC_KEY)
SET r.STATUS='RECONCILED_ABORTED', r.UPDATED_AT=CURRENT_TIMESTAMP(6),
    r.RESOLUTION_JSON=JSON_OBJECT(
      'actor',CURRENT_USER(),'action','ABORT_WITHOUT_ENROLLMENT',
      'reason','UC107_PRECOMMIT_SMTP_QA_RECONCILED','attempt',j.ATTEMPT_ID,
      'reference',@original_log_ref,'stage',@verified_stage,
      'evidence',@evidence,'qa_copy_idpag',@qa_copy_idpag,'at_utc',UTC_TIMESTAMP(6))
WHERE DATABASE()='web_dev' AND @@autocommit=1 AND @held=1
  AND IS_USED_LOCK(@academic)=CONNECTION_ID()
  AND r.ACADEMIC_KEY=@academic AND r.ACADEMIC_KEY=@expected_academic
  AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='web_dev'
       AND TABLE_NAME IN ('inscripcions','uc107_enrollment_receipt','course_enrollment_attempt_journal')
       AND ENGINE='InnoDB')=3
  AND @verified_stage IN ('PRECOMMIT_SMTP_SECRETARIA','PRECOMMIT_SMTP_NOTIFICATION')
  AND @original_committed=0
  AND @qa_only_confirmed=1 AND @pay_absent_confirmed=1 AND @original_attempt_correlated=1
  AND @receipt REGEXP '^[0-9a-f]{64}$' AND @attempt REGEXP '^[0-9a-f]{32}$'
  AND @original_log_ref REGEXP '^[0-9a-f]{16}$'
  AND @evidence REGEXP '^[A-Za-z0-9_-]{6,80}$'
  AND r.REQUEST_HASH=@receipt AND j.ATTEMPT_ID=@attempt
  AND r.IDPAG=@reserved AND r.IDPAG=@qa_copy_idpag AND r.IDPAG>0
  AND r.STATUS='ID_RESERVED' AND r.CHANNEL='CURS'
  AND r.PAYLOAD_HASH REGEXP '^[0-9a-f]{64}$'
  AND r.ID_INSC IS NULL AND r.RETURN_TOKEN IS NULL AND r.RESOLUTION_JSON IS NULL
  AND j.STATE='REVIEW_REQUIRED' AND j.ERROR_KIND='RuntimeException' AND j.ID_INSC IS NULL
  AND sibling.REQUEST_HASH IS NULL AND other_j.ATTEMPT_ID IS NULL
  AND by_idpag.ID IS NULL AND by_academic.ID IS NULL;
SELECT ROW_COUNT() AS RECONCILED;
SELECT IF(@held=1,RELEASE_LOCK(@academic),NULL) AS RELEASED;
SET @dni=NULL, @course=NULL, @year=NULL, @edition=NULL;
