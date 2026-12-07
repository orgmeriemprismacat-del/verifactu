-- UC118 · DIAGNÒSTIC EXCLUSIU WEB-DEV, només lectura.
-- Totes les consultes apunten explícitament a web_dev. Una consulta
-- prèvia a information_schema pot deixar aquesta BD seleccionada a
-- phpMyAdmin: no dependre mai del DATABASE() actual per llegir respGrups.
-- Si web_dev no existeix o manca respGrups, no crear taules a cegues:
-- revisar l'esquema i la migració abans de fer cap DDL.
-- Sense dades personals, sense ALTER/UPDATE i sense accés al PAY/SIF.

SELECT DATABASE() AS bd_actual_phpmyadmin,
       'web_dev' AS bd_diagnosticada,
       CURRENT_TIMESTAMP() AS checked_at;

-- Mostra el nom físic exacte i el motor (pot haver-hi diferències de majúscules).
SELECT TABLE_SCHEMA, TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'web_dev'
  AND LOWER(TABLE_NAME) IN ('respgrups','inscripcions',
      'group_enrollment_attempts','uc091_group_quote_snapshot')
ORDER BY TABLE_NAME;

-- El filtre examina sempre web_dev, independentment de la BD activa.
SELECT TABLE_SCHEMA, TABLE_NAME, COLUMN_NAME, DATA_TYPE,
       CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, COLUMN_DEFAULT,
       EXTRA, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'web_dev'
  AND ((LOWER(TABLE_NAME)='respgrups'
        AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'))
    OR (LOWER(TABLE_NAME)='inscripcions'
        AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')))
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- Només si la taula existeix amb aquest nom: dades agregades, no personals.
SELECT COUNT(*) AS responsables_existents,
       MAX(CHAR_LENGTH(DNI)) AS amplada_maxima_actual
FROM `web_dev`.`respGrups`;
