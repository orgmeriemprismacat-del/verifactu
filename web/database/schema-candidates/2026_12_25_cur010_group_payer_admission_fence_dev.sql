-- HISTORICAL SQL-GUARD CANDIDATE. For the PHP-only release see 2026_12_28_cur010_php_tables_dev.sql and the qualified retirement runbook. Do not install these routines for the new path.
-- DEV only; install manually after the base and linked gift fence.
-- Existing native group payer owner still owns economic authorization.
-- Physical exclusion of legacy respGrups mutations for EVERY linked edition.
-- Qualify on MySQL 8 with InnoDB and an index beginning with inscripcions.IDPAG.
DELIMITER $$
CREATE PROCEDURE cur010_guard_group_payer(IN receipt_id BIGINT, IN new_binding TINYINT)
    READS SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE finished TINYINT DEFAULT 0;
    DECLARE member_id BIGINT;
    DECLARE edition_course VARCHAR(255);
    DECLARE admission CHAR(32);
    DECLARE edition_state VARCHAR(8);
    -- A shared receipt can span editions. This is a locking current read,
    -- never a single inferred anchor or a snapshot of the payer table.
    DECLARE linked CURSOR FOR
        SELECT i.ID,c.CURS,a.REQUEST_ID,c.ESTAT
        FROM inscripcions i LEFT JOIN curs c ON c.`ANY`=i.`ANY` AND c.MES=i.MES AND c.CURS=i.CURS
            LEFT JOIN intra_cur010_edition_admission a ON a.`ANY`=c.`ANY` AND a.MES=c.MES AND a.CURS=c.CURS
        WHERE i.IDPAG=receipt_id ORDER BY i.ID FOR SHARE;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET finished=1;
    IF receipt_id IS NOT NULL AND receipt_id>0 THEN
        OPEN linked;
        linked_rows: LOOP
            FETCH linked INTO member_id,edition_course,admission,edition_state;
            IF finished=1 THEN LEAVE linked_rows; END IF;
            IF member_id IS NULL OR edition_course IS NULL OR admission IS NOT NULL
                OR (new_binding=1 AND edition_state='0') THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='CUR010_GROUP_PAYER_SCOPE_BLOCKED';
            END IF;
        END LOOP;
        CLOSE linked;
    END IF;
END$$
CREATE TRIGGER cur010_group_payer_admission_insert BEFORE INSERT ON respGrups FOR EACH ROW
BEGIN
    CALL cur010_guard_group_payer(NEW.IDPAG,1);
END$$
CREATE TRIGGER cur010_group_payer_admission_update BEFORE UPDATE ON respGrups FOR EACH ROW
BEGIN
    CALL cur010_guard_group_payer(OLD.IDPAG,0);
    IF NOT (OLD.IDPAG <=> NEW.IDPAG) THEN
        CALL cur010_guard_group_payer(NEW.IDPAG,1);
    END IF;
END$$
CREATE TRIGGER cur010_group_payer_admission_delete BEFORE DELETE ON respGrups FOR EACH ROW
BEGIN
    CALL cur010_guard_group_payer(OLD.IDPAG,0);
END$$
CREATE FUNCTION cur010_aux_group_payer_admission_guard_ready() RETURNS TINYINT
    READS SQL DATA SQL SECURITY DEFINER
BEGIN
    DECLARE trigger_count INT DEFAULT 0;
    DECLARE engine_count INT DEFAULT 0;
    DECLARE procedure_count INT DEFAULT 0;
    DECLARE index_count INT DEFAULT 0;
    SELECT COUNT(*) INTO trigger_count FROM information_schema.TRIGGERS
        WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='respGrups' AND ACTION_TIMING='BEFORE'
        AND ((TRIGGER_NAME='cur010_group_payer_admission_insert' AND EVENT_MANIPULATION='INSERT')
          OR (TRIGGER_NAME='cur010_group_payer_admission_update' AND EVENT_MANIPULATION='UPDATE')
          OR (TRIGGER_NAME='cur010_group_payer_admission_delete' AND EVENT_MANIPULATION='DELETE'));
    SELECT COUNT(*) INTO engine_count FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='respGrups' AND ENGINE='InnoDB';
    SELECT COUNT(*) INTO index_count FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND COLUMN_NAME='IDPAG' AND SEQ_IN_INDEX=1;
    SELECT COUNT(*) INTO procedure_count FROM information_schema.ROUTINES
      WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME='cur010_guard_group_payer'
        AND ROUTINE_TYPE='PROCEDURE' AND ROUTINE_DEFINITION LIKE '%intra_cur010_edition_admission%';
    RETURN IF(procedure_count=1 AND cur010_aux_admission_guard_ready()=1 AND trigger_count=3 AND engine_count=1 AND index_count>0,1,0);
END$$
DELIMITER ;
-- Grant EXECUTE only of readiness to private CUR010 runtime; the trigger
-- definer must have narrowly scoped SELECT and EXECUTE. No app DDL/trigger.
-- Qualify two-session locks, current reads, old/new group scope, missing
-- edition, empty pre-enrollment group, rollback, deadlock/retry and grants.
