-- UC-118/UC-091: SAFE READ-ONLY preflight for descomptes_grup.CURS/MES.
-- Purpose: find scope precedence questions before enabling any WEB group checkout.
-- This diagnostic DOES NOT approve a pricing fallback or write the database.
-- Target: WEB DEV MySQL 8, after validated schema bootstrap/migration.
-- No USE statement: inspect the selected WEB schema explicitly first.
SELECT DATABASE() AS schema_checked, @@transaction_isolation AS isolation_checked;

-- The legacy table comments allow CURS = TOTS, course code or hours,
-- and MES = TOTS or edition code. Current UC118/091 readers use ID_PREU
-- only; detect possible mismatches without deciding their precedence.
SELECT
    c.CURS AS course_code, c.`ANY` AS course_year, c.MES AS edition_code,
    c.ID_PREU AS price_id, c.HORES AS course_hours,
    COUNT(d.ID) AS active_tier_rows,
    COUNT(DISTINCT d.CURS, d.MES) AS distinct_commercial_scopes,
    GROUP_CONCAT(DISTINCT CONCAT('CURS=',d.CURS,';MES=',d.MES)
                 ORDER BY d.CURS, d.MES SEPARATOR ' | ') AS scope_variants,
    SUM(CASE WHEN d.CURS NOT IN ('TOTS', c.CURS, CAST(c.HORES AS CHAR))
             THEN 1 ELSE 0 END) AS possible_other_course_rows,
    SUM(CASE WHEN d.MES NOT IN ('TOTS', c.MES)
             THEN 1 ELSE 0 END) AS possible_other_edition_rows
FROM curs AS c
LEFT JOIN descomptes_grup AS d
    ON d.ID_PREU = c.ID_PREU
   AND d.DATAI <= CURRENT_TIMESTAMP()
   AND (d.DATAF IS NULL OR d.DATAF >= CURRENT_TIMESTAMP())
WHERE c.PUBLIC = 1 AND c.ESTAT NOT IN ('0','T')
GROUP BY c.CURS, c.`ANY`, c.MES, c.ID_PREU, c.HORES
HAVING distinct_commercial_scopes > 1
    OR possible_other_course_rows > 0
    OR possible_other_edition_rows > 0
ORDER BY c.CURS, c.`ANY`, c.MES;

-- Active overlapping intervals for a common ID_PREU.
-- Different CURS/MES scopes here require an explicit business policy;
-- a zero-row result is not proof against future writes/phantoms.
SELECT
    a.ID_PREU AS price_id, a.ID AS tier_a, b.ID AS tier_b,
    a.CURS AS scope_course_a, a.MES AS scope_edition_a,
    b.CURS AS scope_course_b, b.MES AS scope_edition_b,
    a.NUM_ALUMN_MIN AS min_a, a.NUM_ALUMN_MAX AS max_a,
    b.NUM_ALUMN_MIN AS min_b, b.NUM_ALUMN_MAX AS max_b
FROM descomptes_grup AS a
JOIN descomptes_grup AS b ON b.ID_PREU = a.ID_PREU AND b.ID > a.ID
WHERE a.DATAI <= CURRENT_TIMESTAMP()
  AND (a.DATAF IS NULL OR a.DATAF >= CURRENT_TIMESTAMP())
  AND b.DATAI <= CURRENT_TIMESTAMP()
  AND (b.DATAF IS NULL OR b.DATAF >= CURRENT_TIMESTAMP())
  AND (a.NUM_ALUMN_MAX IS NULL OR a.NUM_ALUMN_MAX = 0 OR
       a.NUM_ALUMN_MAX >= b.NUM_ALUMN_MIN)
  AND (b.NUM_ALUMN_MAX IS NULL OR b.NUM_ALUMN_MAX = 0 OR
       b.NUM_ALUMN_MAX >= a.NUM_ALUMN_MIN)
ORDER BY a.ID_PREU, a.ID, b.ID
LIMIT 500;

-- Verify whether the tier predicate has an index suitable for locking.
SELECT TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME, NON_UNIQUE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('curs','preu','descomptes_grup',
                     'group_enrollment_attempts','uc091_group_quote_snapshot')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;
