-- INTRA_DEV: Dades > Historic > Validacio de descomptes.
-- Deploy the new authenticated route and menu support before running this SQL.
-- Source schema: fitxers-bd/intra_dev (2).sql (apartats.ID AUTO_INCREMENT).
-- Source taxonomy: original apartats has /dades/; no fixed ID is reused here.
-- Back up the affected apartats rows. Run as one session, with menu editing idle.
-- DML only. Does not modify enrollment data or the Validar descomptes ACL.
-- New READ ACLs copy the current validation READ ACL; existing ACLs are preserved.
USE intra_dev;

SET @history_group_url := '/dades/historic/';
SET @history_leaf_url := '/dades/historic/validacio-descomptes/';
SET @history_old_leaf_url := '/alumnes-descomptes-historics.php';
SET @history_lock := GET_LOCK('intra_dev.discount_validation_history_menu', 0);
START TRANSACTION;

-- Lock only the real anchor/policy rows and any existing group/history entry.
SELECT ID,URL FROM apartats
WHERE @history_lock=1
  AND BINARY URL IN (BINARY '/dades/', BINARY '/alumnes/validar-descomptes/',
                    BINARY @history_group_url, BINARY @history_leaf_url,
                    BINARY @history_old_leaf_url)
ORDER BY ID FOR UPDATE;

SET @history_parent_count := (
  SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY '/dades/'
);
SET @history_parent_id := (
  SELECT IF(COUNT(*)=1,MIN(ID),NULL) FROM apartats WHERE BINARY URL=BINARY '/dades/'
);
SET @history_parent_level := (SELECT NIVELL FROM apartats WHERE ID=@history_parent_id);
SET @history_source_count := (
  SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY '/alumnes/validar-descomptes/'
);
SET @history_initial_read := (
  SELECT IF(COUNT(*)=1,MIN(ROLS_VISUALITZAR),NULL) FROM apartats
  WHERE BINARY URL=BINARY '/alumnes/validar-descomptes/'
);
SET @history_group_count := (
  SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @history_group_url
);
SET @history_group_existing_id := (
  SELECT IF(COUNT(*)=1,MIN(ID),NULL) FROM apartats
  WHERE BINARY URL=BINARY @history_group_url
);
SET @history_leaf_count := (
  SELECT COUNT(*) FROM apartats
  WHERE BINARY URL IN (BINARY @history_leaf_url, BINARY @history_old_leaf_url)
);
SET @history_leaf_existing_id := (
  SELECT IF(COUNT(*)=1,MIN(ID),NULL) FROM apartats
  WHERE BINARY URL IN (BINARY @history_leaf_url, BINARY @history_old_leaf_url)
);
SET @history_saved_read := (SELECT ROLS_VISUALITZAR FROM apartats WHERE ID=@history_leaf_existing_id);
SET @history_saved_write := (SELECT ROLS_EDITAR FROM apartats WHERE ID=@history_leaf_existing_id);
SET @history_saved_message := (SELECT ROLS_ENVIAR_MSG FROM apartats WHERE ID=@history_leaf_existing_id);

SET @history_preflight_ok := IF(
  DATABASE()='intra_dev' AND @history_lock=1
  AND (SELECT COUNT(*) FROM information_schema.TABLES
       WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='apartats' AND ENGINE='InnoDB')=1
  AND @history_parent_count=1 AND @history_parent_level BETWEEN 1 AND 5
  AND @history_source_count=1
  AND @history_initial_read IS NOT NULL AND CHAR_LENGTH(@history_initial_read)<=20
  AND @history_group_count IN (0,1) AND @history_leaf_count IN (0,1)
  AND NOT EXISTS (
    SELECT 1 FROM apartats WHERE ID_NIVELL_PARE=@history_parent_id
      AND LOWER(TRIM(NOM)) IN ('historic','històric')
      AND BINARY URL<>BINARY @history_group_url
  )
  AND (@history_group_count=0 OR
       (SELECT COUNT(*) FROM apartats WHERE ID=@history_group_existing_id
         AND ID_NIVELL_PARE=@history_parent_id
         AND NIVELL=@history_parent_level+1)=1),
  1,0
);

SELECT DATABASE() AS db_activa, @history_preflight_ok AS preflight_ok,
       @history_parent_id AS dades_id, @history_group_count AS grup_existent,
       @history_leaf_count AS historic_existent;

-- No new permission strings, no MAX(ID)+1, no overwrite on a rerun.
SET @history_group_order := (
  SELECT COALESCE(MAX(ORDRE),0)+1 FROM apartats WHERE ID_NIVELL_PARE=@history_parent_id
);
INSERT INTO apartats
  (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,
   ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
SELECT '<i class="material-icons">history</i>','Històric',
       @history_parent_level+1,@history_group_url,@history_parent_id,
       @history_initial_read,'','',@history_group_order,CURRENT_TIMESTAMP
WHERE @history_preflight_ok=1 AND @history_group_count=0;

SET @history_group_id := (
  SELECT IF(COUNT(*)=1,MIN(ID),NULL) FROM apartats
  WHERE BINARY URL=BINARY @history_group_url
);
SET @history_leaf_order := (
  SELECT COALESCE(MAX(ORDRE),0)+1 FROM apartats WHERE ID_NIVELL_PARE=@history_group_id
);

INSERT INTO apartats
  (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,
   ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
SELECT '<i class="material-icons">history</i>','Validació de descomptes',
       @history_parent_level+2,@history_leaf_url,@history_group_id,
       @history_initial_read,'','',@history_leaf_order,CURRENT_TIMESTAMP
WHERE @history_preflight_ok=1 AND @history_group_id IS NOT NULL
  AND @history_leaf_count=0;

-- If an old history row exists, move that same row and preserve all its ACLs.
-- A previously configured canonical row also retains its chosen permissions.
UPDATE apartats
SET NOM='Validació de descomptes', URL=@history_leaf_url,
    NIVELL=@history_parent_level+2, ID_NIVELL_PARE=@history_group_id
WHERE @history_preflight_ok=1 AND @history_group_id IS NOT NULL
  AND ID=@history_leaf_existing_id
  AND BINARY URL IN (BINARY @history_leaf_url, BINARY @history_old_leaf_url)
  AND NOT (BINARY URL=BINARY @history_leaf_url
           AND NOM='Validació de descomptes'
           AND NIVELL=@history_parent_level+2 AND ID_NIVELL_PARE=@history_group_id);

-- Commit only the complete hierarchy; malformed/ambiguous preflight rolls back.
SET @history_postflight_ok := IF(
  @history_preflight_ok=1
  AND (SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @history_group_url
       AND ID_NIVELL_PARE=@history_parent_id AND NIVELL=@history_parent_level+1)=1
  AND (SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @history_leaf_url
       AND ID_NIVELL_PARE=@history_group_id AND NIVELL=@history_parent_level+2)=1
  AND (SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @history_old_leaf_url)=0
  AND (@history_leaf_count=0 OR
       (SELECT COUNT(*) FROM apartats WHERE ID=@history_leaf_existing_id
        AND (BINARY ROLS_VISUALITZAR <=> BINARY @history_saved_read)
        AND (BINARY ROLS_EDITAR <=> BINARY @history_saved_write)
        AND (BINARY ROLS_ENVIAR_MSG <=> BINARY @history_saved_message))=1),
  1,0
);
SET @history_finish := IF(@history_postflight_ok=1,'COMMIT','ROLLBACK');
PREPARE history_finish_statement FROM @history_finish;
EXECUTE history_finish_statement;
DEALLOCATE PREPARE history_finish_statement;
SELECT RELEASE_LOCK('intra_dev.discount_validation_history_menu') AS lock_released;

SELECT @history_postflight_ok AS applied_or_already_correct;
SELECT ID,NOM,URL,NIVELL,ID_NIVELL_PARE,
       ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE
FROM apartats
WHERE BINARY URL IN (BINARY '/dades/', BINARY @history_group_url, BINARY @history_leaf_url)
ORDER BY NIVELL,ORDRE,ID;
-- Expected: applied_or_already_correct=1 and exactly the three hierarchy rows.
-- Later changes to history READ belong to this leaf in Gestionar accessos.
-- The runtime page is read-only even if an existing row has a legacy WRITE ACL.
