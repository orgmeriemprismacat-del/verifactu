-- REVIEW ONLY; gestio_dev.estat is physically MyISAM in 28-Oct dump.
-- No data copy can use transactions safely while this remains MyISAM.
-- A DBA must separately confirm backup+restore, row count, current indexes,
-- write quiescence, lock impact and MySQL 8 engine compatibility.
-- Do not execute against gestio production or an unrelated schema.
SELECT DATABASE() AS selected_schema;
SELECT ENGINE,TABLE_COLLATION FROM information_schema.TABLES
WHERE TABLE_SCHEMA='gestio_dev' AND TABLE_NAME='estat';
SELECT COUNT(*) AS existing_rows FROM `gestio_dev`.`estat`;
-- Approval variable is NOT initialized here.
SET @prisma_estat_sql = CASE
 WHEN DATABASE()='gestio_dev'
  AND @PRISMA_GESTIO_ENGINE_CONVERSION_APPROVED='APPROVE_MYISAM_TO_INNODB_DEV_ONLY'
  AND (SELECT ENGINE FROM information_schema.TABLES
       WHERE TABLE_SCHEMA='gestio_dev' AND TABLE_NAME='estat')='MyISAM'
 THEN 'ALTER TABLE `gestio_dev`.`estat` ENGINE=InnoDB'
 ELSE 'PRISMA_STOP_UNAPPROVED_OR_SCHEMA_CHANGED'
END;
-- Invalid SQL on unauthorized/wrong-state execution (fail closed).
PREPARE prisma_estat_ddl FROM @prisma_estat_sql;
EXECUTE prisma_estat_ddl;
DEALLOCATE PREPARE prisma_estat_ddl;
SELECT ENGINE AS verified_engine FROM information_schema.TABLES
WHERE TABLE_SCHEMA='gestio_dev' AND TABLE_NAME='estat';
