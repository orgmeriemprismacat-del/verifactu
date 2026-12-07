-- INTRA_DEV / SUPERADMIN / AUDITORIA (després de l'assignació del rol 78).
-- Sense ALTER TABLE, information_schema, procediments ni triggers.
-- No modifica cap usuari, rol, apartat ni contrasenya.
-- Abans de CREATE: comprovar amb SHOW TABLES si ja existia la taula.
-- Fer còpia de seguretat si la taula ja existeix.
USE `intra_dev`;

SHOW TABLES LIKE 'access_manager_audit';

CREATE TABLE IF NOT EXISTS `access_manager_audit` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor` VARCHAR(100) NOT NULL,
  `target_user` VARCHAR(100) NOT NULL,
  `action_code` VARCHAR(40) NOT NULL,
  `before_value` TEXT NULL,
  `after_value` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_access_manager_actor_created` (`actor`, `created_at`),
  INDEX `idx_access_manager_target_created` (`target_user`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Comprovar la forma real; CREATE IF NOT EXISTS no repara esquemes antics.
SHOW CREATE TABLE `access_manager_audit`;
SHOW COLUMNS FROM `access_manager_audit`;

-- Esperat: id, actor, target_user, action_code, before_value,
-- after_value, created_at. No activar el panell si falta cap camp.
