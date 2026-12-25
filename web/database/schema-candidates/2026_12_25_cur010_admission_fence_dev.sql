-- DEV ONLY. Manual candidate; do not execute as part of a code release.
-- Requires MySQL 8, InnoDB curs/inscripcions, exact unique edition key,
-- intra_course_cancellation_2008 journal, and reviewed trigger definer/grants.
-- No fiscal data, flag or root is changed. NULL means no CUR010 exclusion.
-- Install in web_dev only, after auditing existing triggers and open SIF roots.
ALTER TABLE curs ADD COLUMN CUR010_ADMISSION_REQUEST CHAR(32)
    CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL;

DELIMITER $$
CREATE TRIGGER cur010_admission_insert BEFORE INSERT ON inscripcions FOR EACH ROW
BEGIN
    DECLARE barrier CHAR(32) DEFAULT NULL;
    DECLARE edition_state VARCHAR(8) DEFAULT NULL;
    -- The current locking read serializes with the owner's UPDATE of curs.
    -- An absent course row leaves unrelated products to their native owner.
    SELECT CUR010_ADMISSION_REQUEST, ESTAT INTO barrier,edition_state FROM curs
      WHERE `ANY`=NEW.`ANY` AND MES=NEW.MES AND CURS=NEW.CURS FOR SHARE;
    IF barrier IS NOT NULL OR edition_state='0' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='CUR010_EDITION_ADMISSION_BLOCKED';
    END IF;
END$$

CREATE TRIGGER cur010_admission_update BEFORE UPDATE ON inscripcions FOR EACH ROW
BEGIN
    DECLARE barrier CHAR(32) DEFAULT NULL;
    DECLARE destination_barrier CHAR(32) DEFAULT NULL;
    DECLARE edition_state VARCHAR(8) DEFAULT NULL;
    DECLARE destination_state VARCHAR(8) DEFAULT NULL;
    DECLARE native_child INT DEFAULT 0;
    -- Do not interfere with ordinary non-scope profile/notification writes.
    IF NOT (OLD.`ANY` <=> NEW.`ANY` AND OLD.MES <=> NEW.MES AND OLD.CURS <=> NEW.CURS
        AND OLD.ID <=> NEW.ID AND OLD.IDPAG <=> NEW.IDPAG AND OLD.TIPUS_INSC <=> NEW.TIPUS_INSC
        AND OLD.DNI <=> NEW.DNI AND OLD.CORREU <=> NEW.CORREU AND OLD.NOM <=> NEW.NOM
        AND OLD.COGNOMS <=> NEW.COGNOMS AND OLD.usuari <=> NEW.usuari
        AND OLD.ENTITAT <=> NEW.ENTITAT AND OLD.TIPUS_DESC <=> NEW.TIPUS_DESC
        AND OLD.VALID_DESC <=> NEW.VALID_DESC AND OLD.USOC_PAYMENT_MODEL <=> NEW.USOC_PAYMENT_MODEL
        AND OLD.A_PAGAR <=> NEW.A_PAGAR AND OLD.PAGAMENT <=> NEW.PAGAMENT
        AND OLD.FRACCIO <=> NEW.FRACCIO AND OLD.FRACCIONAT <=> NEW.FRACCIONAT
        AND OLD.FACTURA_RELACIONADA <=> NEW.FACTURA_RELACIONADA
        AND OLD.pag_observacions <=> NEW.pag_observacions AND OLD.`DATA PAG` <=> NEW.`DATA PAG`
        AND OLD.GENERAT <=> NEW.GENERAT AND OLD.Grup <=> NEW.Grup
        AND OLD.`INSC CURS` <=> NEW.`INSC CURS` AND OLD.PERENNE <=> NEW.PERENNE
        AND OLD.DATA_BAIXA <=> NEW.DATA_BAIXA AND OLD.QUI_BAIXA <=> NEW.QUI_BAIXA
        AND OLD.MOTIU_BAIXA <=> NEW.MOTIU_BAIXA) THEN
        SELECT CUR010_ADMISSION_REQUEST, ESTAT INTO barrier,edition_state FROM curs
          WHERE `ANY`=OLD.`ANY` AND MES=OLD.MES AND CURS=OLD.CURS FOR SHARE;
        IF edition_state='0' AND OLD.`INSC CURS`='X' AND NOT (NEW.`INSC CURS` <=> 'X') THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='CUR010_CANCELLED_EDITION_REACTIVATION_BLOCKED';
        END IF;
        IF NOT (OLD.`ANY` <=> NEW.`ANY` AND OLD.MES <=> NEW.MES AND OLD.CURS <=> NEW.CURS) THEN
            SELECT CUR010_ADMISSION_REQUEST, ESTAT INTO destination_barrier,destination_state FROM curs
              WHERE `ANY`=NEW.`ANY` AND MES=NEW.MES AND CURS=NEW.CURS FOR SHARE;
            IF barrier IS NOT NULL OR destination_barrier IS NOT NULL OR destination_state='0' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='CUR010_EDITION_MOVE_BLOCKED';
            END IF;
        END IF;
        IF barrier IS NOT NULL THEN
            -- The ONLY allowed protected change is the original UC006
            -- academic closure, by its journal and exact frozen lot. No
            -- money/identity changes are allowed as part of that UPDATE.
            IF OLD.`INSC CURS`='0' AND NEW.`INSC CURS`='X' AND NEW.PERENNE='X'
                AND NEW.MOTIU_BAIXA='CURS ANUL·LAT' AND NEW.DATA_BAIXA IS NOT NULL
                AND OLD.ID <=> NEW.ID AND OLD.IDPAG <=> NEW.IDPAG AND OLD.TIPUS_INSC <=> NEW.TIPUS_INSC
                AND OLD.DNI <=> NEW.DNI AND OLD.CORREU <=> NEW.CORREU AND OLD.NOM <=> NEW.NOM
                AND OLD.COGNOMS <=> NEW.COGNOMS AND OLD.usuari <=> NEW.usuari
                AND OLD.ENTITAT <=> NEW.ENTITAT AND OLD.TIPUS_DESC <=> NEW.TIPUS_DESC
                AND OLD.VALID_DESC <=> NEW.VALID_DESC AND OLD.USOC_PAYMENT_MODEL <=> NEW.USOC_PAYMENT_MODEL
                AND OLD.A_PAGAR <=> NEW.A_PAGAR AND OLD.PAGAMENT <=> NEW.PAGAMENT
                AND OLD.FRACCIO <=> NEW.FRACCIO AND OLD.FRACCIONAT <=> NEW.FRACCIONAT
                AND OLD.FACTURA_RELACIONADA <=> NEW.FACTURA_RELACIONADA
                AND OLD.pag_observacions <=> NEW.pag_observacions AND OLD.`DATA PAG` <=> NEW.`DATA PAG`
                AND OLD.GENERAT <=> NEW.GENERAT AND OLD.Grup <=> NEW.Grup THEN
                SELECT COUNT(*) INTO native_child FROM intra_course_cancellation_2008
                  WHERE enrollment_id=OLD.ID AND phase IN ('ACADEMIC','BLOCKING_PAY','MOODLE_REVIEW')
                    AND BINARY actor=BINARY NEW.QUI_BAIXA
                    AND BINARY JSON_UNQUOTE(JSON_EXTRACT(decision_json,'$.course_cancellation.operation_id'))=BINARY barrier
                    AND BINARY JSON_UNQUOTE(JSON_EXTRACT(decision_json,'$.course_cancellation.edition_id'))
                        = BINARY CONCAT(OLD.`ANY`,':',OLD.MES,':',OLD.CURS)
                    AND BINARY JSON_UNQUOTE(JSON_EXTRACT(decision_json,'$.course_cancellation.baixa_request'))=BINARY request_id;
            END IF;
            IF native_child<>1 THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='CUR010_EDITION_MUTATION_BLOCKED';
            END IF;
        END IF;
    END IF;
END$$

CREATE TRIGGER cur010_admission_delete BEFORE DELETE ON inscripcions FOR EACH ROW
BEGIN
    DECLARE barrier CHAR(32) DEFAULT NULL;
    SELECT CUR010_ADMISSION_REQUEST INTO barrier FROM curs
      WHERE `ANY`=OLD.`ANY` AND MES=OLD.MES AND CURS=OLD.CURS FOR SHARE;
    IF barrier IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='CUR010_EDITION_DELETE_BLOCKED';
    END IF;
END$$
CREATE TRIGGER cur010_admission_edition_update BEFORE UPDATE ON curs FOR EACH ROW
BEGIN
    -- Marker changes themselves require the dedicated column grant.
    -- Finalizer changes only ESTAT to '0'; no independent edit of scope.
    IF OLD.CUR010_ADMISSION_REQUEST IS NOT NULL AND (
        NOT (OLD.`ANY` <=> NEW.`ANY` AND OLD.MES <=> NEW.MES AND OLD.CURS <=> NEW.CURS
            AND OLD.ID_AULA <=> NEW.ID_AULA AND OLD.DATAI <=> NEW.DATAI AND OLD.DATAF <=> NEW.DATAF
            AND OLD.HORES <=> NEW.HORES AND OLD.NOM_CURS <=> NEW.NOM_CURS)
        OR (NOT (OLD.ESTAT <=> NEW.ESTAT) AND NEW.ESTAT<>'0')
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='CUR010_EDITION_METADATA_BLOCKED';
    END IF;
END$$

CREATE TRIGGER cur010_admission_edition_delete BEFORE DELETE ON curs FOR EACH ROW
BEGIN
    IF OLD.CUR010_ADMISSION_REQUEST IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='CUR010_EDITION_METADATA_BLOCKED';
    END IF;
END$$
-- Definer must be the reviewed trigger owner, with TRIGGER privilege;
-- the CUR010 runtime gets EXECUTE only (not TRIGGER or DDL).
CREATE FUNCTION cur010_admission_guard_ready() RETURNS TINYINT
    READS SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE trigger_count INT DEFAULT 0;
    DECLARE engine_count INT DEFAULT 0;
    SELECT COUNT(*) INTO trigger_count FROM information_schema.TRIGGERS
      WHERE TRIGGER_SCHEMA=DATABASE() AND ACTION_TIMING='BEFORE'
        AND ((EVENT_OBJECT_TABLE='inscripcions' AND (
            (TRIGGER_NAME='cur010_admission_insert' AND EVENT_MANIPULATION='INSERT')
            OR (TRIGGER_NAME='cur010_admission_update' AND EVENT_MANIPULATION='UPDATE')
            OR (TRIGGER_NAME='cur010_admission_delete' AND EVENT_MANIPULATION='DELETE')))
          OR (EVENT_OBJECT_TABLE='curs' AND (
            (TRIGGER_NAME='cur010_admission_edition_update' AND EVENT_MANIPULATION='UPDATE')
            OR (TRIGGER_NAME='cur010_admission_edition_delete' AND EVENT_MANIPULATION='DELETE'))));
    SELECT COUNT(*) INTO engine_count FROM information_schema.TABLES
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('curs','inscripcions','intra_course_cancellation_2008')
        AND ENGINE='InnoDB';
    RETURN IF(trigger_count=5 AND engine_count=3,1,0);
END$$
DELIMITER ;
