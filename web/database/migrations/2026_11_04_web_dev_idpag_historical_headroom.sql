-- WEB-DEV ONLY / UC015, UC107: optional historical IDPAG safety headroom.
-- CANDIDATE; NOT EXECUTED. Use ONLY after authorizing the numbering policy.
-- No new sequence row, no ID modification, no historical enrollment changes.
-- PRECONDITIONS:
-- * Backup checked; all WEB/INTRANET IDPAG writers paused.
-- * Run the read-only WEB_DEV_IDPAG_GLOBAL_HIGHWATER_READ_ONLY_20261104.sql.
-- * Read MAX(IDPAG) from all historic source systems including gestio if
--   present; do not claim 1,000,000 guarantees safety for unseen data.
-- * Confirm web_dev.inscripcions.IDPAG / respGrups.IDPAG remain signed INT
--   or revise the 2147483647 limit to the actual target contract.
--
-- Set this to the HIGHEST independently verified historical IDPAG across
-- source systems NOT covered by web_dev.inscripcions/respGrups.
-- NULL BY DEFAULT => UPDATE DOES NOTHING; do not use 0 to bypass verification.
-- Example ONLY: SET @uc015_verified_external_max = 246810;
SET @uc015_verified_external_max = NULL;

-- A proposed 1,000,000-ID gap ABOVE the highest verified source IDPAG.
-- Confirm the exact approved margin before execution.
SET @uc015_idpag_margin = 1000000;

-- Preview: the next issued number will be LAST_IDPAG+1, not the singleton ID.
SELECT s.ID AS singleton_id_not_next_idpag,
       s.LAST_IDPAG AS current_last_idpag,
       COALESCE((SELECT MAX(i.IDPAG) FROM web_dev.inscripcions i),0)
           AS max_web_enrollments,
       COALESCE((SELECT MAX(r.IDPAG) FROM web_dev.respGrups r),0)
           AS max_web_groups,
       @uc015_verified_external_max AS verified_historic_external_max,
       @uc015_idpag_margin AS proposed_reserved_gap,
       CASE
         WHEN @uc015_verified_external_max IS NULL
           THEN 'STOP: verify historic max before updating'
         WHEN @uc015_idpag_margin IS NULL OR @uc015_idpag_margin < 1000000
           THEN 'STOP: expected gap not configured'
         WHEN GREATEST(
                COALESCE((SELECT MAX(i.IDPAG) FROM web_dev.inscripcions i),0),
                COALESCE((SELECT MAX(r.IDPAG) FROM web_dev.respGrups r),0),
                @uc015_verified_external_max
              ) + @uc015_idpag_margin > 2147483647
           OR s.LAST_IDPAG > 2147483647
           THEN 'STOP: target signed INT capacity must be reviewed'
         ELSE 'READY ONLY IF WRITERS PAUSED AND POLICY AUTHORIZED'
       END AS reseed_preflight
FROM web_dev.idpag_sequence s
WHERE s.ID=1;

-- Monotone and idempotent. Re-running with the same source maxima does not
-- add another million. The existing cursor can NEVER be decreased.
-- Guarded UPDATE intentionally affects zero rows until external max provided.
UPDATE web_dev.idpag_sequence AS s
SET s.LAST_IDPAG = GREATEST(
    s.LAST_IDPAG,
    GREATEST(
      COALESCE((SELECT MAX(i.IDPAG) FROM web_dev.inscripcions i),0),
      COALESCE((SELECT MAX(r.IDPAG) FROM web_dev.respGrups r),0),
      @uc015_verified_external_max
    ) + @uc015_idpag_margin
)
WHERE s.ID=1
  AND @uc015_verified_external_max IS NOT NULL
  AND @uc015_verified_external_max >= 0
  AND @uc015_idpag_margin >= 1000000
  AND s.LAST_IDPAG <= 2147483647
  AND GREATEST(
      COALESCE((SELECT MAX(i.IDPAG) FROM web_dev.inscripcions i),0),
      COALESCE((SELECT MAX(r.IDPAG) FROM web_dev.respGrups r),0),
      @uc015_verified_external_max
    ) + @uc015_idpag_margin <= 2147483647;

-- Confirm actual last reserved after the UPDATE; next IDPAG = value + 1.
SELECT s.ID AS singleton_row,
       s.LAST_IDPAG AS last_reserved_idpag,
       s.LAST_IDPAG+1 AS next_idpag_if_no_other_writer,
       CASE WHEN @uc015_verified_external_max IS NULL
            THEN 'NOT EXECUTED: historic max missing'
            ELSE 'CHECK PREVIEW, affected rows, and historic reconciliation'
       END AS operator_status
FROM web_dev.idpag_sequence s WHERE s.ID=1;

-- Do not change historical IDPAGs and do not change singleton ID=1.
-- Once historic import is planned, re-run read-only MAX audit and re-establish
-- non-collision; a gap alone never authorizes unvalidated late imports.
