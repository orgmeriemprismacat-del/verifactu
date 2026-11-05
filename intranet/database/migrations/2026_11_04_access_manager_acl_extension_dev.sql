-- DEV ONLY / run after 2026_11_04_access_manager_dev.sql.
-- Schema-only, idempotent: adds detail fields for audit and widens the
-- two other legacy apartats ACLs so IDs are not truncated.
-- MySQL DDL commits implicitly: keep a backup before executing.
USE `intra_dev`;
DROP PROCEDURE IF EXISTS extend_access_manager_dev;
DELIMITER $$
CREATE PROCEDURE extend_access_manager_dev()
BEGIN
  DECLARE existing_tables INT DEFAULT 0;
  DECLARE role_field_len INT DEFAULT 0;
  DECLARE message_field_len INT DEFAULT 0;
  SELECT COUNT(*) INTO existing_tables FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = 'intra_dev'
    AND TABLE_NAME IN ('access_manager_audit', 'apartats');
  IF existing_tables <> 2 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Base access manager migration is required';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='access_manager_audit'
    AND COLUMN_NAME='before_value') THEN
    ALTER TABLE access_manager_audit ADD COLUMN before_value TEXT NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='access_manager_audit'
    AND COLUMN_NAME='after_value') THEN
    ALTER TABLE access_manager_audit ADD COLUMN after_value TEXT NULL;
  END IF;
  SELECT CHARACTER_MAXIMUM_LENGTH INTO role_field_len
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='apartats'
    AND COLUMN_NAME='ROLS_EDITAR';
  SELECT CHARACTER_MAXIMUM_LENGTH INTO message_field_len
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='apartats'
    AND COLUMN_NAME='ROLS_ENVIAR_MSG';
  IF role_field_len IS NULL OR message_field_len IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Legacy ACL columns missing';
  END IF;
  IF role_field_len < 255 THEN
    ALTER TABLE apartats MODIFY ROLS_EDITAR VARCHAR(255)
      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1';
  END IF;
  IF message_field_len < 255 THEN
    ALTER TABLE apartats MODIFY ROLS_ENVIAR_MSG VARCHAR(255)
      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1';
  END IF;
END$$
DELIMITER ;
CALL extend_access_manager_dev();
DROP PROCEDURE IF EXISTS extend_access_manager_dev;

-- Expected: three 255-or-longer apartats ACLs, two audit detail fields.
SELECT TABLE_NAME, COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='intra_dev'
AND ((TABLE_NAME='apartats' AND COLUMN_NAME IN
   ('ROLS_VISUALITZAR','ROLS_EDITAR','ROLS_ENVIAR_MSG'))
 OR (TABLE_NAME='access_manager_audit' AND COLUMN_NAME IN
   ('before_value','after_value')))
ORDER BY TABLE_NAME, COLUMN_NAME;
