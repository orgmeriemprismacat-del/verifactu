-- INTRANET DEV / Fase 1 de 2 / SCHEMA.
-- Sense PROCEDURE, FUNCTION, TRIGGER ni permisos especials de rutines.
-- Executar NOMÉS a intra_dev, després de copiar les taules rols, usuaris i apartats.
-- DDL fa COMMIT implícit: no es pot desfer amb ROLLBACK.
-- La fase 1 NO assigna cap rol, NO crea un apartat i NO canvia cap contrasenya.
USE `intra_dev`;

-- Conservar explícitament el format legacy de rols: IDs separats per "|".
-- Ampliar els camps perquè el nou ID no truncï cap llista ja existent.
ALTER TABLE `usuaris`
  MODIFY `ROLS` VARCHAR(255)
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;

ALTER TABLE `apartats`
  MODIFY `ROLS_VISUALITZAR` VARCHAR(255)
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1',
  MODIFY `ROLS_EDITAR` VARCHAR(255)
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1',
  MODIFY `ROLS_ENVIAR_MSG` VARCHAR(255)
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1';

-- Auditoria del panell. No guarda mai les contrasenyes.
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

-- POSTFLIGHT: aquests cinc camps han d'existir.
-- Les 3 ACL i usuaris.ROLS han de tenir capacitat >= 255.
SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='intra_dev' AND (
 (TABLE_NAME='apartats' AND COLUMN_NAME IN
   ('ROLS_VISUALITZAR','ROLS_EDITAR','ROLS_ENVIAR_MSG'))
 OR (TABLE_NAME='usuaris' AND COLUMN_NAME='ROLS')
 OR (TABLE_NAME='access_manager_audit' AND COLUMN_NAME IN
   ('before_value','after_value'))
)
ORDER BY TABLE_NAME, COLUMN_NAME;
