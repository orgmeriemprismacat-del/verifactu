-- PrisMa — POST-FLIGHT de web_dev després d'importar schema-next.
-- EXCLUSIVAMENT SELECT. Esperem 82 taules InnoDB i els noms exactes.
USE `web_dev`;
SELECT DATABASE() AS selected_database,@@version AS mysql_version;
SELECT COUNT(*) AS actual_tables, 82 AS expected_tables,
       COALESCE(SUM(ENGINE='InnoDB'),0) AS innodb_tables,
       COALESCE(SUM(ENGINE<>'InnoDB'),0) AS non_innodb_tables,
       COALESCE(SUM(TABLE_COLLATION NOT LIKE 'utf8mb4_%'),0) AS non_utf8mb4_default_collations,
       CASE WHEN COUNT(*)=82
                   AND COALESCE(SUM(ENGINE='InnoDB'),0)=82
                   AND COALESCE(SUM(TABLE_COLLATION NOT LIKE 'utf8mb4_%'),0)=0
            THEN 'TABLE_ENGINE_COLLATION_PASS' ELSE 'STOP_OR_REVIEW' END AS result
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='web_dev' AND TABLE_TYPE='BASE TABLE';

-- Esperem CAP resultat: totes les taules del manifest existeixen.
WITH expected AS (
SELECT 'acredit_cdd' AS table_name
UNION ALL SELECT 'amigable'
UNION ALL SELECT 'aobservacions'
UNION ALL SELECT 'articles'
UNION ALL SELECT 'aula'
UNION ALL SELECT 'bestretes'
UNION ALL SELECT 'calendaris'
UNION ALL SELECT 'calendari_moduls'
UNION ALL SELECT 'canonica'
UNION ALL SELECT 'cobraments'
UNION ALL SELECT 'codis_errors_web'
UNION ALL SELECT 'collaboradors'
UNION ALL SELECT 'contacte'
UNION ALL SELECT 'contingut'
UNION ALL SELECT 'curs'
UNION ALL SELECT 'cursives'
UNION ALL SELECT 'cursos'
UNION ALL SELECT 'dates_cobraments'
UNION ALL SELECT 'descomptes'
UNION ALL SELECT 'descomptes_grup'
UNION ALL SELECT 'estat'
UNION ALL SELECT 'events'
UNION ALL SELECT 'facts_rels'
UNION ALL SELECT 'factures'
UNION ALL SELECT 'faq'
UNION ALL SELECT 'festius_dates'
UNION ALL SELECT 'festius_text'
UNION ALL SELECT 'filtres'
UNION ALL SELECT 'gtafs_subv'
UNION ALL SELECT 'head'
UNION ALL SELECT 'honoraris'
UNION ALL SELECT 'imatges'
UNION ALL SELECT 'informacio'
UNION ALL SELECT 'informe_tutor'
UNION ALL SELECT 'info_pack'
UNION ALL SELECT 'info_taller'
UNION ALL SELECT 'inscripcions'
UNION ALL SELECT 'inscripcions_reptes'
UNION ALL SELECT 'intranet'
UNION ALL SELECT 'jornades'
UNION ALL SELECT 'keywords'
UNION ALL SELECT 'mailing'
UNION ALL SELECT 'mailing_centres'
UNION ALL SELECT 'mailing_trobades'
UNION ALL SELECT 'mesos'
UNION ALL SELECT 'meta'
UNION ALL SELECT 'model_calendaris'
UNION ALL SELECT 'nivells'
UNION ALL SELECT 'og'
UNION ALL SELECT 'packs'
UNION ALL SELECT 'pagina'
UNION ALL SELECT 'params'
UNION ALL SELECT 'perfils'
UNION ALL SELECT 'perfils_list'
UNION ALL SELECT 'personal'
UNION ALL SELECT 'poblacions'
UNION ALL SELECT 'poblacions_antic'
UNION ALL SELECT 'poblacions_validar'
UNION ALL SELECT 'preu'
UNION ALL SELECT 'promocions'
UNION ALL SELECT 'provincies'
UNION ALL SELECT 'recent_titulat'
UNION ALL SELECT 'regal'
UNION ALL SELECT 'rel_cuho'
UNION ALL SELECT 'reptes'
UNION ALL SELECT 'reptes_enquestes'
UNION ALL SELECT 'respGrups'
UNION ALL SELECT 'revisio_tutor'
UNION ALL SELECT 'sessions_sincrones'
UNION ALL SELECT 'sinonims'
UNION ALL SELECT 'slider'
UNION ALL SELECT 'sortejos'
UNION ALL SELECT 'suspesos'
UNION ALL SELECT 'temes'
UNION ALL SELECT 'textos'
UNION ALL SELECT 'tramitsDep'
UNION ALL SELECT 'trobades'
UNION ALL SELECT 'twitter'
UNION ALL SELECT 'vals'
UNION ALL SELECT 'videos'
UNION ALL SELECT 'web_sif_integration_outbox'
UNION ALL SELECT 'web_sif_resource_link'
)
SELECT e.table_name AS missing_table
FROM expected e
LEFT JOIN information_schema.TABLES t ON t.TABLE_SCHEMA='web_dev'
 AND t.TABLE_NAME=e.table_name AND t.TABLE_TYPE='BASE TABLE'
WHERE t.TABLE_NAME IS NULL
ORDER BY e.table_name;

-- Esperem CAP resultat: cap taula extra aliena al manifest.
WITH expected AS (
SELECT 'acredit_cdd' AS table_name
UNION ALL SELECT 'amigable'
UNION ALL SELECT 'aobservacions'
UNION ALL SELECT 'articles'
UNION ALL SELECT 'aula'
UNION ALL SELECT 'bestretes'
UNION ALL SELECT 'calendaris'
UNION ALL SELECT 'calendari_moduls'
UNION ALL SELECT 'canonica'
UNION ALL SELECT 'cobraments'
UNION ALL SELECT 'codis_errors_web'
UNION ALL SELECT 'collaboradors'
UNION ALL SELECT 'contacte'
UNION ALL SELECT 'contingut'
UNION ALL SELECT 'curs'
UNION ALL SELECT 'cursives'
UNION ALL SELECT 'cursos'
UNION ALL SELECT 'dates_cobraments'
UNION ALL SELECT 'descomptes'
UNION ALL SELECT 'descomptes_grup'
UNION ALL SELECT 'estat'
UNION ALL SELECT 'events'
UNION ALL SELECT 'facts_rels'
UNION ALL SELECT 'factures'
UNION ALL SELECT 'faq'
UNION ALL SELECT 'festius_dates'
UNION ALL SELECT 'festius_text'
UNION ALL SELECT 'filtres'
UNION ALL SELECT 'gtafs_subv'
UNION ALL SELECT 'head'
UNION ALL SELECT 'honoraris'
UNION ALL SELECT 'imatges'
UNION ALL SELECT 'informacio'
UNION ALL SELECT 'informe_tutor'
UNION ALL SELECT 'info_pack'
UNION ALL SELECT 'info_taller'
UNION ALL SELECT 'inscripcions'
UNION ALL SELECT 'inscripcions_reptes'
UNION ALL SELECT 'intranet'
UNION ALL SELECT 'jornades'
UNION ALL SELECT 'keywords'
UNION ALL SELECT 'mailing'
UNION ALL SELECT 'mailing_centres'
UNION ALL SELECT 'mailing_trobades'
UNION ALL SELECT 'mesos'
UNION ALL SELECT 'meta'
UNION ALL SELECT 'model_calendaris'
UNION ALL SELECT 'nivells'
UNION ALL SELECT 'og'
UNION ALL SELECT 'packs'
UNION ALL SELECT 'pagina'
UNION ALL SELECT 'params'
UNION ALL SELECT 'perfils'
UNION ALL SELECT 'perfils_list'
UNION ALL SELECT 'personal'
UNION ALL SELECT 'poblacions'
UNION ALL SELECT 'poblacions_antic'
UNION ALL SELECT 'poblacions_validar'
UNION ALL SELECT 'preu'
UNION ALL SELECT 'promocions'
UNION ALL SELECT 'provincies'
UNION ALL SELECT 'recent_titulat'
UNION ALL SELECT 'regal'
UNION ALL SELECT 'rel_cuho'
UNION ALL SELECT 'reptes'
UNION ALL SELECT 'reptes_enquestes'
UNION ALL SELECT 'respGrups'
UNION ALL SELECT 'revisio_tutor'
UNION ALL SELECT 'sessions_sincrones'
UNION ALL SELECT 'sinonims'
UNION ALL SELECT 'slider'
UNION ALL SELECT 'sortejos'
UNION ALL SELECT 'suspesos'
UNION ALL SELECT 'temes'
UNION ALL SELECT 'textos'
UNION ALL SELECT 'tramitsDep'
UNION ALL SELECT 'trobades'
UNION ALL SELECT 'twitter'
UNION ALL SELECT 'vals'
UNION ALL SELECT 'videos'
UNION ALL SELECT 'web_sif_integration_outbox'
UNION ALL SELECT 'web_sif_resource_link'
)
SELECT t.TABLE_NAME AS unexpected_table
FROM information_schema.TABLES t
LEFT JOIN expected e ON e.table_name=t.TABLE_NAME
WHERE t.TABLE_SCHEMA='web_dev' AND t.TABLE_TYPE='BASE TABLE'
 AND e.table_name IS NULL
ORDER BY t.TABLE_NAME;

-- Inspecció addicional de les taules pròpies de les integracions.

SELECT COUNT(*) AS outbox_rows FROM web_sif_integration_outbox;
SELECT COUNT(*) AS linked_resources_rows FROM web_sif_resource_link;
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,CHARACTER_SET_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='web_dev' AND ((TABLE_NAME='factures' AND COLUMN_NAME='import') OR
 (TABLE_NAME='inscripcions' AND COLUMN_NAME='TELEFON') OR
 (TABLE_NAME='contacte' AND COLUMN_NAME='CP') OR
 (TABLE_NAME='festius_dates' AND COLUMN_NAME='DATAF'))
ORDER BY TABLE_NAME,COLUMN_NAME;

-- Esperem com a mínim 1 CHECK explícit per a les taules noves.
SELECT COUNT(*) AS declared_check_count, 1 AS expected_check_count
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='web_dev' AND CONSTRAINT_TYPE='CHECK';

-- Pont WEB/SIF: requerim les restriccions d'unicitat de les dues taules noves.
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME IN
 ('web_sif_integration_outbox','web_sif_resource_link')
GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE ORDER BY TABLE_NAME,INDEX_NAME;

-- IMPORTANT: aquí es comprova ESTRUCTURA, no funcionament PHP/E2E.
-- No s'ha importat cap fixture ni credencial de prova per aquest paquet.
