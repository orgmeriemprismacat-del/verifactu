-- PROPOSTA MANUAL #2023. NO EXECUTAR. NO MIGRACIÓ AUTOMÀTICA.
-- Revisió prèvia obligatòria: WEB DEV, InnoDB, schema, triggers i tots els
-- writers (incloent REPLACE/DELETE+INSERT, restauracions i imports).
-- Només una autoritat MySQL comuna web_dev/sif_dev/intra_dev.
-- No activar el flag d'escriptura ni el d'OTP abans de l'aprovació i QA.
SELECT DATABASE() AS selected_schema;
SELECT ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions';
SELECT TRIGGER_NAME,ACTION_TIMING,EVENT_MANIPULATION,ACTION_ORDER
FROM information_schema.TRIGGERS
WHERE EVENT_OBJECT_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='inscripcions';

-- Aturar si la columna/trigger de #2099 ja existeix; cal reconciliar-los,
-- NO afegir dos triggers de revisió ni reiniciar versions.
ALTER TABLE inscripcions
    ADD COLUMN ACADEMIC_IDENTITY_REVISION BIGINT UNSIGNED NOT NULL DEFAULT 1;

DELIMITER $$
CREATE TRIGGER inscripcions_academic_identity_revision_bu
BEFORE UPDATE ON inscripcions
FOR EACH ROW
BEGIN
    IF NOT (CAST(NEW.DNI AS BINARY) <=> CAST(OLD.DNI AS BINARY))
        OR NOT (CAST(NEW.CORREU AS BINARY) <=> CAST(OLD.CORREU AS BINARY))
        OR NOT (CAST(NEW.TIPUS_DOCUMENT AS BINARY) <=> CAST(OLD.TIPUS_DOCUMENT AS BINARY))
        OR NOT (CAST(NEW.PAIS_EMISSOR_DOCUMENT AS BINARY) <=> CAST(OLD.PAIS_EMISSOR_DOCUMENT AS BINARY)) THEN
        IF OLD.ACADEMIC_IDENTITY_REVISION = 18446744073709551615 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Academic identity revision exhausted';
        END IF;
        SET NEW.ACADEMIC_IDENTITY_REVISION = OLD.ACADEMIC_IDENTITY_REVISION + 1;
    ELSE
        SET NEW.ACADEMIC_IDENTITY_REVISION = OLD.ACADEMIC_IDENTITY_REVISION;
    END IF;
END$$
DELIMITER ;

CREATE TABLE academic_identity_correction_audit (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ENROLLMENT_ID INT NOT NULL,
    SCOPE_NAME ENUM('general','enrollment') NOT NULL,
    ACTOR_ID VARCHAR(150) NOT NULL,
    REVISION_BEFORE BIGINT UNSIGNED NOT NULL,
    REVISION_AFTER BIGINT UNSIGNED NOT NULL,
    BEFORE_HMAC CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    AFTER_HMAC CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    CHANGE_REASON VARCHAR(255) NOT NULL,
    CREATED_AT TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (ID),
    UNIQUE KEY uq_academic_identity_revision (ENROLLMENT_ID, REVISION_AFTER),
    CHECK (REVISION_AFTER = REVISION_BEFORE + 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Concedir al compte dedicat únicament SELECT a les referències inventariades,
-- UPDATE(DNI,CORREU) a web_dev.inscripcions i INSERT/SELECT a l'auditoria.
-- Sense UPDATE/DELETE a l'auditoria, ni cap escriptura SIF/INTRA.
-- Sense GRANT automàtic. La raó és informació privada de gestió.
