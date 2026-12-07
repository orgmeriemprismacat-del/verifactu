-- UC-111 A111-01 · preflight manual, READ ONLY (no DDL/DML).
-- Run on the SELECTED WEB database (DEV/PRE/PROD independently), not SIF.
-- Never infer that a JASOM enrollment lacking a row is a novice: some are not.
SELECT DATABASE() AS physical_web_database;
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('inscripcions', 'recent_titulat')
ORDER BY TABLE_NAME;

-- Candidate schema only indexes recent_titulat.ID_INSC; it is NOT unique.
-- Report duplicate groups as a count, without exposing DNI or enrollment IDs.
SELECT COUNT(*) AS recent_titulat_duplicate_id_insc_groups
FROM (
    SELECT ID_INSC
    FROM recent_titulat
    GROUP BY ID_INSC
    HAVING COUNT(*) > 1
) duplicate_links;

-- Informational ONLY: a missing recent_titulat row does not prove that
-- the learner claimed novice status in the original web request.
SELECT COUNT(*) AS jasom_enrollments_without_recent_titulat
FROM inscripcions i
LEFT JOIN recent_titulat r ON r.ID_INSC = i.ID
WHERE i.CURS = 'JASOM' AND r.ID_INSC IS NULL;

-- Inspect index availability (do not add indexes here).
SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'recent_titulat'
ORDER BY INDEX_NAME, SEQ_IN_INDEX;
