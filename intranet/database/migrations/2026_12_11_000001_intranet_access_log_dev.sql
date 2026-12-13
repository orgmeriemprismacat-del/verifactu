-- Executar exclusivament a intra_dev, després de verificar servidor i permisos.
CREATE TABLE IF NOT EXISTS `intra_dev`.`intranet_access_log` (
 ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 USER_ID INT UNSIGNED NOT NULL,
 SESSION_UUID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 LOGIN_AT DATETIME NULL,
 FIRST_SEEN_AT DATETIME NOT NULL,
 LAST_SEEN_AT DATETIME NOT NULL,
 LAST_ACTIVITY_AT DATETIME NULL,
 LAST_PAGE VARCHAR(100) NULL,
 LOGOUT_AT DATETIME NULL,
 PRIMARY KEY (ID),
 UNIQUE KEY uq_intra_presence_session (SESSION_UUID),
 KEY ix_intra_presence_seen (LAST_SEEN_AT),
 KEY ix_intra_presence_user (USER_ID,LAST_SEEN_AT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Compte dedicat: SELECT, INSERT, UPDATE només en aquesta taula; no DELETE, DDL ni altres taules.
-- Purga manual proposada (NO executar fins aprovar retenció):
-- DELETE FROM intra_dev.intranet_access_log WHERE LAST_SEEN_AT < UTC_TIMESTAMP() - INTERVAL 30 DAY;
