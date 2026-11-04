-- Execute after 2026_11_04_access_manager_dev.sql.
-- Additional columns required by the per-apartat editor audit.
USE intra_dev;
ALTER TABLE access_manager_audit
  ADD COLUMN before_value TEXT NULL,
  ADD COLUMN after_value TEXT NULL;
ALTER TABLE apartats
  MODIFY ROLS_EDITAR VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1',
  MODIFY ROLS_ENVIAR_MSG VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1';
