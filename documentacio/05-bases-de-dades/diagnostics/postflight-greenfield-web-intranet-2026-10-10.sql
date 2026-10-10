-- GREENFIELD WEB/INTRANET, MySQL 8, només SELECT. A phpMyAdmin seleccioneu
-- una de web_dev, web_pre, intra_dev, intra_pre abans d'executar.
-- NO és un script d'instal·lació. No conté dades de negoci.
SELECT DATABASE() AS selected_database,
       CASE
         WHEN DATABASE() IN ('web_dev','web_pre') THEN 'WEB_GREENFIELD'
         WHEN DATABASE() IN ('intra_dev','intra_pre') THEN 'INTRANET_GREENFIELD'
         ELSE 'STOP_WRONG_SCHEMA'
       END AS schema_gate,
       VERSION() AS mysql_version;

SELECT COUNT(*) AS actual_base_tables,
       CASE WHEN DATABASE() IN ('web_dev','web_pre') THEN 81
            WHEN DATABASE() IN ('intra_dev','intra_pre') THEN 15
            ELSE NULL END AS expected_base_tables,
       SUM(ENGINE='InnoDB') AS innodb_tables,
       SUM(ENGINE<>'InnoDB') AS incompatible_engines,
       SUM(TABLE_COLLATION NOT LIKE 'utf8mb4_%') AS non_utf8mb4_default_collations
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE';

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE,
       CHARACTER_SET_NAME, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND (
  (TABLE_NAME='factures' AND COLUMN_NAME='import')
  OR (TABLE_NAME='inscripcions' AND COLUMN_NAME='TELEFON')
  OR (TABLE_NAME='regal' AND COLUMN_NAME='TELC')
  OR (TABLE_NAME='festius_dates' AND COLUMN_NAME='DATAF')
)
ORDER BY TABLE_NAME,COLUMN_NAME;

SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND (
 TABLE_NAME IN ('inscripcions','factures','facts_rels','motiu_canvi',
    'web_sif_integration_outbox','web_sif_resource_link',
    'intra_user_role','intra_role_permission','intra_sif_action_journal')
)
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;

SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('intra_user_role','intra_role_permission','intra_sif_action_journal')
  AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION;

-- No validar buidor mitjançant TABLE_ROWS d'InnoDB (és una estimació);
-- si cal, comprovar COUNT(*) amb consultes explícites a taules concretes.
