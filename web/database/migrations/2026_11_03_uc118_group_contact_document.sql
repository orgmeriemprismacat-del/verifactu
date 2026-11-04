-- UC118 · Declaració tipada del document de la persona responsable del GRUP.
-- PREPARAT, NO EXECUTAT. MySQL8 InnoDB a la BD WEB seleccionada.
-- Exportar esquema i dades abans; aturar els writers UC118 mentre es revisa.
-- L'ALTER fa commit implícit. No modificar SIF ni inferir receptor fiscal.
-- Els registres històrics conserven TIPUS_DOCUMENT/PAIS_EMISSOR_DOCUMENT NULL.
-- Les confirmacions de pagador i destinatari fiscal a PAY són independents.

SELECT DATABASE() AS target_schema, @@SESSION.sql_mode AS sql_mode,
       (SELECT ENGINE FROM information_schema.TABLES
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='respGrups') AS engine;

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
INTO @uc118_contact_dni_type, @uc118_contact_dni_length, @uc118_contact_dni_nullable,
     @uc118_contact_dni_charset, @uc118_contact_dni_collation,
     @uc118_contact_dni_default, @uc118_contact_dni_comment, @uc118_contact_dni_extra,
     @uc118_contact_new_columns, @uc118_contact_ready_columns
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='respGrups'
  AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT');

SET @uc118_contact_ddl = CASE
  WHEN DATABASE() IN ('web_dev','web_pre','gestio')
    AND (SELECT ENGINE FROM information_schema.TABLES
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='respGrups')='InnoDB'
    AND @uc118_contact_dni_type='varchar'
    AND @uc118_contact_dni_nullable='NO'
    AND @uc118_contact_dni_extra=''
    AND @uc118_contact_dni_charset REGEXP '^[A-Za-z0-9_]+$'
    AND @uc118_contact_dni_collation REGEXP '^[A-Za-z0-9_]+$'
  THEN CASE
    WHEN @uc118_contact_new_columns=2 AND @uc118_contact_ready_columns=2
         AND @uc118_contact_dni_length>=30
      THEN 'SELECT ''UC118_CONTACT_ALREADY_APPLIED'' AS migration_status'
    WHEN @uc118_contact_new_columns=0 AND @uc118_contact_dni_length>0
         AND FIND_IN_SET('NO_BACKSLASH_ESCAPES', @@SESSION.sql_mode)=0
      THEN CONCAT('ALTER TABLE `respGrups` MODIFY COLUMN `DNI` VARCHAR(',
           GREATEST(30,@uc118_contact_dni_length), ') CHARACTER SET `',
           @uc118_contact_dni_charset, '` COLLATE `', @uc118_contact_dni_collation,
           '` NOT NULL',
           IF(@uc118_contact_dni_default IS NULL,'',
              CONCAT(' DEFAULT ',QUOTE(@uc118_contact_dni_default))),
           ' COMMENT ',QUOTE(@uc118_contact_dni_comment),
           ', ADD COLUMN `TIPUS_DOCUMENT` VARCHAR(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `DNI`',
           ', ADD COLUMN `PAIS_EMISSOR_DOCUMENT` CHAR(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `TIPUS_DOCUMENT`')
    ELSE 'UC118_CONTACT_SCHEMA_MIGRATION_ABORTED_RUN_PREFLIGHT'
  END
  ELSE 'UC118_CONTACT_SCHEMA_MIGRATION_ABORTED_RUN_PREFLIGHT'
END;

-- Review the exact statement generated. Unsupported/partial schemas fail
-- during PREPARE (invalid SQL), never silently modify legacy records.
SELECT @uc118_contact_ddl AS reviewed_migration_statement;
PREPARE uc118_contact_document_ddl FROM @uc118_contact_ddl;
EXECUTE uc118_contact_document_ddl;
DEALLOCATE PREPARE uc118_contact_document_ddl;

-- Postflight: inspect exact new shape before activating WEB UC118 writer.
SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='respGrups'
 AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')
ORDER BY ORDINAL_POSITION;
