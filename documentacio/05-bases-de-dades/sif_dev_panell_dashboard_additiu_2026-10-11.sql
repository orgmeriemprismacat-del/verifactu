-- PrisMa / SIF: executar NOMES a sif_dev (desenvolupament).
-- MySQL 8.0.16+ / phpMyAdmin. No executar a produccio.
-- Si ja heu aplicat la migracio versionada, NO repetiu la instal·lacio manual.
USE sif_dev;

SELECT DATABASE() AS database_selected;

-- Panell SIF / dashboard: persistencia de notificacions, lectura i configuracio.
-- Migracio additiva: executar sobre la BD SIF seleccionada per la configuracio d'entorn.
-- No incloure USE sif_dev: aquest fitxer es compartit entre DEV/TEST/PRE/PROD.
-- No es crea cap taula de totals fiscals ni economics.
-- MySQL 8.0.16+; InnoDB utf8mb4. Revisar noms preexistents abans d'aplicar.
-- Els avisos son projeccions: la font de veritat continua al domini fiscal/economic.
CREATE TABLE IF NOT EXISTS sif_panel_notification (
    UUID_NOTIFICATION CHAR(36) NOT NULL,
    EVENT_KEY VARCHAR(160) NOT NULL,
    SOURCE_COMPONENT VARCHAR(60) NOT NULL,
    CATEGORY VARCHAR(50) NOT NULL,
    SEVERITY VARCHAR(20) NOT NULL DEFAULT 'INFO',
    STATUS VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
    TITLE VARCHAR(180) NOT NULL,
    SUMMARY VARCHAR(500) NOT NULL,
    RESOURCE_TYPE VARCHAR(50) NULL,
    RESOURCE_ID VARCHAR(120) NULL,
    ROUTE_CODE VARCHAR(80) NULL,
    CORRELATION_ID VARCHAR(120) NULL,
    PUBLISHED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    RESOLVED_AT DATETIME(6) NULL,
    EXPIRES_AT DATETIME(6) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (UUID_NOTIFICATION),
    UNIQUE KEY uq_sif_panel_notification_event (EVENT_KEY),
    KEY idx_sif_panel_notification_feed (STATUS, SEVERITY, PUBLISHED_AT),
    KEY idx_sif_panel_notification_resource (RESOURCE_TYPE, RESOURCE_ID),
    KEY idx_sif_panel_notification_correlation (CORRELATION_ID),
    CONSTRAINT chk_sif_panel_notification_severity CHECK (SEVERITY IN ('INFO','LOW','MEDIUM','HIGH','CRITICAL')),
    CONSTRAINT chk_sif_panel_notification_status CHECK (STATUS IN ('ACTIVE','RESOLVED','WITHDRAWN'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Destinataris per canal i rol/usuari/tothom. Sense FK a INTRANET o WEB.
-- Per a ALL, TARGET_KEY ha de ser literalment '*'.
CREATE TABLE IF NOT EXISTS sif_panel_notification_target (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    UUID_NOTIFICATION CHAR(36) NOT NULL,
    CHANNEL VARCHAR(20) NOT NULL,
    TARGET_TYPE VARCHAR(20) NOT NULL,
    TARGET_KEY VARCHAR(120) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (ID),
    UNIQUE KEY uq_sif_panel_target (UUID_NOTIFICATION, CHANNEL, TARGET_TYPE, TARGET_KEY),
    KEY idx_sif_panel_target_feed (CHANNEL, TARGET_TYPE, TARGET_KEY, UUID_NOTIFICATION),
    CONSTRAINT fk_sif_panel_target_notification
        FOREIGN KEY (UUID_NOTIFICATION) REFERENCES sif_panel_notification(UUID_NOTIFICATION),
    CONSTRAINT chk_sif_panel_target_channel CHECK (CHANNEL IN ('SIF_PANEL','INTRANET')),
    CONSTRAINT chk_sif_panel_target_type CHECK (TARGET_TYPE IN ('USER','ROLE','ALL')),
    CONSTRAINT chk_sif_panel_target_all CHECK (TARGET_TYPE <> 'ALL' OR TARGET_KEY = '*')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- L'estat de lectura d'una alerta compartida es privat de cada actor.
CREATE TABLE IF NOT EXISTS sif_panel_notification_user_state (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    UUID_NOTIFICATION CHAR(36) NOT NULL,
    CHANNEL VARCHAR(20) NOT NULL,
    ACTOR_SOURCE VARCHAR(40) NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    READ_AT DATETIME(6) NULL,
    ACKNOWLEDGED_AT DATETIME(6) NULL,
    DISMISSED_AT DATETIME(6) NULL,
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (ID),
    UNIQUE KEY uq_sif_panel_user_state (UUID_NOTIFICATION, CHANNEL, ACTOR_SOURCE, ACTOR_ID),
    KEY idx_sif_panel_user_unread (CHANNEL, ACTOR_SOURCE, ACTOR_ID, READ_AT),
    CONSTRAINT fk_sif_panel_user_state_notification
        FOREIGN KEY (UUID_NOTIFICATION) REFERENCES sif_panel_notification(UUID_NOTIFICATION),
    CONSTRAINT chk_sif_panel_user_state_channel CHECK (CHANNEL IN ('SIF_PANEL','INTRANET'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preferencies de widgets i filtres. Validar schema JSON i permisos al servidor.
CREATE TABLE IF NOT EXISTS sif_dashboard_user_preference (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ACTOR_SOURCE VARCHAR(40) NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    DASHBOARD_CODE VARCHAR(60) NOT NULL DEFAULT 'SIF_MAIN',
    SETTINGS_JSON JSON NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (ID),
    UNIQUE KEY uq_sif_dashboard_user (ACTOR_SOURCE, ACTOR_ID, DASHBOARD_CODE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Regles preparades per a un motor d'alertes futur. Desactivades per defecte.
CREATE TABLE IF NOT EXISTS sif_dashboard_alert_rule (
    UUID_RULE CHAR(36) NOT NULL,
    RULE_CODE VARCHAR(80) NOT NULL,
    METRIC_CODE VARCHAR(80) NOT NULL,
    COMPARISON_OPERATOR VARCHAR(4) NOT NULL,
    THRESHOLD_VALUE DECIMAL(18,4) NOT NULL,
    WINDOW_MINUTES INT UNSIGNED NOT NULL DEFAULT 15,
    SEVERITY VARCHAR(20) NOT NULL DEFAULT 'HIGH',
    ENABLED TINYINT(1) NOT NULL DEFAULT 0,
    COOLDOWN_MINUTES INT UNSIGNED NOT NULL DEFAULT 60,
    CREATED_BY VARCHAR(120) NOT NULL,
    UPDATED_BY VARCHAR(120) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (UUID_RULE),
    UNIQUE KEY uq_sif_dashboard_alert_rule_code (RULE_CODE),
    KEY idx_sif_dashboard_alert_metric (ENABLED, METRIC_CODE),
    CONSTRAINT chk_sif_dashboard_alert_operator CHECK (COMPARISON_OPERATOR IN ('>','>=','<','<=','=','!=')),
    CONSTRAINT chk_sif_dashboard_alert_severity CHECK (SEVERITY IN ('INFO','LOW','MEDIUM','HIGH','CRITICAL'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Comprovacio no destructiva del resultat.
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('sif_panel_notification',
                     'sif_panel_notification_target',
                     'sif_panel_notification_user_state',
                     'sif_dashboard_user_preference',
                     'sif_dashboard_alert_rule')
ORDER BY TABLE_NAME;
