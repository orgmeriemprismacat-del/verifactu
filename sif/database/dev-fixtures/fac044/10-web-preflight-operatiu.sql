-- DEV only. Read-only. Do not start the test until every writer/job and mail route
-- is reviewed; no flags are changed by this script.
USE web_dev;
SELECT DATABASE() AS selected_database;
SELECT TABLE_NAME,ENGINE,AUTO_INCREMENT
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN ('curs','cursos','preu','inscripcions','respGrups','idpag_sequence','fact_rels');
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN ('curs','cursos','preu','inscripcions','idpag_sequence','fact_rels')
ORDER BY TABLE_NAME,ORDINAL_POSITION;
SHOW TRIGGERS FROM web_dev;
SELECT ID,LAST_IDPAG,
 (SELECT COALESCE(MAX(IDPAG),0) FROM inscripcions) AS max_inscripcions,
 (SELECT COALESCE(MAX(IDPAG),0) FROM respGrups) AS max_grup
FROM idpag_sequence WHERE ID=1;
SELECT ID_CURS,`ANY`,MES,CURS,NOM_CURS,PUBLIC
FROM curs WHERE ID_CURS IN ('2027QAFA04401','2027QAFA04501') OR CURS IN ('QAFA044','QAFA045');
SELECT ID,IDPAG,NOM,COGNOMS,DNI,`ANY`,MES,CURS
FROM inscripcions
WHERE DNI LIKE 'QA44OP%' OR ID BETWEEN 2147006001 AND 2147006011
 OR IDPAG BETWEEN 2147006001 AND 2147006011;
-- Existing high IDs belong to the previous SIF-only synthetic set. Never
-- insert them into WEB: explicit high IDs move the AUTO_INCREMENT counter.
