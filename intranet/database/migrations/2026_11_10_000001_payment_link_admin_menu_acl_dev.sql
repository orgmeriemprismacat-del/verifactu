-- INTRA_DEV only: Facturació > Gestió de pagaments > Anul·lar enllaç de pagament.
-- Uses the existing legacy apartats ACL, not separate environment role flags.
-- Idempotent: never resets a role assignment subsequently edited in Intranet.
-- Requires current, populated InnoDB tables. Back up apartats first.
-- DEPLOY the matching PHP before executing. No changes to usuaris/rols/factures.
USE intra_dev;

DROP PROCEDURE IF EXISTS install_payment_link_admin_menu_dev;
DELIMITER $$
CREATE PROCEDURE install_payment_link_admin_menu_dev()
BEGIN
  DECLARE v_parent_id INT;
  DECLARE v_parent_level INT;
  DECLARE v_group_id INT;
  DECLARE v_group_level INT;
  DECLARE v_leaf_count INT DEFAULT 0;
  DECLARE v_count INT DEFAULT 0;
  DECLARE v_superadmin_id INT DEFAULT NULL;
  DECLARE v_admin_id INT DEFAULT NULL;
  DECLARE v_finance_id INT DEFAULT NULL;
  DECLARE v_acl VARCHAR(255);

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  IF DATABASE() <> 'intra_dev' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Migration restricted to intra_dev';
  END IF;
  SELECT COUNT(*) INTO v_count
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME IN ('apartats','rols')
      AND ENGINE='InnoDB';
  IF v_count <> 2 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'InnoDB apartats and rols required';
  END IF;
  SELECT COUNT(*) INTO v_count FROM apartats WHERE BINARY URL=BINARY '/facturacio/';
  IF v_count <> 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Existing Facturacio parent not unique';
  END IF;
  SELECT COUNT(*) INTO v_count FROM rols
    WHERE UPPER(ROL) IN ('ADMINISTRADOR','FACTURACIÓ');
  IF v_count <> 2 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Existing Administrator and Facturacio roles required';
  END IF;
  SELECT ID INTO v_admin_id FROM rols WHERE UPPER(ROL)='ADMINISTRADOR';
  SELECT ID INTO v_finance_id FROM rols WHERE UPPER(ROL)='FACTURACIÓ';
  SELECT COUNT(*) INTO v_count FROM rols WHERE UPPER(ROL)='SUPERADMIN';
  IF v_count > 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Duplicate SUPERADMIN roles';
  END IF;
  IF v_count = 1 THEN
    SELECT ID INTO v_superadmin_id FROM rols WHERE UPPER(ROL)='SUPERADMIN';
  END IF;
  SET v_acl = CONCAT(v_admin_id, '|', v_finance_id,
    IF(v_superadmin_id IS NULL, '', CONCAT('|', v_superadmin_id)));
  IF CHAR_LENGTH(v_acl) > (
      SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='apartats'
        AND COLUMN_NAME='ROLS_EDITAR'
    ) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Apartats ACL field too short';
  END IF;

  START TRANSACTION;
  SELECT ID, NIVELL INTO v_parent_id, v_parent_level
    FROM apartats WHERE BINARY URL=BINARY '/facturacio/' FOR UPDATE;

  SELECT COUNT(*) INTO v_count FROM apartats
    WHERE BINARY URL=BINARY '/facturacio/gestio-pagaments/';
  IF v_count > 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Duplicated payment management group';
  END IF;
  IF v_count = 0 THEN
    INSERT INTO apartats
      (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,ROLS_VISUALITZAR,
       ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
    VALUES
      ('<i class="material-icons">payments</i>','Gestió de pagaments',
       v_parent_level+1,'/facturacio/gestio-pagaments/',v_parent_id,
       v_acl,'','',20,CURRENT_TIMESTAMP);
  END IF;

  SELECT ID, NIVELL INTO v_group_id, v_group_level
    FROM apartats WHERE BINARY URL=BINARY '/facturacio/gestio-pagaments/' FOR UPDATE;
  SELECT COUNT(*) INTO v_count FROM apartats
    WHERE ID=v_group_id AND ID_NIVELL_PARE=v_parent_id
      AND NIVELL=v_parent_level+1 AND NOM='Gestió de pagaments';
  IF v_count <> 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Existing group conflicts with expected menu tree';
  END IF;

  SELECT COUNT(*) INTO v_leaf_count FROM apartats
    WHERE BINARY URL=BINARY '/facturacio-sif-bloquejar-enllac.php';
  IF v_leaf_count > 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Duplicate revoke-link route';
  END IF;
  IF v_leaf_count = 0 THEN
    INSERT INTO apartats
      (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,ROLS_VISUALITZAR,
       ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
    VALUES
      ('<i class="material-icons">link_off</i>','Anul·lar enllaç de pagament',
       v_group_level+1,'/facturacio-sif-bloquejar-enllac.php',v_group_id,
       v_acl,v_acl,'',1,CURRENT_TIMESTAMP);
  END IF;
  SELECT COUNT(*) INTO v_count FROM apartats
    WHERE BINARY URL=BINARY '/facturacio-sif-bloquejar-enllac.php'
      AND NOM='Anul·lar enllaç de pagament'
      AND ID_NIVELL_PARE=v_group_id AND NIVELL=v_group_level+1;
  IF v_count <> 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Existing revoke-link route conflicts with hierarchy';
  END IF;
  COMMIT;
END$$
DELIMITER ;

CALL install_payment_link_admin_menu_dev();
DROP PROCEDURE IF EXISTS install_payment_link_admin_menu_dev;

SELECT a.ID,a.NOM,a.URL,a.NIVELL,a.ID_NIVELL_PARE,
       a.ROLS_VISUALITZAR,a.ROLS_EDITAR
FROM apartats a
WHERE a.URL IN ('/facturacio/',
                '/facturacio/gestio-pagaments/',
                '/facturacio-sif-bloquejar-enllac.php')
ORDER BY a.NIVELL,a.ID;
-- To change access later, use the existing Intranet "Gestionar accessos"
-- panel to edit ROLS_VISUALITZAR and ROLS_EDITAR for the leaf apartat.
