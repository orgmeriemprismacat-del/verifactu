-- INTRA_DEV / canvi de ruta SUPERADMIN (despres de rol=78 i auditoria).
-- Només DML, sense ALTER, CREATE, PROCEDURE, TRIGGER ni information_schema.
-- Compatible amb reexecucions, no modifica cap rol ni cap contrasenya.
-- IMPORTANT: desplegar abans el codi de main que admet les dues rutes.
-- Còpia de seguretat de la fila 125 de 'apartats' abans d'executar.
USE `intra_dev`;

SET @route_ok := IF(
  DATABASE() = 'intra_dev'
  AND (SELECT COUNT(*) FROM rols WHERE ID = 78 AND ROL = 'SUPERADMIN') = 1
  AND (SELECT COUNT(*) FROM apartats
       WHERE URL IN ('/gestionar-accessos.php',
                     '/superadministracio/gestionar-accessos/')) = 1
  AND (SELECT COUNT(*) FROM apartats
       WHERE ID = 125 AND NOM = 'Superadministració'
         AND URL IN ('/gestionar-accessos.php',
                     '/superadministracio/gestionar-accessos/')
         AND ROLS_VISUALITZAR = '78'
         AND ROLS_EDITAR = '78'
         AND ROLS_ENVIAR_MSG = '78') = 1,
  1, 0
);

SELECT @route_ok AS PRECHECK_ROUTE;

START TRANSACTION;
UPDATE apartats
SET URL = '/superadministracio/gestionar-accessos/'
WHERE @route_ok = 1
  AND ID = 125
  AND URL = '/gestionar-accessos.php'
  AND NOM = 'Superadministració'
  AND ROLS_VISUALITZAR = '78'
  AND ROLS_EDITAR = '78'
  AND ROLS_ENVIAR_MSG = '78';

SELECT ID, NOM, URL,
       ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG
FROM apartats
WHERE ID = 125;
COMMIT;

-- Esperat: PRECHECK_ROUTE=1, ID=125,
-- URL=/superadministracio/gestionar-accessos/, les tres ACL='78'.
