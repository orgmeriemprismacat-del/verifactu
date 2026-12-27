-- DEV only. Read-only. Do not start the test until every writer/job and mail route
-- is reviewed; no flags are changed by this script.
USE web_dev;
SELECT DATABASE() AS selected_database,@@SESSION.sql_mode AS current_session_sql_mode;
SELECT TABLE_NAME,ENGINE,AUTO_INCREMENT
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='web_dev'
 AND TABLE_NAME IN ('curs','cursos','preu','inscripcions','respGrups','idpag_sequence','fact_rels');
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='web_dev'
 AND TABLE_NAME IN ('curs','cursos','preu','inscripcions','idpag_sequence','fact_rels')
ORDER BY TABLE_NAME,ORDINAL_POSITION;
SHOW TRIGGERS FROM web_dev;
SELECT ID,LAST_IDPAG,
 (SELECT COALESCE(MAX(IDPAG),0) FROM inscripcions) AS max_inscripcions,
 (SELECT COALESCE(MAX(IDPAG),0) FROM respGrups) AS max_grup
FROM idpag_sequence WHERE ID=1;
-- Candidate existing editions and ordinary tariff. Select exact ID_CURS for
-- the ordinary batch and a DIFFERENT edition with 0 existing enrollments for
-- the course-wide cancellation test. This is a read-only selection.
SELECT c.ID_CURS,c.`ANY`,c.MES,c.CURS,c.NOM_CURS,c.ESTAT,c.PUBLIC,c.DATAI,c.DATAF,
 c.ID_PREU,p.IMPORT AS tarifari,p.DATAI AS tarifa_inici,p.DATAF AS tarifa_fi,
 (SELECT COUNT(*) FROM inscripcions i WHERE i.`ANY`=c.`ANY` AND i.MES=c.MES AND i.CURS=c.CURS) AS matricules_existents
FROM curs c JOIN preu p ON p.ID=c.ID_PREU
WHERE c.ESTAT='1' AND p.IMPORT>0 AND (p.DATAI IS NULL OR p.DATAI<=NOW())
 AND (p.DATAF IS NULL OR p.DATAF>=NOW())
 AND EXISTS (SELECT 1 FROM cursos l WHERE l.`ANY`=c.`ANY` AND l.MES=c.MES AND l.CURS=c.CURS AND l.ID_PREU=c.ID_PREU)
ORDER BY c.DATAI DESC,c.ID_CURS;
SELECT ID,IDPAG,NOM,COGNOMS,DNI,`ANY`,MES,CURS
FROM inscripcions
WHERE DNI LIKE 'QA44OP%' OR ID BETWEEN 2147006001 AND 2147006011
 OR IDPAG BETWEEN 2147006001 AND 2147006011;
-- Existing high IDs belong to the previous SIF-only synthetic set. Never
-- insert them into WEB: explicit high IDs move the AUTO_INCREMENT counter.
