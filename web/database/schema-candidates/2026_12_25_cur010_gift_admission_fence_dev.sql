-- HISTORICAL SQL-GUARD CANDIDATE. For the PHP-only release see 2026_12_28_cur010_php_tables_dev.sql and the qualified retirement runbook. Do not install these routines for the new path.
-- DEV only, manually installed after the base CUR010 candidate and grant review.
-- No data migration. Existing unbound gift purchases are unaffected.
DELIMITER $$
CREATE PROCEDURE cur010_guard_gift_destination(IN enrollment_id BIGINT, IN new_binding TINYINT)
    READS SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE admission CHAR(32) DEFAULT NULL;
    DECLARE edition_state VARCHAR(8) DEFAULT NULL;
    DECLARE found_id BIGINT DEFAULT NULL;
    IF enrollment_id IS NOT NULL AND enrollment_id>0 THEN
        -- Lock both the actual enrollment and its edition, not a gift price,
        -- purchaser, or displayed course code. Missing links fail closed.
        SELECT i.ID,a.REQUEST_ID,c.ESTAT INTO found_id,admission,edition_state
            FROM inscripcions i JOIN curs c ON c.`ANY`=i.`ANY` AND c.MES=i.MES AND c.CURS=i.CURS
            LEFT JOIN intra_cur010_edition_admission a ON a.`ANY`=c.`ANY` AND a.MES=c.MES AND a.CURS=c.CURS
            WHERE i.ID=enrollment_id FOR SHARE;
        IF found_id IS NULL OR admission IS NOT NULL OR (new_binding=1 AND edition_state='0') THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='CUR010_GIFT_DESTINATION_BLOCKED';
        END IF;
    END IF;
END$$
CREATE TRIGGER cur010_gift_admission_insert BEFORE INSERT ON regal FOR EACH ROW
BEGIN
    CALL cur010_guard_gift_destination(NEW.USAT,1);
END$$
CREATE TRIGGER cur010_gift_admission_update BEFORE UPDATE ON regal FOR EACH ROW
BEGIN
    -- Protect any linked gift mutation, including purchaser, payment,
    -- entitlement and reassignment. No guessed list of economic columns.
    CALL cur010_guard_gift_destination(OLD.USAT,0);
    IF NOT (OLD.USAT <=> NEW.USAT) THEN
        CALL cur010_guard_gift_destination(NEW.USAT,1);
    END IF;
END$$
CREATE TRIGGER cur010_gift_admission_delete BEFORE DELETE ON regal FOR EACH ROW
BEGIN
    CALL cur010_guard_gift_destination(OLD.USAT,0);
END$$
CREATE FUNCTION cur010_aux_gift_admission_guard_ready() RETURNS TINYINT
    READS SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE trigger_count INT DEFAULT 0;
    DECLARE engine_count INT DEFAULT 0;
    DECLARE procedure_count INT DEFAULT 0;
    SELECT COUNT(*) INTO trigger_count FROM information_schema.TRIGGERS
        WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='regal' AND ACTION_TIMING='BEFORE'
        AND ((TRIGGER_NAME='cur010_gift_admission_insert' AND EVENT_MANIPULATION='INSERT')
          OR (TRIGGER_NAME='cur010_gift_admission_update' AND EVENT_MANIPULATION='UPDATE')
          OR (TRIGGER_NAME='cur010_gift_admission_delete' AND EVENT_MANIPULATION='DELETE'));
    SELECT COUNT(*) INTO engine_count FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal' AND ENGINE='InnoDB';
    SELECT COUNT(*) INTO procedure_count FROM information_schema.ROUTINES
      WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME='cur010_guard_gift_destination'
        AND ROUTINE_TYPE='PROCEDURE' AND ROUTINE_DEFINITION LIKE '%intra_cur010_edition_admission%';
    RETURN IF(procedure_count=1 AND cur010_aux_admission_guard_ready()=1 AND trigger_count=3 AND engine_count=1,1,0);
END$$
DELIMITER ;
-- Grant EXECUTE of the readiness function to the private runtime only.
-- The trigger definer needs EXECUTE of the guard procedure and narrowly
-- scoped SELECT on the linked enrollment and course. No app TRIGGER/DDL.
