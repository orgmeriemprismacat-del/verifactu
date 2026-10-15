-- UC-014 read-only preflight; execute in the intended WEB database (DEV or PRE).
-- NEVER run an ALTER automatically from this preflight. Capture counts, not DNI or coupon codes.
SELECT DATABASE() AS web_database, @@version AS mysql_version;
SELECT TABLE_NAME, ENGINE,
  CASE WHEN TABLE_NAME IN ('inscripcions','promocions') AND ENGINE <> 'InnoDB'
       THEN 'BLOCK_UNIQUE_COUPON' ELSE 'INSPECT' END AS course_promotion_gate
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
       ('inscripcions','promocions','trobades','preu','descomptes')
 ORDER BY TABLE_NAME;
SELECT COUNT(*) AS duplicate_promotion_code_groups
FROM (
  SELECT CODI_DESCOMPTE
  FROM promocions
  GROUP BY CODI_DESCOMPTE
  HAVING COUNT(*) > 1
) AS duplicate_codes;
SELECT COUNT(*) AS active_unused_unique_promotions
FROM promocions
WHERE USED = 0 AND ACUM = 0
  AND DATAI <= CURRENT_TIMESTAMP AND DATAF >= CURRENT_TIMESTAMP;
SELECT COUNT(*) AS unsupported_accumulative_promotions
FROM promocions WHERE ACUM <> 0;
SELECT COUNT(*) AS invalid_meeting_code_shapes
FROM trobades
WHERE ESTAT = 1 AND
  (CODI_DESCOMPTE IS NULL OR CODI_DESCOMPTE NOT LIKE '%|%'
   OR CURS_DESCOMPTE IS NULL OR CURS_DESCOMPTE NOT LIKE '%|%|%');
-- Before MyISAM->InnoDB migration: backup, clean up nontransactional writes,
-- inspect foreign keys and all WEB/INTRANET writers. Use controlled cutover.
