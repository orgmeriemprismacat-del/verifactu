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
