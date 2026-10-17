-- UC-020d · Comprovació NOMÉS DE LECTURA, per executar manualment
-- a la BD WEB de DEV/PRE abans d'homologar SELECT ... FOR UPDATE.
-- NO aplicar en producció sense autorització específica.
-- No modifica estructura ni dades, no revela DNI, codi ni imports individuals.
-- No és una migració; interpretar junt amb web/database/preflight/
-- 2026_10_14_course_promotion_atomicity.sql.
SELECT DATABASE() AS schema_name,
       @@session.transaction_isolation AS mysql_coupon_isolation,
       @@session.time_zone AS mysql_session_timezone,
       @@global.time_zone AS mysql_global_timezone,
       TIMEDIFF(NOW(), UTC_TIMESTAMP()) AS current_session_utc_offset;

SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('promocions','inscripcions','course_enrollment_pricing_snapshot','preu','trobades')
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME = 'promocions' AND COLUMN_NAME IN
       ('ID','CODI_DESCOMPTE','DNI','MES','CURS','PERCENTATGE',
        'USED','DATAI','DATAF','TIPUS_CALC','PREU','PREU_FIX','ACUM'))
       OR (TABLE_NAME = 'course_enrollment_pricing_snapshot' AND COLUMN_NAME IN
       ('ID_INSC','IDPAG','DISCOUNT_KIND','PROMOTION_REF_ID'))
       OR (TABLE_NAME = 'preu' AND COLUMN_NAME IN
       ('ID','IMPORT','DATAI','DATAF'))
       OR (TABLE_NAME = 'trobades' AND COLUMN_NAME IN
       ('ID','CODI_DESCOMPTE','CURS_DESCOMPTE','DATA_INICI','ESTAT')))
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- Only schema metadata: list whether a B-tree can seek by coupon code,
-- and whether it actually enforces uniqueness (NON_UNIQUE = 0).
-- Having an index is not a substitute for verifying concurrency in MySQL.
SELECT INDEX_NAME,
       MIN(NON_UNIQUE) AS NON_UNIQUE,
       GROUP_CONCAT(DISTINCT INDEX_TYPE ORDER BY INDEX_TYPE SEPARATOR ',') AS index_types,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns,
       MAX(CASE WHEN SEQ_IN_INDEX = 1 AND COLUMN_NAME = 'CODI_DESCOMPTE'
                THEN 1 ELSE 0 END) AS code_is_leading_column
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'promocions'
GROUP BY INDEX_NAME
ORDER BY code_is_leading_column DESC, NON_UNIQUE ASC, INDEX_NAME;


-- UC-020d: the new FOR SHARE tariff guard requires an InnoDB preu row
-- reachable by its original immutable ID. Output is schema metadata only.
SELECT INDEX_NAME,
       MIN(NON_UNIQUE) AS NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns,
       MAX(CASE WHEN SEQ_IN_INDEX = 1 AND COLUMN_NAME = 'ID'
                THEN 1 ELSE 0 END) AS id_is_leading_column
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'preu'
GROUP BY INDEX_NAME
ORDER BY id_is_leading_column DESC, NON_UNIQUE ASC, INDEX_NAME;


-- UC-020d MEETING: inspect whether the code-prefix scan needs to lock a
-- wide range. The 16/10 WEB-DEV dump had InnoDB trobades and no code index.
-- This query returns index structure only, never a promotion code.
SELECT INDEX_NAME,
       MIN(NON_UNIQUE) AS NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'trobades'
GROUP BY INDEX_NAME
ORDER BY INDEX_NAME;

-- Grouped count of ambiguous currently active meeting-code prefixes.
-- Never print the prefix itself, purchaser documents or individual IDs.
SELECT COUNT(*) AS duplicate_active_meeting_code_prefix_groups,
       COALESCE(SUM(row_count - 1), 0) AS duplicate_active_meeting_extra_rows
FROM (
    SELECT COUNT(*) AS row_count
    FROM trobades
    WHERE ESTAT = 1 AND CODI_DESCOMPTE IS NOT NULL
    GROUP BY SUBSTRING_INDEX(CODI_DESCOMPTE, '|', 1)
    HAVING COUNT(*) > 1
) AS duplicate_meetings;
