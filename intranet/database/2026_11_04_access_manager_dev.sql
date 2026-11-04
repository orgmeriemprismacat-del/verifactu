-- DEV ONLY: apply through phpMyAdmin in intra_dev (never WEB/SIF).
-- Requires both user rows to be present and no unauthorized holders.
-- A failing precondition raises SQLSTATE 45000 and rolls back.
CREATE TABLE IF NOT EXISTS access_manager_audit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor VARCHAR(100) NOT NULL,
  target_user VARCHAR(100) NOT NULL,
  action_code VARCHAR(40) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_access_manager_actor_created (actor, created_at),
  INDEX idx_access_manager_target_created (target_user, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS apply_access_manager_dev;
DELIMITER $$
CREATE PROCEDURE apply_access_manager_dev()
BEGIN
  DECLARE owner_count INT DEFAULT 0;
  DECLARE unapproved_count INT DEFAULT 0;
  DECLARE updated_count INT DEFAULT 0;
  START TRANSACTION;
  SELECT COUNT(DISTINCT LOWER(USUARI)) INTO owner_count
  FROM usuaris
  WHERE LOWER(USUARI) IN ('77922662l', 'meriem_developer');
  SELECT COUNT(*) INTO unapproved_count
  FROM usuaris
  WHERE CONCAT('|', UPPER(COALESCE(ROLS, '')), '|') LIKE '%|SUPERADMIN_INFORMATIC|%'
    AND LOWER(USUARI) NOT IN ('77922662l', 'meriem_developer');
  IF owner_count <> 2 OR unapproved_count <> 0 THEN
    ROLLBACK;
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Access manager identity preflight failed';
  END IF;
  UPDATE usuaris
  SET ROLS = CONCAT(
    TRIM(BOTH '|' FROM COALESCE(ROLS, '')),
    IF(TRIM(BOTH '|' FROM COALESCE(ROLS, '')) = '', '', '|'),
    'SUPERADMIN_INFORMATIC'
  )
  WHERE LOWER(USUARI) IN ('77922662l','meriem_developer')
    AND FIND_IN_SET('SUPERADMIN_INFORMATIC', REPLACE(UPPER(COALESCE(ROLS,'')), '|', ',')) = 0;
  SET updated_count = ROW_COUNT();
  IF updated_count < 0 OR updated_count > 2 THEN
    ROLLBACK;
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unexpected update count';
  END IF;
  COMMIT;
END$$
DELIMITER ;
CALL apply_access_manager_dev();
DROP PROCEDURE apply_access_manager_dev;

-- VERIFY after successful application:
SELECT USUARI, ROLS FROM usuaris
WHERE LOWER(USUARI) IN ('77922662l','meriem_developer');
SELECT USUARI FROM usuaris
WHERE CONCAT('|', UPPER(COALESCE(ROLS, '')), '|') LIKE '%|SUPERADMIN_INFORMATIC|%';
