-- HISTORICAL SQL-GUARD CANDIDATE. For the PHP-only release see 2026_12_28_cur010_php_tables_dev.sql and the qualified retirement runbook. Do not install these routines for the new path.
-- DEV ONLY; manually applied with writers stopped and no in-flight CUR010 root.
-- Requires 2026_12_25_cur010_admission_fence_dev.sql first.
-- Audit trigger definer and existing trigger body before replacement.
-- DDL is NOT transactional; keep all WEB/PAY/Intranet writers stopped until
-- original five triggers plus this replacement have been checked.
CREATE TABLE intra_cur010_specialist_academic (
    enrollment_id INT NOT NULL PRIMARY KEY,
    child_key CHAR(71) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    operation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    edition_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    idpag INT NOT NULL,
    owner ENUM('PACK','GRUP','USOC','REGAL') NOT NULL,
    actor VARCHAR(120) NOT NULL,
    approval_ref CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    decision_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Grant only SELECT, INSERT on this journal to the dedicated CUR010 private
-- WEB writer; no UPDATE/DELETE. The definer needs SELECT. No legacy writer grant.
DELIMITER $$
DROP TRIGGER cur010_admission_update$$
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
        SELECT ESTAT INTO edition_state FROM curs
          WHERE `ANY`=OLD.`ANY` AND MES=OLD.MES AND CURS=OLD.CURS FOR SHARE;
          SELECT REQUEST_ID INTO barrier FROM intra_cur010_edition_admission
          WHERE `ANY`=OLD.`ANY` AND MES=OLD.MES AND CURS=OLD.CURS FOR SHARE;
        IF edition_state='0' AND OLD.`INSC CURS`='X' AND NOT (NEW.`INSC CURS` <=> 'X') THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='CUR010_CANCELLED_EDITION_REACTIVATION_BLOCKED';
        END IF;
        IF NOT (OLD.`ANY` <=> NEW.`ANY` AND OLD.MES <=> NEW.MES AND OLD.CURS <=> NEW.CURS) THEN
            SELECT ESTAT INTO destination_state FROM curs
              WHERE `ANY`=NEW.`ANY` AND MES=NEW.MES AND CURS=NEW.CURS FOR SHARE;
              SELECT REQUEST_ID INTO destination_barrier FROM intra_cur010_edition_admission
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
                IF native_child=0 THEN
                    SELECT COUNT(*) INTO native_child FROM intra_cur010_specialist_academic
                      WHERE enrollment_id=OLD.ID AND idpag=OLD.IDPAG
                        AND BINARY actor=BINARY NEW.QUI_BAIXA
                        AND BINARY operation_id=BINARY barrier
                        AND BINARY edition_id=BINARY CONCAT(OLD.`ANY`,':',LPAD(OLD.MES,2,'0'),':',OLD.CURS)
                        AND IS_USED_LOCK(CONCAT('intra-cancel-2008:',OLD.ID))=CONNECTION_ID()
                        AND BINARY NEW.OBSERVACIONS=BINARY CONCAT(COALESCE(OLD.OBSERVACIONS,''),' [SIF_CUR010_NATIVE:',decision_hash,']')
                        AND ((owner='PACK' AND OLD.TIPUS_INSC='P')
                          OR (owner='GRUP' AND OLD.TIPUS_INSC='G')
                          OR (owner='USOC' AND OLD.TIPUS_DESC=4 AND OLD.USOC_PAYMENT_MODEL IN ('AFFILIATE_DISCOUNT','ENTITY_FINANCING'))
                          OR (owner='REGAL' AND OLD.TIPUS_INSC IN ('I','R')));
                END IF;
            END IF;
            IF native_child<>1 THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='CUR010_EDITION_MUTATION_BLOCKED';
            END IF;
        END IF;
    END IF;
END$$

CREATE FUNCTION cur010_specialist_academic_ready() RETURNS TINYINT
READS SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE trigger_count INT DEFAULT 0;
    SELECT COUNT(*) INTO trigger_count FROM information_schema.TRIGGERS
      WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME='cur010_admission_update'
      AND ACTION_STATEMENT LIKE '%intra_cur010_specialist_academic%'
      AND ACTION_STATEMENT LIKE '%intra_cur010_edition_admission%'
      AND ACTION_STATEMENT LIKE '%intra-cancel-2008:%';
    RETURN IF(trigger_count=1,1,0);
END$$
DELIMITER ;
-- Grant EXECUTE on cur010_specialist_academic_ready to the dedicated writer.
-- Function definer must be the reviewed trigger owner, not the runtime user.


