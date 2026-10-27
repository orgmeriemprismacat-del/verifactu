-- UC-087: typed student documents. PREPARED / NOT EXECUTED.
-- MySQL 8 / InnoDB / selected WEB database only; never run as part of a
-- bootstrap import or on SIF. Backup, quiesce writers and review the read-only
-- UC087_STUDENT_DOCUMENT_{PREFLIGHT,POSTFLIGHT}_READ_ONLY.sql first.
-- DDL implicitly commits; one InnoDB ALTER is atomic, not a PHP transaction.
-- Preserve DNI comparison semantics, attributes and any width already >30.
-- No historical reclassification, identity-key change or physical verification.

SELECT MAX(CASE WHEN COLUMN_NAME='DNI' THEN DATA_TYPE END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN CHARACTER_MAXIMUM_LENGTH END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN IS_NULLABLE END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN CHARACTER_SET_NAME END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN COLLATION_NAME END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN COLUMN_DEFAULT END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN COLUMN_COMMENT END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN EXTRA END),
       SUM(COLUMN_NAME IN ('TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')),
       SUM((COLUMN_NAME='TIPUS_DOCUMENT' AND DATA_TYPE='varchar'
            AND CHARACTER_MAXIMUM_LENGTH>=24 AND IS_NULLABLE='YES' AND EXTRA='')
        OR (COLUMN_NAME='PAIS_EMISSOR_DOCUMENT' AND DATA_TYPE IN ('char','varchar')
            AND CHARACTER_MAXIMUM_LENGTH>=2 AND IS_NULLABLE='YES' AND EXTRA=''))
INTO @uc087_dni_type, @uc087_dni_length, @uc087_dni_nullable,
     @uc087_dni_charset, @uc087_dni_collation, @uc087_dni_default,
     @uc087_dni_comment, @uc087_dni_extra, @uc087_new_columns, @uc087_ready_columns
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
  AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT');

SET @uc087_ddl = CASE
  WHEN (SELECT ENGINE FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions')='InnoDB'
    AND @uc087_dni_type='varchar' AND @uc087_dni_nullable='NO'
    AND @uc087_dni_extra=''
    AND @uc087_dni_charset REGEXP '^[A-Za-z0-9_]+$'
    AND @uc087_dni_collation REGEXP '^[A-Za-z0-9_]+$'
  THEN CASE
    WHEN @uc087_new_columns=2 AND @uc087_ready_columns=2 AND @uc087_dni_length>=30
      THEN 'SELECT ''UC087_ALREADY_APPLIED'' AS migration_status'
    WHEN @uc087_new_columns=0 AND @uc087_dni_length>0
      AND FIND_IN_SET('NO_BACKSLASH_ESCAPES', @@SESSION.sql_mode)=0
      THEN CONCAT('ALTER TABLE `inscripcions` MODIFY COLUMN `DNI` VARCHAR(',
        GREATEST(30, @uc087_dni_length), ') CHARACTER SET `', @uc087_dni_charset,
        '` COLLATE `', @uc087_dni_collation, '` NOT NULL',
        IF(@uc087_dni_default IS NULL, '', CONCAT(' DEFAULT ', QUOTE(@uc087_dni_default))),
        ' COMMENT ', QUOTE(@uc087_dni_comment),
        ', ADD COLUMN `TIPUS_DOCUMENT` VARCHAR(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `DNI`',
        ', ADD COLUMN `PAIS_EMISSOR_DOCUMENT` CHAR(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `TIPUS_DOCUMENT`')
    ELSE 'UC087_SCHEMA_MIGRATION_ABORTED_RUN_PREFLIGHT'
  END
  ELSE 'UC087_SCHEMA_MIGRATION_ABORTED_RUN_PREFLIGHT'
END;

-- Review the exact statement before executing. The abort marker deliberately
-- fails PREPARE (invalid SQL), so an unsupported/partial schema cannot ALTER.
-- Do not repair partial migrations or SQL modes automatically: reconcile first.
SELECT @uc087_ddl AS reviewed_migration_statement;
PREPARE uc087_student_document_ddl FROM @uc087_ddl;
EXECUTE uc087_student_document_ddl;
DEALLOCATE PREPARE uc087_student_document_ddl;

-- Run the separate postflight and compare the saved preflight before deployment.
-- Do not automatically roll back to VARCHAR(10): that can truncate new documents.
