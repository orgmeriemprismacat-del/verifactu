-- REVIEW ONLY, INTRA_DEV ONLY. Original apartats_ has 91 archived rows;
-- canonical apartats has 109 rows; they are NOT interchangeable.
-- No automatic role grants or overwriting the active menu.
-- Backup, stop writers and approve in the same SQL session first.
SELECT DATABASE() AS selected_schema;
SELECT COUNT(*) AS current_canonical_menu_rows FROM `intra_dev`.`apartats`;
SET @prisma_apartats_sql = CASE
 WHEN DATABASE()='intra_dev'
  AND @PRISMA_INTRA_SHADOW_ARCHIVE_APPROVED='APPROVE_LEGACY_APARTATS_STAGING_ONLY'
  AND (SELECT COUNT(*) FROM information_schema.TABLES
       WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='legacy_apartats_snapshot')=0
 THEN 'CREATE TABLE `intra_dev`.`legacy_apartats_snapshot` LIKE `intra_dev`.`apartats`'
 ELSE 'PRISMA_STOP_ARCHIVE_NOT_APPROVED_OR_ALREADY_PRESENT'
END;
PREPARE prisma_apartats_ddl FROM @prisma_apartats_sql;
EXECUTE prisma_apartats_ddl;
DEALLOCATE PREPARE prisma_apartats_ddl;
-- Import 91 rows only using the SEPARATE review_only/089 data delta
-- after verifying this staging schema and the immutable source dump.
SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='legacy_apartats_snapshot';
