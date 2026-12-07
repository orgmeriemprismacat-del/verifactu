-- Intranet PrisMa / DEV ONLY / executed in intra_dev.
-- The legacy ACL format is a pipe-separated list of NUMERIC rols.ID values.
-- SUPERADMIN is a real rols row. Its ID must never be invented/hard-coded.
-- Read the decision record before running; backup intra_dev first.
USE `intra_dev`;

DROP PROCEDURE IF EXISTS provision_superadmin_dev;
DELIMITER $$
CREATE PROCEDURE provision_superadmin_dev()
BEGIN
  DECLARE v_owners INT DEFAULT 0;
  DECLARE v_unique_owners INT DEFAULT 0;
  DECLARE v_role_count INT DEFAULT 0;
  DECLARE v_role_id INT DEFAULT 0;
  DECLARE v_other_holders INT DEFAULT 0;
  DECLARE v_menu_count INT DEFAULT 0;
  DECLARE v_menu_wrong INT DEFAULT 0;
  DECLARE v_missing_apartats INT DEFAULT 0;
  DECLARE v_target_owners INT DEFAULT 0;
  DECLARE v_engine_count INT DEFAULT 0;
  DECLARE v_len_apartats INT DEFAULT 0;
  DECLARE v_len_users INT DEFAULT 0;
  DECLARE v_menu_order INT DEFAULT 10;
  DECLARE v_role_text VARCHAR(20);

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  IF DATABASE() <> 'intra_dev' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only intra_dev is supported';
  END IF;

  -- The three data tables MUST be transactional; no partial MyISAM grants.
  SELECT COUNT(*) INTO v_engine_count
  FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = 'intra_dev'
    AND TABLE_NAME IN ('rols', 'usuaris', 'apartats')
    AND ENGINE = 'InnoDB';
  IF v_engine_count <> 3 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'InnoDB identity and ACL tables required';
  END IF;

  SELECT COUNT(*), COUNT(DISTINCT LOWER(USUARI))
    INTO v_owners, v_unique_owners
  FROM usuaris
  WHERE LOWER(USUARI) IN ('77922662', 'meriem_developer');
  IF v_owners <> 2 OR v_unique_owners <> 2 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Expected exactly two existing owner users';
  END IF;
  -- The identities are pinned to the existing intra_dev rows. Fail closed
  -- if the usernames or IDs have changed since the reviewed preflight.
  SELECT COUNT(*) INTO v_owners FROM usuaris
  WHERE (ID = 1 AND BINARY USUARI = BINARY '77922662')
     OR (ID = 17 AND BINARY USUARI = BINARY 'meriem_developer');
  IF v_owners <> 2 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SUPERADMIN owner IDs no longer match DEV';
  END IF;

  SELECT COUNT(*) INTO v_role_count
  FROM rols WHERE UPPER(ROL) = 'SUPERADMIN';
  IF v_role_count > 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Duplicate SUPERADMIN roles';
  END IF;
  IF v_role_count = 1 THEN
    SELECT ID INTO v_role_id FROM rols WHERE UPPER(ROL) = 'SUPERADMIN';
    SELECT COUNT(*) INTO v_other_holders FROM usuaris
    WHERE FIND_IN_SET(CAST(v_role_id AS CHAR), REPLACE(COALESCE(ROLS, ''), '|', ',')) > 0
      AND LOWER(USUARI) NOT IN ('77922662', 'meriem_developer');
    IF v_other_holders <> 0 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SUPERADMIN already held by another account';
    END IF;
  END IF;

  SELECT COUNT(*) INTO v_missing_apartats FROM apartats;
  IF v_missing_apartats = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Legacy apartats menu empty';
  END IF;
  SELECT COUNT(*) INTO v_menu_count
  FROM apartats WHERE URL = '/gestionar-accessos.php';
  SELECT COUNT(*) INTO v_menu_wrong
  FROM apartats WHERE URL = '/gestionar-accessos.php' AND NOM <> 'Superadministració';
  IF v_menu_count > 1 OR v_menu_wrong > 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Conflicting protected menu entry';
  END IF;

  -- Legacy schema has VARCHAR(20) for viewing ACLs and VARCHAR(50)
  -- for user roles. Widen only if necessary to avoid truncating legacy IDs.
  SELECT CHARACTER_MAXIMUM_LENGTH INTO v_len_apartats
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = 'intra_dev' AND TABLE_NAME = 'apartats'
    AND COLUMN_NAME = 'ROLS_VISUALITZAR';
  SELECT CHARACTER_MAXIMUM_LENGTH INTO v_len_users
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = 'intra_dev' AND TABLE_NAME = 'usuaris'
    AND COLUMN_NAME = 'ROLS';
  IF v_len_apartats IS NULL OR v_len_users IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Legacy role columns not found';
  END IF;
  IF v_len_apartats < 255 THEN
    ALTER TABLE apartats MODIFY ROLS_VISUALITZAR VARCHAR(255)
      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1';
  END IF;
  IF v_len_users < 255 THEN
    ALTER TABLE usuaris MODIFY ROLS VARCHAR(255)
      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;
  END IF;

  CREATE TABLE IF NOT EXISTS access_manager_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor VARCHAR(100) NOT NULL,
    target_user VARCHAR(100) NOT NULL,
    action_code VARCHAR(40) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(id),
    INDEX idx_access_manager_actor_created(actor, created_at),
    INDEX idx_access_manager_target_created(target_user, created_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

  START TRANSACTION;
  IF v_role_count = 0 THEN
    INSERT INTO rols (ROL) VALUES ('SUPERADMIN');
  END IF;
  SELECT ID INTO v_role_id FROM rols WHERE UPPER(ROL) = 'SUPERADMIN' FOR UPDATE;
  IF v_role_id < 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Missing SUPERADMIN numeric ID';
  END IF;
  SET v_role_text = CAST(v_role_id AS CHAR);

  -- Keep every other role in both user accounts.
  UPDATE usuaris
  SET ROLS = CONCAT(
    CASE WHEN TRIM(BOTH '|' FROM COALESCE(ROLS, '')) = ''
         THEN '' ELSE CONCAT(TRIM(BOTH '|' FROM ROLS), '|') END,
    v_role_text
  )
  WHERE LOWER(USUARI) IN ('77922662', 'meriem_developer')
    AND FIND_IN_SET(v_role_text, REPLACE(COALESCE(ROLS, ''), '|', ',')) = 0;

  -- Grant VIEW on ALL existing sections without changing their other ACLs.
  UPDATE apartats
  SET ROLS_VISUALITZAR = CONCAT(
    CASE WHEN TRIM(BOTH '|' FROM ROLS_VISUALITZAR) = ''
         THEN '' ELSE CONCAT(TRIM(BOTH '|' FROM ROLS_VISUALITZAR), '|') END,
    v_role_text
  )
  WHERE FIND_IN_SET(v_role_text, REPLACE(ROLS_VISUALITZAR, '|', ',')) = 0;

  -- New menu entry: VISIBLE ONLY to SUPERADMIN (not ADMIN).
  IF v_menu_count = 0 THEN
    SELECT COALESCE(MAX(ORDRE), 0) + 10 INTO v_menu_order
    FROM apartats WHERE NIVELL = 1 AND ID_NIVELL_PARE = 0;
    INSERT INTO apartats
      (ICONA, NOM, NIVELL, URL, ID_NIVELL_PARE,
       ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG, ORDRE, ANTIBUG)
    VALUES
      ('<span class=''material-icons''>settings</span>', 'Superadministració', 1,
       '/gestionar-accessos.php', 0, v_role_text, v_role_text,
       v_role_text, v_menu_order, CURRENT_TIMESTAMP);
  ELSE
    UPDATE apartats
    SET ROLS_VISUALITZAR = v_role_text, ROLS_EDITAR = v_role_text,
        ROLS_ENVIAR_MSG = v_role_text
    WHERE URL = '/gestionar-accessos.php' AND NOM = 'Superadministració';
  END IF;

  SELECT COUNT(*) INTO v_target_owners FROM usuaris
  WHERE LOWER(USUARI) IN ('77922662','meriem_developer')
    AND FIND_IN_SET(v_role_text, REPLACE(COALESCE(ROLS, ''), '|', ',')) > 0;
  SELECT COUNT(*) INTO v_other_holders FROM usuaris
  WHERE LOWER(USUARI) NOT IN ('77922662','meriem_developer')
    AND FIND_IN_SET(v_role_text, REPLACE(COALESCE(ROLS, ''), '|', ',')) > 0;
  SELECT COUNT(*) INTO v_missing_apartats FROM apartats
  WHERE FIND_IN_SET(v_role_text, REPLACE(ROLS_VISUALITZAR, '|', ',')) = 0;
  IF v_target_owners <> 2 OR v_other_holders <> 0 OR v_missing_apartats <> 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SUPERADMIN assignments/ACL verification failed';
  END IF;
  COMMIT;
END$$
DELIMITER ;

CALL provision_superadmin_dev();
DROP PROCEDURE IF EXISTS provision_superadmin_dev;

-- Postflight queries: the SUPERADMIN ID is discovered from rols.
SELECT ID, ROL FROM rols WHERE UPPER(ROL) = 'SUPERADMIN';
SELECT USUARI, ROLS FROM usuaris
 WHERE LOWER(USUARI) IN ('77922662','meriem_developer');
SELECT COUNT(*) AS total_apartats,
       SUM(FIND_IN_SET(CAST((SELECT ID FROM rols WHERE UPPER(ROL)='SUPERADMIN') AS CHAR),
           REPLACE(ROLS_VISUALITZAR,'|',',')) > 0) AS apartats_amb_superadmin
FROM apartats;
SELECT ID, NOM, URL, ROLS_VISUALITZAR FROM apartats
 WHERE URL = '/gestionar-accessos.php';
