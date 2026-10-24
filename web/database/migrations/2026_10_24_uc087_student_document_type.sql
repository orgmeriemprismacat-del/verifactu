-- UC-087 / 2026-10-24: student document classification, no manual review.
-- NON-EXECUTED: apply separately in each WEB database only after backup,
-- confirming information_schema for the exact inscripcions layout.
-- NOT for SIF, INTRANET, PAY, production by default or the empty-db bootstrap.
-- Historical rows retain NULL type/country: never infer authenticity or type
-- from the existing DNI string. All new updated enrollment writers require
-- this migration BEFORE their PHP is deployed.
ALTER TABLE `inscripcions`
  MODIFY COLUMN `DNI` VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  ADD COLUMN `TIPUS_DOCUMENT` VARCHAR(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER `DNI`,
  ADD COLUMN `PAIS_EMISSOR_DOCUMENT` CHAR(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER `TIPUS_DOCUMENT`;

-- Postflight read-only checks (run separately):
-- SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS
-- WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
--   AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT');
-- Do not retroactively update student IDs or fiscal snapshots.
