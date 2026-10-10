-- ATENCIO (11/10/2026): GATE HISTORIC per a la baseline ANTERIOR de 15 taules
-- AMB model_calendaris i SENSE intra_apartat_permission. El greenfield NOU
-- te 15 taules AMB permisos i SENSE model_calendaris; NO usar-hi 000001.
-- Nou inventari no destructiu: 2026_10_11_intra_dev_course_change_motiu_preflight_readonly.sql
-- INTRA DEV: gate read-only abans de la millora ADDITIVA.
-- NO canvia ni elimina dades. Es pot executar encara que la importacio sigui parcial.
-- Esperat ABANS de millores: 15 taules, sense intra_apartat_permission.
-- Esperat DESPRES: 16 taules i 7 FK (5 originals + 2 noves).
USE `intra_dev`;
SELECT DATABASE() AS db_current,VERSION() AS mysql_version,
       COUNT(*) AS base_tables_present,
       CASE WHEN COUNT(*)=15 THEN 'BASELINE_15_READY_FOR_REVIEW'
            WHEN COUNT(*)=16 THEN 'POSSIBLY_ALREADY_MIGRATED_CHECK_INDEXES'
            ELSE 'STOP_PARTIAL_OR_DIFFERENT_SCHEMA'
       END AS gate
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_TYPE='BASE TABLE';


-- Esperem ZERO resultats a les dues consultes. No n'hi ha prou amb comptar 15.
WITH expected AS (
SELECT 'apartats' AS name
UNION ALL SELECT 'codis_errors_intranet' 
UNION ALL SELECT 'entitats' 
UNION ALL SELECT 'entitats_resp' 
UNION ALL SELECT 'funcionalitats' 
UNION ALL SELECT 'model_calendaris' 
UNION ALL SELECT 'motiu_canvi' 
UNION ALL SELECT 'params' 
UNION ALL SELECT 'pendents' 
UNION ALL SELECT 'rols' 
UNION ALL SELECT 'usuaris' 
UNION ALL SELECT 'xarxes_dates' 
UNION ALL SELECT 'intra_user_role' 
UNION ALL SELECT 'intra_role_permission' 
UNION ALL SELECT 'intra_sif_action_journal' 
)
SELECT e.name AS missing_table FROM expected e
LEFT JOIN information_schema.TABLES t ON t.TABLE_SCHEMA='intra_dev'
 AND t.TABLE_NAME=e.name AND t.TABLE_TYPE='BASE TABLE'
WHERE t.TABLE_NAME IS NULL ORDER BY e.name;

WITH expected AS (
SELECT 'apartats' AS name
UNION ALL SELECT 'codis_errors_intranet' 
UNION ALL SELECT 'entitats' 
UNION ALL SELECT 'entitats_resp' 
UNION ALL SELECT 'funcionalitats' 
UNION ALL SELECT 'model_calendaris' 
UNION ALL SELECT 'motiu_canvi' 
UNION ALL SELECT 'params' 
UNION ALL SELECT 'pendents' 
UNION ALL SELECT 'rols' 
UNION ALL SELECT 'usuaris' 
UNION ALL SELECT 'xarxes_dates' 
UNION ALL SELECT 'intra_user_role' 
UNION ALL SELECT 'intra_role_permission' 
UNION ALL SELECT 'intra_sif_action_journal' 
)
SELECT t.TABLE_NAME AS unexpected_table FROM information_schema.TABLES t
LEFT JOIN expected e ON t.TABLE_NAME=e.name
WHERE t.TABLE_SCHEMA='intra_dev' AND t.TABLE_TYPE='BASE TABLE'
 AND e.name IS NULL ORDER BY t.TABLE_NAME;

SELECT TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_TYPE='BASE TABLE'
ORDER BY TABLE_NAME;

-- Evitar repetir CREATE TABLE o ADD INDEX si ja existeixen.
SELECT TABLE_NAME,INDEX_NAME,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS cols
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='intra_dev' AND INDEX_NAME IN (
 'idx_intra_apartats_menu','idx_intra_apartats_url',
 'idx_intra_params_key_window','idx_intra_params_type_window',
 'idx_intra_ent_resp_window','idx_intra_entitats_rao',
 'idx_intra_pendents_oberts','idx_intra_pendents_fets',
 'idx_intra_pendents_usuari','idx_intra_xarxes_data',
 'idx_intra_apartat_perm_resource'
)
GROUP BY TABLE_NAME,INDEX_NAME ORDER BY TABLE_NAME,INDEX_NAME;

SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME IN (
 'intra_user_role','intra_role_permission','intra_sif_action_journal',
 'intra_apartat_permission'
)
ORDER BY TABLE_NAME,CONSTRAINT_TYPE,CONSTRAINT_NAME;

-- La dada de motiu_canvi es consulta només DESPRES de comprovar que existeix:
-- SELECT COUNT(*) FROM intra_dev.motiu_canvi;
-- Mai fer una FK d'ID_INSC a WEB sense topologia/contracte demostrats.
