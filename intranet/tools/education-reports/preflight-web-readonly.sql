-- CUR-026, read-only on web_dev. No engine conversions.
SELECT DATABASE() AS actual_schema;
SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('cursos','curs','aula','personal','tramitsDep');
SELECT `ANY`,MES,CURS,COUNT(*) AS legacy_aulas,COUNT(DISTINCT `Codi GTAF`) AS gtafs FROM cursos WHERE `ANY`>=2021 AND COALESCE(`Codi GTAF`,'')<>''
GROUP BY `ANY`,MES,CURS HAVING COUNT(DISTINCT `Codi GTAF`)>1;
SELECT c.ANY,c.MES,c.CURS,c.AULA,c.`Codi GTAF` AS legacy_gtaf,a.GTAF_AULA AS modern_gtaf
FROM cursos c LEFT JOIN curs n ON n.ANY=c.ANY AND n.MES=c.MES AND n.CURS=c.CURS
LEFT JOIN aula a ON a.ID_AULA=n.ID_AULA AND a.AULA=c.AULA
WHERE c.ANY>=2021 AND COALESCE(c.`Codi GTAF`,'')<>'' AND (a.ID IS NULL OR NOT(BINARY c.`Codi GTAF` <=> BINARY a.GTAF_AULA));
