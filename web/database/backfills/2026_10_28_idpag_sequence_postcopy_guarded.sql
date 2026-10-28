-- WEB · Idempotent post-copy synchronization of the IDPAG allocator.
-- PREPARED, NOT EXECUTED. No new IDPAG is allocated; existing values are
-- preserved. This is NOT a substitute for copying enrollment/group rows.
-- Run only after WEB snapshot reconciliation and the original
-- 2026_10_14_idpag_sequence.sql DDL. Stop ALL legitimate IDPAG writers
-- (WEB and INTRANET allocators) through the approved maintenance window.
-- Inspect all other legacy IDPAG sources before authorizing a cutover.
-- Approval must be set by the operator in the SAME SQL execution/session:
-- SET @IDPAG_POSTCOPY_APPROVED = 'APPROVE_IDPAG_SEQUENCE_DEV_ONLY';
-- Default is NULL, so this file writes nothing if run without approval.
--
-- BEFORE executing the INSERT, check for nonpositive/out-of-range IDs,
-- duplicate cross-flow references and the actual IDPAG column definitions.
-- PACK/GRUP may legitimately share one IDPAG across multiple enrollments.
SELECT DATABASE() AS schema_selected;
SELECT (SELECT COALESCE(MAX(IDPAG), 0) FROM inscripcions) AS max_enrollment_idpag,
       (SELECT COALESCE(MAX(IDPAG), 0) FROM respGrups) AS max_group_idpag,
       (SELECT MAX(LAST_IDPAG) FROM idpag_sequence WHERE ID=1) AS allocated_last_idpag;

-- Monotone upsert. Does not decrement a current sequence or modify enrollment.
INSERT INTO idpag_sequence (ID, LAST_IDPAG)
SELECT 1, GREATEST(
  (SELECT COALESCE(MAX(IDPAG), 0) FROM inscripcions),
  (SELECT COALESCE(MAX(IDPAG), 0) FROM respGrups)
)
WHERE DATABASE() = 'web_dev'
  AND @IDPAG_POSTCOPY_APPROVED = 'APPROVE_IDPAG_SEQUENCE_DEV_ONLY'
ON DUPLICATE KEY UPDATE LAST_IDPAG =
  GREATEST(idpag_sequence.LAST_IDPAG, VALUES(LAST_IDPAG));

SELECT ID, LAST_IDPAG,
  GREATEST(
    (SELECT COALESCE(MAX(IDPAG), 0) FROM inscripcions),
    (SELECT COALESCE(MAX(IDPAG), 0) FROM respGrups)
  ) AS observed_max
FROM idpag_sequence WHERE ID = 1;
-- Acceptance: one singleton row, LAST_IDPAG >= observed_max.
-- Never reset to MAX if LAST_IDPAG is already higher.
