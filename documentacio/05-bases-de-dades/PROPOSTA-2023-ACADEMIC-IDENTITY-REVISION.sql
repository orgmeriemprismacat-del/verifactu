-- #2023 PROPOSTA / NO APLICAR. No és una migració aprovada ni automatitzada.
-- Exclusivament WEB DEV després d'inventariar writers, triggers i DDL físic.
-- La columna i el trigger són requisit previ a qualsevol activació del guard PAY.
-- Executar les tres consultes de diagnòstic per separat; ATURAR si no coincideix
-- l'entorn o existeix columna/trigger incompatible. No exportar dades personals.
SELECT DATABASE() AS selected_schema;
SELECT ENGINE, TABLE_COLLATION FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions';
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
AND TABLE_NAME='inscripcions' AND COLUMN_NAME IN ('ID','DNI','CORREU','ACADEMIC_IDENTITY_REVISION');
SELECT TRIGGER_NAME,ACTION_TIMING,EVENT_MANIPULATION,ACTION_ORDER
FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA=DATABASE()
AND EVENT_OBJECT_TABLE='inscripcions';

-- DDL candidat: no executar fins aprovació explícita. DDL no transaccional.
-- Revisar triggers coexistents i ordre: la revisió ha de veure els valors finals.
ALTER TABLE inscripcions
    ADD COLUMN ACADEMIC_IDENTITY_REVISION BIGINT UNSIGNED NOT NULL DEFAULT 1;

-- MySQL client DELIMITER; a phpMyAdmin executar CREATE TRIGGER com a unitat.
DELIMITER $$
CREATE TRIGGER inscripcions_academic_identity_revision_bu
BEFORE UPDATE ON inscripcions
FOR EACH ROW
BEGIN
    IF NOT (CAST(NEW.DNI AS BINARY) <=> CAST(OLD.DNI AS BINARY))
        OR NOT (CAST(NEW.CORREU AS BINARY) <=> CAST(OLD.CORREU AS BINARY)) THEN
        IF OLD.ACADEMIC_IDENTITY_REVISION = 18446744073709551615 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Academic identity revision exhausted';
        END IF;
        SET NEW.ACADEMIC_IDENTITY_REVISION = OLD.ACADEMIC_IDENTITY_REVISION + 1;
    ELSE
        SET NEW.ACADEMIC_IDENTITY_REVISION = OLD.ACADEMIC_IDENTITY_REVISION;
    END IF;
END$$
DELIMITER ;

-- NO DROP / rollback automàtic. No es pot tornar a activar una sessió antiga
-- desactivant el guard després d'habilitar l'editor. Aturar primer les edicions,
-- drenar sessions/reptes i revisar restauracions o substitució de files.
-- MyISAM no és transaccional davant fallades: falta protocol durable d'auditoria.
-- DELETE+INSERT/REPLACE, restauracions de BD i reutilització d'ID poden reiniciar
-- el comptador: inventariar/prohibir o reconciliar abans de qualsevol GO.
