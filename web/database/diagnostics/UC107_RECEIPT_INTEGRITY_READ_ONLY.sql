-- UC-107/19 · Only read-only operational preflight/aggregated diagnostics.
-- STAGED FOR FUTURE APPROVED WEB ENVIRONMENT. NOT EXECUTED HERE.
-- Requires SELECT on selected WEB schema. No USE, DDL, data mutation, PII
-- identifiers, return bearers, request hashes or fiscal tables in result sets.
-- Run first metadata SELECT safely; subsequent queries require the approved
-- uc107_enrollment_receipt migration and inscripcions in the same WEB schema.
-- All counts are *candidates*, not permission to repair/delete invoices,
-- bank events, academic statuses, or the UC106/UC107 durable attempt journal.

-- 01: safe even before installing the optional receipt schema.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'inscripcions',
    'uc107_enrollment_receipt',
    'course_enrollment_attempt_journal',
    'idpag_sequence',
    'uc107_confirmation_reissue_audit',
    'uc106_campus_enrollment_binding'
  )
ORDER BY TABLE_NAME;

-- 02: counts by channel/status; pending states need case-by-case review.
SELECT CHANNEL, STATUS, COUNT(*) AS ATTEMPTS
FROM uc107_enrollment_receipt
GROUP BY CHANNEL, STATUS
ORDER BY CHANNEL, STATUS;

-- 03: committed receipt missing the required original enrollment/payment ID.
SELECT COUNT(*) AS COMMITTED_WITHOUT_VALID_IDS
FROM uc107_enrollment_receipt
WHERE STATUS = 'COMMITTED'
  AND (ID_INSC IS NULL OR ID_INSC = 0 OR IDPAG IS NULL OR IDPAG = 0);

-- 04: receipt points to missing/mismatched WEB row (no individual IDs shown).
-- Do NOT treat a later academic withdrawal/change of state as an auto-repair.
SELECT COUNT(*) AS COMMITTED_WITHOUT_MATCHING_WEB_ROW
FROM uc107_enrollment_receipt AS r
LEFT JOIN inscripcions AS i ON i.ID = r.ID_INSC
WHERE r.STATUS = 'COMMITTED'
  AND (i.ID IS NULL OR NOT (i.IDPAG <=> r.IDPAG));

-- 05: two committed receipt rows pointing to one original enrollment.
-- An observed duplicate is a reconciliation candidate, NEVER a delete command.
SELECT COUNT(*) AS REPEATED_COMMITTED_ENROLLMENT_GROUPS
FROM (
    SELECT ID_INSC
    FROM uc107_enrollment_receipt
    WHERE STATUS = 'COMMITTED' AND ID_INSC IS NOT NULL
    GROUP BY ID_INSC
    HAVING COUNT(*) > 1
) AS repeated;

-- 06: product PACK/GRUP receipts must not carry a per-member bearer.
-- Reads ONLY aggregated counts; never SELECT the RETURN_TOKEN itself.
SELECT COUNT(*) AS BATCH_COMMITTED_WITH_MEMBER_BEARER
FROM uc107_enrollment_receipt
WHERE STATUS = 'COMMITTED'
  AND CHANNEL IN ('PACK', 'GRUP')
  AND RETURN_TOKEN IS NOT NULL;

-- 07: individual completed receipt without a recovery token; requires review.
-- This query does NOT read the token and does NOT issue a new one.
SELECT COUNT(*) AS INDIVIDUAL_COMMITTED_WITHOUT_RETURN_TOKEN
FROM uc107_enrollment_receipt
WHERE STATUS = 'COMMITTED'
  AND CHANNEL IN ('CURS', 'USOC', 'TALLER')
  AND (RETURN_TOKEN IS NULL OR RETURN_TOKEN = '');

-- 08: multiple non-retired receipts for the SAME academic mutex key,
-- including pending STARTED/ID_RESERVED without any enrollment yet.
-- Aggregate only. Do not infer duplicate charges from this count.
SELECT COUNT(*) AS ACADEMIC_KEYS_WITH_MULTIPLE_UNRETIRED_RECEIPTS
FROM (
    SELECT ACADEMIC_KEY
    FROM uc107_enrollment_receipt
    WHERE STATUS <> 'RECONCILED_ABORTED'
    GROUP BY ACADEMIC_KEY
    HAVING COUNT(*) > 1
) AS candidate_academic_keys;

-- 09: a receipt retired manually but retaining completed enrollment or
-- per-enrollment V2 bearer evidence. The operator must investigate this
-- inconsistency before any further attempt; no automated correction.
SELECT COUNT(*) AS RETIRED_WITH_ENROLLMENT_OR_BEARER
FROM uc107_enrollment_receipt
WHERE STATUS = 'RECONCILED_ABORTED'
  AND (ID_INSC IS NOT NULL OR RETURN_TOKEN IS NOT NULL);

-- 10: independent UC106 operational evidence for a tentative individual
-- UC107 receipt. Requires course_enrollment_attempt_journal InnoDB.
-- This is a reconciliation CANDIDATE count, not proof of a charge or mail.
-- D/M historical withdrawals alone do not match the active-row condition.
SELECT COUNT(*) AS INDIVIDUAL_PENDING_WITH_UC106_EVIDENCE
FROM uc107_enrollment_receipt r
WHERE r.CHANNEL IN ('CURS', 'USOC', 'TALLER')
  AND r.STATUS IN ('STARTED', 'ID_RESERVED')
  AND EXISTS (
      SELECT 1
      FROM course_enrollment_attempt_journal j
      LEFT JOIN inscripcions i ON i.ID=j.ID_INSC
      WHERE j.ACADEMIC_LOCK_KEY=r.ACADEMIC_KEY
        AND (
             j.STATE IN ('STARTED','REVIEW_REQUIRED')
             OR (r.IDPAG IS NOT NULL AND j.IDPAG=r.IDPAG)
             OR (i.ID IS NOT NULL
                 AND (i.`INSC CURS`='0' OR i.`INSC CURS`='1'))
        )
  );

-- 11: crash window between UC106's independently durable IDPAG checkpoint
-- and UC107's still-unreserved STARTED receipt. All output is a count;
-- these rows require operator reconciliation, NEVER automatic abort.
SELECT COUNT(*) AS UC107_STARTED_WITH_UC106_RESERVED_CHECKPOINT
FROM uc107_enrollment_receipt r
WHERE r.CHANNEL IN ('CURS', 'USOC', 'TALLER')
  AND r.STATUS = 'STARTED'
  AND r.IDPAG IS NULL
  AND EXISTS (
      SELECT 1 FROM course_enrollment_attempt_journal j
      WHERE j.ACADEMIC_LOCK_KEY = r.ACADEMIC_KEY
        AND j.STATE IN ('STARTED', 'REVIEW_REQUIRED')
        AND j.IDPAG IS NOT NULL
  );
