-- UC-020d · only aggregated, read-only metadata on academic course binding.
-- NOT EXECUTED on hosting. No PII, coupon string, price amount or student IDs.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('curs','preu','inscripcions','promocions','trobades',
                     'course_enrollment_pricing_snapshot')
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME='curs' AND COLUMN_NAME IN
        ('ID_CURS','CURS','ANY','MES','ID_PREU','HORES','ESTAT'))
    OR (TABLE_NAME='preu' AND COLUMN_NAME IN
        ('ID','IMPORT','DATAI','DATAF')))
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT INDEX_NAME, MIN(NON_UNIQUE) AS non_unique,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curs'
GROUP BY INDEX_NAME
ORDER BY INDEX_NAME;

-- Same (CURS, ANY, MES) must identify exactly one academic row at claim.
-- Return aggregate counts ONLY, not course identifiers or personal data.
SELECT COUNT(*) AS duplicate_edition_groups,
       COALESCE(SUM(row_count-1),0) AS ambiguous_extra_rows
FROM (
    SELECT COUNT(*) AS row_count
    FROM curs
    GROUP BY CURS, ANY, MES
    HAVING COUNT(*) > 1
) AS duplicated_editions;
