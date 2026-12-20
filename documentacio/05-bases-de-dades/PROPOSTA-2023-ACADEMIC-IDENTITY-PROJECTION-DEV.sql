-- PROPOSTA MANUAL; NO EXECUTAR automàticament ni en entorns reals.
-- MySQL 8.0.22+, WEB DEV únicament. SELECT inscripcions + SELECT/INSERT
-- a la nova taula per l'usuari dedicat; cap UPDATE/DELETE ni privilegis SIF/INTRA.
-- Amb inscripcions MyISAM cal també LOCK TABLES a WEB DEV per protegir la
-- lectura de la font i l'append durant el breu bloqueig, NO ALTER ENGINE.
-- DBA: revisar grants efectius (incloent rols) i ús exclusiu del compte dedicat.
-- Preflight de lectura (executar separat abans de preparar la taula):
-- SELECT DATABASE(), @@server_uuid, @@GLOBAL.read_only, @@GLOBAL.super_read_only;
-- SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
--   WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME IN ('inscripcions','academic_identity_projection_history');
-- SELECT COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH, COLLATION_NAME FROM information_schema.COLUMNS
--   WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME='inscripcions'
--   AND COLUMN_NAME IN ('DNI','CORREU','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','ID','DATA_INSC','IDPAG');
-- Classificació absent: NULL, corregible només amb tipus/país verificats pel gestor.
CREATE TABLE web_dev.academic_identity_projection_history (
    ENROLLMENT_ID INT NOT NULL,
    REVISION INT UNSIGNED NOT NULL,
    ANCHOR_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    HISTORICAL_DNI VARCHAR(32) CHARACTER SET latin1 COLLATE latin1_spanish_ci NOT NULL,
    HISTORICAL_EMAIL VARCHAR(254) NULL,
    HISTORICAL_IDPAG VARCHAR(32) NULL,
    ACADEMIC_DNI VARCHAR(32) CHARACTER SET latin1 COLLATE latin1_spanish_ci NOT NULL,
    ACADEMIC_EMAIL VARCHAR(254) NULL,
    DOCUMENT_TYPE VARCHAR(32) NULL,
    ISSUER_COUNTRY VARCHAR(2) NULL,
    SCOPE_NAME ENUM('general','enrollment') NOT NULL,
    ACTOR_ID VARCHAR(150) NOT NULL,
    CHANGE_REASON VARCHAR(255) NOT NULL,
    CREATED_AT TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (ENROLLMENT_ID,REVISION),
    KEY academic_document (ACADEMIC_DNI),
    KEY historical_document (HISTORICAL_DNI),
    KEY academic_email (ACADEMIC_EMAIL)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;
