-- Prisma INTRANET · reconstruccio de les taules de notificacions a entorns nous.
-- FONT: DDL de l'export intra_dev (1).sql de 11/10/2026, MySQL 8.0.40.
-- NO EXECUTAR en intra_dev actual: les dues taules JA EXISTEIXEN.
-- Aquest fitxer es reserva per completar un greenfield basat en 15 taules sense notificacions.
-- Cal inspeccionar taules/columns/constraints existents abans de qualsevol execucio.
-- Requereix taula usuaris(ID INT PRIMARY KEY) InnoDB existent; cap FK entre diferents bases.

CREATE TABLE IF NOT EXISTS `notificacions` (
  `ID` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `UUID_NOTIFICACIO` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `ORIGEN_SISTEMA` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_EVENT_ORIGEN` varchar(140) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `UUID_INCIDENCIA_SIF` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `CORRELATION_ID` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `CATEGORIA` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CODI` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `SEVERITAT` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'MEDIUM',
  `ESTAT_ORIGEN` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `TITOL` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `MISSATGE` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `RECURS_TIPUS` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `RECURS_ID` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `URL_DESTI` varchar(400) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ACCIO_REQUERIDA` tinyint(1) NOT NULL DEFAULT '0',
  `OCCURRED_AT` datetime(6) NOT NULL,
  `SYNCED_AT` datetime(6) DEFAULT NULL,
  `CREATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `UPDATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`ID`),
  UNIQUE KEY `uq_intra_notif_uuid` (`UUID_NOTIFICACIO`),
  UNIQUE KEY `uq_intra_notif_origin_event` (`ORIGEN_SISTEMA`,`ID_EVENT_ORIGEN`),
  KEY `idx_intra_notif_sif_incident` (`UUID_INCIDENCIA_SIF`),
  KEY `idx_intra_notif_correlation` (`CORRELATION_ID`),
  KEY `idx_intra_notif_origin_status` (`ORIGEN_SISTEMA`,`ESTAT_ORIGEN`,`CREATED_AT`),
  KEY `idx_intra_notif_severity` (`SEVERITAT`,`CREATED_AT`),
  KEY `idx_intra_notif_resource` (`RECURS_TIPUS`,`RECURS_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notificacions_usuaris` (
  `NOTIFICACIO_ID` bigint UNSIGNED NOT NULL,
  `USUARI_ID` int NOT NULL,
  `ASSIGNADA_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `VISTA_AT` datetime(6) DEFAULT NULL,
  `LLEGIDA_AT` datetime(6) DEFAULT NULL,
  `DESCARTADA_AT` datetime(6) DEFAULT NULL,
  `CONFIRMADA_AT` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`NOTIFICACIO_ID`,`USUARI_ID`),
  KEY `idx_intra_notif_user_pending` (`USUARI_ID`,`LLEGIDA_AT`,`DESCARTADA_AT`),
  KEY `idx_intra_notif_user_assigned` (`USUARI_ID`,`ASSIGNADA_AT`),
  CONSTRAINT `fk_intra_notif_recipient_notification`
    FOREIGN KEY (`NOTIFICACIO_ID`) REFERENCES `notificacions` (`ID`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_intra_notif_recipient_user`
    FOREIGN KEY (`USUARI_ID`) REFERENCES `usuaris` (`ID`)
    ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ATENCIO: IF NOT EXISTS no valida estructura d'una taula preexistent.
-- Mai donar per PASS sense comparar INFORMATION_SCHEMA.COLUMNS, STATISTICS i KEY_COLUMN_USAGE.
