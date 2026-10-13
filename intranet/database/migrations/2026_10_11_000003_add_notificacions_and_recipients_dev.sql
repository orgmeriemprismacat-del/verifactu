-- INTRANET DEV (2026-10-11): notificacions de la intranet + projeccio minima d'incidencies SIF.
-- Migracio ADDITIVA per a una BD intra_dev JA creada. NO reimportar el greenfield.
-- Requereix MySQL 8, les taules usuaris i InnoDB. NO executar a produccio.
-- No copia factures, diners, dades fiscals, evidencies ni les accions del SIF.
-- Executar una sola vegada, despres de:
--   SELECT DATABASE(); -- ha de ser intra_dev
--   SHOW TABLES LIKE 'usuaris';
--   SHOW TABLES LIKE 'notificacions'; -- no ha d'existir
--   SHOW TABLES LIKE 'notificacions_usuaris'; -- no ha d'existir
-- Els CREATE TABLE sense IF NOT EXISTS fallen si existeix una taula; no amaguen divergencies.
USE `intra_dev`;

-- Un avís canonitzat per esdeveniment d'origen. Els avisos SIF són projeccions
-- sense autoritat fiscal; l'incident continua al SIF (errors_verifactu).
CREATE TABLE `notificacions` (
  `ID` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `UUID_NOTIFICACIO` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `ORIGEN_SISTEMA` VARCHAR(30) NOT NULL,
  `ID_EVENT_ORIGEN` VARCHAR(140) COLLATE utf8mb4_bin NOT NULL,
  `UUID_INCIDENCIA_SIF` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `CORRELATION_ID` VARCHAR(120) COLLATE utf8mb4_bin DEFAULT NULL,
  `CATEGORIA` VARCHAR(60) NOT NULL,
  `CODI` VARCHAR(80) DEFAULT NULL,
  `SEVERITAT` VARCHAR(20) NOT NULL DEFAULT 'MEDIUM',
  `ESTAT_ORIGEN` VARCHAR(32) DEFAULT NULL,
  `TITOL` VARCHAR(200) NOT NULL,
  `MISSATGE` TEXT NOT NULL,
  `RECURS_TIPUS` VARCHAR(40) DEFAULT NULL,
  `RECURS_ID` VARCHAR(120) DEFAULT NULL,
  `URL_DESTI` VARCHAR(400) DEFAULT NULL,
  `ACCIO_REQUERIDA` TINYINT(1) NOT NULL DEFAULT 0,
  `OCCURRED_AT` DATETIME(6) NOT NULL,
  `ORIGEN_UPDATED_AT` DATETIME(6) DEFAULT NULL,
  `SYNCED_AT` DATETIME(6) DEFAULT NULL,
  `CREATED_AT` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `UPDATED_AT` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
    ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`ID`),
  UNIQUE KEY `uq_intra_notif_uuid` (`UUID_NOTIFICACIO`),
  UNIQUE KEY `uq_intra_notif_origin_event` (`ORIGEN_SISTEMA`, `ID_EVENT_ORIGEN`),
  KEY `idx_intra_notif_sif_incident` (`UUID_INCIDENCIA_SIF`),
  KEY `idx_intra_notif_correlation` (`CORRELATION_ID`),
  KEY `idx_intra_notif_source_version` (`ORIGEN_SISTEMA`, `ORIGEN_UPDATED_AT`),
  KEY `idx_intra_notif_origin_status` (`ORIGEN_SISTEMA`, `ESTAT_ORIGEN`, `CREATED_AT`),
  KEY `idx_intra_notif_severity` (`SEVERITAT`, `CREATED_AT`),
  KEY `idx_intra_notif_resource` (`RECURS_TIPUS`, `RECURS_ID`),
  CONSTRAINT `chk_intra_notif_severity` CHECK
    (`SEVERITAT` IN ('LOW', 'MEDIUM', 'HIGH', 'CRITICAL')),
  CONSTRAINT `chk_intra_notif_action` CHECK (`ACCIO_REQUERIDA` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estat de visualitzacio PER PERSONA: llegir/descartar no equival
-- a resoldre un error ni a canviar l'estat de l'incident del SIF.
-- L'audiencia (usuaris autoritzats) es resol al backend, no per FK a un altre host.
CREATE TABLE `notificacions_usuaris` (
  `NOTIFICACIO_ID` BIGINT UNSIGNED NOT NULL,
  `USUARI_ID` INT NOT NULL,
  `ASSIGNADA_AT` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `VISTA_AT` DATETIME(6) DEFAULT NULL,
  `LLEGIDA_AT` DATETIME(6) DEFAULT NULL,
  `DESCARTADA_AT` DATETIME(6) DEFAULT NULL,
  `CONFIRMADA_AT` DATETIME(6) DEFAULT NULL,
  PRIMARY KEY (`NOTIFICACIO_ID`, `USUARI_ID`),
  KEY `idx_intra_notif_user_pending` (`USUARI_ID`, `LLEGIDA_AT`, `DESCARTADA_AT`),
  KEY `idx_intra_notif_user_assigned` (`USUARI_ID`, `ASSIGNADA_AT`),
  CONSTRAINT `fk_intra_notif_recipient_notification`
    FOREIGN KEY (`NOTIFICACIO_ID`) REFERENCES `notificacions` (`ID`)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT `fk_intra_notif_recipient_user`
    FOREIGN KEY (`USUARI_ID`) REFERENCES `usuaris` (`ID`)
    ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- POSTCHECK:
-- SHOW CREATE TABLE notificacions;
-- SHOW CREATE TABLE notificacions_usuaris;
-- SELECT COUNT(*) FROM notificacions; -- 0 fins activar writers
-- SELECT COUNT(*) FROM notificacions_usuaris; -- 0 fins activar destinataris
-- El DDL NO activa captura d'errors, sincronitzacio, correus, reintents ni interfície.
