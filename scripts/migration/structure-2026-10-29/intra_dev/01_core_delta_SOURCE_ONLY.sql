-- STRUCTURE ONLY / SOURCE FOR REVIEW. Do not import unconditionally.
-- Use additive_schema_runner.py --domain intra with the reviewed physical plan.
-- No database selected; no seeds, roles, notifications, SIF events or ledger writes.

-- Operation: checks:intra_apartat_permission
-- Source: intranet/database/migrations/2026_10_29_000004_intra_dev_constraints_CANDIDATE.sql
-- SHA256: c99727a9a3d46907f7c0c65c3f3dee10dbd073d756aaf90d5ff28c0f2cda4806
ALTER TABLE `intra_apartat_permission`
  ADD CONSTRAINT `chk_intra_apartat_permission`
    CHECK (`PERMISSION` IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN'));

-- Operation: checks:intra_role_permission
-- Source: intranet/database/migrations/2026_10_29_000004_intra_dev_constraints_CANDIDATE.sql
-- SHA256: c99727a9a3d46907f7c0c65c3f3dee10dbd073d756aaf90d5ff28c0f2cda4806
ALTER TABLE `intra_role_permission`
  ADD CONSTRAINT `chk_intra_permission`
    CHECK (`PERMISSION` IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN'));

-- Operation: checks:intra_sif_action_journal
-- Source: intranet/database/migrations/2026_10_29_000004_intra_dev_constraints_CANDIDATE.sql
-- SHA256: c99727a9a3d46907f7c0c65c3f3dee10dbd073d756aaf90d5ff28c0f2cda4806
ALTER TABLE `intra_sif_action_journal`
  ADD CONSTRAINT `chk_intra_sif_action_status`
    CHECK (`STATUS` IN ('PENDING','ACKNOWLEDGED','FAILED','REVIEW_REQUIRED'));

-- Operation: checks:notificacions
-- Source: intranet/database/migrations/2026_10_29_000004_intra_dev_constraints_CANDIDATE.sql
-- SHA256: c99727a9a3d46907f7c0c65c3f3dee10dbd073d756aaf90d5ff28c0f2cda4806
ALTER TABLE `notificacions`
  ADD CONSTRAINT `chk_intra_notif_severity`
    CHECK (`SEVERITAT` IN ('LOW','MEDIUM','HIGH','CRITICAL')),
  ADD CONSTRAINT `chk_intra_notif_action`
    CHECK (`ACCIO_REQUERIDA` IN (0,1));

-- Operation: alter:notification_source_version
-- Source: intranet/database/migrations/2026_10_29_000005_add_notification_source_version.sql
-- SHA256: 5e1c9d3baf9467e0dd633978b84ca1f6ee32c3e5c07ae60377d853e943cd4403
ALTER TABLE notificacions
  ADD COLUMN ORIGEN_UPDATED_AT DATETIME(6) NULL DEFAULT NULL AFTER OCCURRED_AT,
  ADD INDEX idx_intra_notif_source_version (ORIGEN_SISTEMA, ORIGEN_UPDATED_AT);
