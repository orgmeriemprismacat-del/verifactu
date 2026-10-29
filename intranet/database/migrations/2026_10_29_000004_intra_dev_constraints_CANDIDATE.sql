-- CANDIDATE DDL / NEVER EXECUTE UNCONDITIONALLY.
-- Export 28/10/2026 shows 17 tables but no CHECK definitions.
-- FIRST run ../diagnostics/2026_10_29_intra_dev_constraints_readonly.sql.
-- STOP if constraint already exists, data violate rule or DDL differs.
-- MySQL 8 ALTER TABLE commits implicitly: backup and isolated trial required.
-- Never run as generic all-pending migrations. No data or privileges added.
USE `intra_dev`;

ALTER TABLE `intra_apartat_permission`
  ADD CONSTRAINT `chk_intra_apartat_permission`
    CHECK (`PERMISSION` IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN'));

ALTER TABLE `intra_role_permission`
  ADD CONSTRAINT `chk_intra_permission`
    CHECK (`PERMISSION` IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN'));

ALTER TABLE `intra_sif_action_journal`
  ADD CONSTRAINT `chk_intra_sif_action_status`
    CHECK (`STATUS` IN ('PENDING','ACKNOWLEDGED','FAILED','REVIEW_REQUIRED'));

ALTER TABLE `notificacions`
  ADD CONSTRAINT `chk_intra_notif_severity`
    CHECK (`SEVERITAT` IN ('LOW','MEDIUM','HIGH','CRITICAL')),
  ADD CONSTRAINT `chk_intra_notif_action`
    CHECK (`ACCIO_REQUERIDA` IN (0,1));

-- Separate review: ORIGEN_UPDATED_AT plus idx_intra_notif_source_version
-- exists in 000003 notifications DDL but not physical dump/greenfield.
-- Do not add until the selected source projection contract is reconciled.
