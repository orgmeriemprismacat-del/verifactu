-- Additive repair: NotificacionsService.php INSERT/SELECT/UPDATE require this
-- source version. The 29/10 physical dump lacks it although canonical 000003
-- already declares it. No historical timestamp or notification is fabricated.
-- Use additive_schema_runner.py --domain intra after its reviewed physical plan.
-- No USE, feature flags, user grants, event delivery, DROP or data UPDATE.
ALTER TABLE notificacions
  ADD COLUMN ORIGEN_UPDATED_AT DATETIME(6) NULL DEFAULT NULL AFTER OCCURRED_AT,
  ADD INDEX idx_intra_notif_source_version (ORIGEN_SISTEMA, ORIGEN_UPDATED_AT);
