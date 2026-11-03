-- UC118 · Només lectura. Selecciona manualment l'esquema web_dev a phpMyAdmin.
-- Document tipat del contacte del grup; sense dades personals.
-- NO és cap migració ni prova de capacitat fiscal o PAY.
SELECT DATABASE() AS schema_checked, CURRENT_TIMESTAMP() AS checked_at;

SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('respGrups','inscripcions',
 'group_enrollment_attempts','uc091_group_quote_snapshot')
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH,
       IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
 AND ((TABLE_NAME='respGrups' AND COLUMN_NAME IN
       ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'))
   OR (TABLE_NAME='inscripcions' AND COLUMN_NAME IN
       ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')))
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- Recompte de files i longitud de documents (sense extreure'n cap valor).
SELECT COUNT(*) AS responsables_existents,
       MAX(CHAR_LENGTH(DNI)) AS amplada_maxima_actual
FROM respGrups;
