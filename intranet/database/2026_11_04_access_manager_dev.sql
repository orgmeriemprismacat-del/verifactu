-- INTRANET / DEV ONLY / Gestor d'accessos
-- Run against intra_dev, after confirming both exact identities exist.
-- This script is intentionally not a schema migration for SIF or WEB.
-- PRECHECK (must return exactly 2 distinct rows; do not run updates otherwise):
SELECT USUARI, ROLS FROM usuaris
WHERE LOWER(USUARI) IN ('77922662l','meriem_developer');
-- PRECHECK: ensure there is no unapproved assignment
SELECT USUARI FROM usuaris WHERE CONCAT('|', UPPER(COALESCE(ROLS,'')), '|')
LIKE '%|GESTOR_ACCESSOS|%'
AND LOWER(USUARI) NOT IN ('77922662l','meriem_developer');

CREATE TABLE IF NOT EXISTS access_manager_audit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor VARCHAR(100) NOT NULL,
  target_user VARCHAR(100) NOT NULL,
  action_code VARCHAR(40) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(id),
  INDEX idx_access_manager_actor_created(actor, created_at),
  INDEX idx_access_manager_target_created(target_user, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Apply ONLY when both prechecks are verified and the table above exists.
START TRANSACTION;
UPDATE usuaris
SET ROLS = CONCAT(
  TRIM(BOTH '|' FROM COALESCE(ROLS,'')),
  IF(TRIM(BOTH '|' FROM COALESCE(ROLS,'')) = '', '', '|'),
  'GESTOR_ACCESSOS'
)
WHERE LOWER(USUARI) IN ('77922662l','meriem_developer')
  AND FIND_IN_SET('GESTOR_ACCESSOS', REPLACE(UPPER(COALESCE(ROLS,'')),'|',',')) = 0;
SELECT ROW_COUNT() AS affected_rows_review;
SELECT USUARI, ROLS FROM usuaris WHERE LOWER(USUARI) IN ('77922662l','meriem_developer');
-- Commit only after verifying that both accounts have the role exactly once.
-- COMMIT;
-- On discrepancy use ROLLBACK; then investigate users, not an automatic grant.
ROLLBACK;

-- Subsequent explicit and audited deployment must use COMMIT instead of ROLLBACK.
-- Credential writer must be configured separately with a restricted database user.
