-- WEB · 8 triggers d'immutabilitat
-- SOURCE_ONLY: DDL canònic per revisar; NO importar aquest fitxer directament.
-- Aplicació: additive_schema_runner.py amb pla físic revisat.
-- L'executor conserva objectes equivalents i atura parcials/divergents.
-- Cap dades, seed, recompte IDPAG ni escriptura al ledger.

-- operation: trigger:uc044_history_no_update
-- source: web/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_history.sql
-- source_sha256: 222c9836c23a8b64afcd9eb8a57aee04b7948109734862147baa2c1271a60147
DELIMITER $$
CREATE TRIGGER uc044_history_no_update BEFORE UPDATE ON fact_relation_maintenance_event
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='UC044_HISTORY_IMMUTABLE'$$
DELIMITER ;

-- operation: trigger:uc044_history_no_delete
-- source: web/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_history.sql
-- source_sha256: 222c9836c23a8b64afcd9eb8a57aee04b7948109734862147baa2c1271a60147
DELIMITER $$
CREATE TRIGGER uc044_history_no_delete BEFORE DELETE ON fact_relation_maintenance_event
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='UC044_HISTORY_IMMUTABLE'$$
DELIMITER ;

-- operation: trigger:trg_uc020c_stack_no_update
-- source: web/database/migrations/2026_10_17_course_enrollment_stacked_coupon_snapshot.sql
-- source_sha256: 1954b3f5d0e0f31c139af8e39a72be803919f8a11ada30c28a786e862342180c
DELIMITER $$
CREATE TRIGGER trg_uc020c_stack_no_update
BEFORE UPDATE ON course_enrollment_stacked_coupon_snapshot
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'UC020C_STACKED_SNAPSHOT_IMMUTABLE_UPDATE'$$
DELIMITER ;

-- operation: trigger:trg_uc020c_stack_no_delete
-- source: web/database/migrations/2026_10_17_course_enrollment_stacked_coupon_snapshot.sql
-- source_sha256: 1954b3f5d0e0f31c139af8e39a72be803919f8a11ada30c28a786e862342180c
DELIMITER $$
CREATE TRIGGER trg_uc020c_stack_no_delete
BEFORE DELETE ON course_enrollment_stacked_coupon_snapshot
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'UC020C_STACKED_SNAPSHOT_IMMUTABLE_DELETE'$$
DELIMITER ;

-- operation: trigger:trg_uc019_affiliate_price_no_update
-- source: web/database/migrations/2026_10_17_uc019_affiliate_enrollment_price_snapshot.sql
-- source_sha256: 081bff3f20b613a59a297b315219ce02edb158b7b2d33c792ab458db0249607a
DELIMITER $$
CREATE TRIGGER trg_uc019_affiliate_price_no_update
BEFORE UPDATE ON usoc_affiliate_enrollment_price_snapshot
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC019 affiliate price snapshot is immutable';
END$$
DELIMITER ;

-- operation: trigger:trg_uc019_affiliate_price_no_delete
-- source: web/database/migrations/2026_10_17_uc019_affiliate_enrollment_price_snapshot.sql
-- source_sha256: 081bff3f20b613a59a297b315219ce02edb158b7b2d33c792ab458db0249607a
DELIMITER $$
CREATE TRIGGER trg_uc019_affiliate_price_no_delete
BEFORE DELETE ON usoc_affiliate_enrollment_price_snapshot
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC019 affiliate price snapshot cannot be deleted';
END$$
DELIMITER ;

-- operation: trigger:trg_uc020c_temporal_no_update
-- source: web/database/migrations/2026_10_17_course_enrollment_temporal_immutability.sql
-- source_sha256: 03fe858447e0d5a4fe80ec52e55751ffa68a0e0ad3a62a7f04476adeaa51c349
DELIMITER $$
CREATE TRIGGER trg_uc020c_temporal_no_update
BEFORE UPDATE ON course_enrollment_temporal_snapshot
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'UC020C_TEMPORAL_SNAPSHOT_IMMUTABLE_UPDATE'$$
DELIMITER ;

-- operation: trigger:trg_uc020c_temporal_no_delete
-- source: web/database/migrations/2026_10_17_course_enrollment_temporal_immutability.sql
-- source_sha256: 03fe858447e0d5a4fe80ec52e55751ffa68a0e0ad3a62a7f04476adeaa51c349
DELIMITER $$
CREATE TRIGGER trg_uc020c_temporal_no_delete
BEFORE DELETE ON course_enrollment_temporal_snapshot
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'UC020C_TEMPORAL_SNAPSHOT_IMMUTABLE_DELETE'$$
DELIMITER ;
