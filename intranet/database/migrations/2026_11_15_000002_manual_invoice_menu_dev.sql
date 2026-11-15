-- INTRA DEV · Facturació > Factures > Crear factura manual
-- Apply ONLY after verified code checkout + backup of apartats; never silently grant roles.
-- Preflight must return preflight_ok=1. Rerun cannot overwrite role assignments.
USE intra_dev;

SET @mi_parent_url := '/facturacio/';
SET @mi_group_url := '/facturacio/factures/';
SET @mi_leaf_url := '/facturacio/factures/crear-factura-manual/';
SET @mi_parent_count := (SELECT COUNT(*) FROM apartats WHERE BINARY URL = BINARY @mi_parent_url);
SET @mi_parent_id := (
    SELECT IF(COUNT(*)=1, MIN(ID), NULL) FROM apartats
    WHERE BINARY URL = BINARY @mi_parent_url
);
SET @mi_parent_level := (SELECT NIVELL FROM apartats WHERE ID = @mi_parent_id);
SET @mi_super_count := (SELECT COUNT(*) FROM rols WHERE UPPER(ROL)='SUPERADMIN');
SET @mi_super_id := (SELECT MIN(ID) FROM rols WHERE UPPER(ROL)='SUPERADMIN');
SET @mi_acl := CAST(@mi_super_id AS CHAR);
SET @mi_group_count := (SELECT COUNT(*) FROM apartats WHERE BINARY URL = BINARY @mi_group_url);
SET @mi_group_id_before := (
    SELECT MIN(ID) FROM apartats WHERE BINARY URL = BINARY @mi_group_url
);
SET @mi_leaf_count := (SELECT COUNT(*) FROM apartats WHERE BINARY URL = BINARY @mi_leaf_url);
SET @mi_preflight_ok := IF(
    DATABASE()='intra_dev'
    AND (SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA='intra_dev'
           AND TABLE_NAME IN ('apartats','rols') AND ENGINE='InnoDB')=2
    AND @mi_parent_count=1 AND @mi_parent_level BETWEEN 1 AND 5
    AND @mi_super_count=1 AND CHAR_LENGTH(@mi_acl) BETWEEN 1 AND 20
    AND @mi_group_count IN (0,1) AND @mi_leaf_count IN (0,1)
    AND (@mi_group_count=0 OR (
        SELECT COUNT(*) FROM apartats
        WHERE ID=@mi_group_id_before AND NOM='Factures'
          AND ID_NIVELL_PARE=@mi_parent_id AND NIVELL=@mi_parent_level+1
    )=1)
    AND (@mi_leaf_count=0 OR (
        SELECT COUNT(*) FROM apartats
        WHERE BINARY URL=BINARY @mi_leaf_url
          AND NOM='Crear factura manual'
          AND ID_NIVELL_PARE=@mi_group_id_before
          AND NIVELL=@mi_parent_level+2
    )=1),
    1,0
);
SELECT DATABASE() AS base_actual, @mi_preflight_ok AS preflight_ok,
       @mi_parent_id AS facturacio_id, @mi_group_count AS grup_existent,
       @mi_leaf_count AS pantalla_existent, @mi_acl AS rol_inicial;

START TRANSACTION;
INSERT INTO apartats
    (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,
     ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
SELECT '<i class="material-icons">receipt_long</i>','Factures',
       @mi_parent_level+1,@mi_group_url,@mi_parent_id,
       @mi_acl,'','',25,CURRENT_TIMESTAMP
WHERE @mi_preflight_ok=1
  AND NOT EXISTS (SELECT 1 FROM apartats WHERE BINARY URL=BINARY @mi_group_url);

SET @mi_group_id := (SELECT MIN(ID) FROM apartats WHERE BINARY URL=BINARY @mi_group_url);
SET @mi_group_ok := IF(
    (SELECT COUNT(*) FROM apartats
     WHERE BINARY URL=BINARY @mi_group_url AND NOM='Factures'
       AND ID_NIVELL_PARE=@mi_parent_id AND NIVELL=@mi_parent_level+1)=1,
    1,0
);

INSERT INTO apartats
    (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,
     ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
SELECT '<i class="material-icons">post_add</i>','Crear factura manual',
       @mi_parent_level+2,@mi_leaf_url,@mi_group_id,
       @mi_acl,@mi_acl,'',1,CURRENT_TIMESTAMP
WHERE @mi_preflight_ok=1 AND @mi_group_ok=1
  AND NOT EXISTS (SELECT 1 FROM apartats WHERE BINARY URL=BINARY @mi_leaf_url);
COMMIT;

SELECT ID,NOM,URL,NIVELL,ID_NIVELL_PARE,ROLS_VISUALITZAR,ROLS_EDITAR,ORDRE
FROM apartats
WHERE BINARY URL IN (
    BINARY '/facturacio/',
    BINARY '/facturacio/factures/',
    BINARY '/facturacio/factures/crear-factura-manual/'
)
ORDER BY NIVELL,ORDRE,ID;

-- Access for Secretaria/Gestió is granted separately via Gestionar accessos;
-- do not widen role CSV or infer SIF invoice_issue roles from this navigation.
