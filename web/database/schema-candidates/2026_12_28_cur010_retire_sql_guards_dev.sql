-- DEV only: manual, after qualified PHP release and real writer inventory / concurrency evidence.
-- Stop all writers; reconcile outstanding markers and roots before executing.
-- Do not run during deployment or automatically. No tables or data are removed.
DROP TRIGGER IF EXISTS `web_dev`.`cur010_admission_delete`;
DROP TRIGGER IF EXISTS `web_dev`.`cur010_admission_edition_delete`;
DROP TRIGGER IF EXISTS `web_dev`.`cur010_admission_edition_update`;
DROP TRIGGER IF EXISTS `web_dev`.`cur010_admission_insert`;
DROP TRIGGER IF EXISTS `web_dev`.`cur010_admission_update`;
DROP TRIGGER IF EXISTS `web_dev`.`cur010_gift_admission_delete`;
DROP TRIGGER IF EXISTS `web_dev`.`cur010_gift_admission_insert`;
DROP TRIGGER IF EXISTS `web_dev`.`cur010_gift_admission_update`;
DROP TRIGGER IF EXISTS `web_dev`.`cur010_group_payer_admission_delete`;
DROP TRIGGER IF EXISTS `web_dev`.`cur010_group_payer_admission_insert`;
DROP TRIGGER IF EXISTS `web_dev`.`cur010_group_payer_admission_update`;
DROP FUNCTION IF EXISTS `web_dev`.`cur010_aux_admission_guard_ready`;
DROP FUNCTION IF EXISTS `web_dev`.`cur010_aux_gift_admission_guard_ready`;
DROP FUNCTION IF EXISTS `web_dev`.`cur010_aux_group_payer_admission_guard_ready`;
DROP FUNCTION IF EXISTS `web_dev`.`cur010_specialist_academic_ready`;
DROP PROCEDURE IF EXISTS `web_dev`.`cur010_guard_gift_destination`;
DROP PROCEDURE IF EXISTS `web_dev`.`cur010_guard_group_payer`;
