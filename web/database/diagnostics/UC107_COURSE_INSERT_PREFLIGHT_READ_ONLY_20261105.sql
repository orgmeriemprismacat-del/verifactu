-- WEB-DEV UC107 CURS: diagnostic de nomes lectura.
-- No modifica dades, ni mostra DNI, REQUEST_HASH, tokens o altres identificadors.
-- Cal revisar el resultats abans de tornar a fer un POST.

SELECT @@version AS mysql_version, @@SESSION.sql_mode AS session_sql_mode;

SELECT r.col_name AS missing_for_course_insert
FROM JSON_TABLE(
  '["ANY","MES","CURS","DATA_INSC","NOM","COGNOMS","CORREU","DNI",
    "TIPUS_DOCUMENT","PAIS_EMISSOR_DOCUMENT","ADRECA","Codi_Postal",
    "POBLACIO","PERFIL","TITULACIO","TELEFON","OBSERVACIONS",
    "COMENTARIS","FRACCIONAT","INSC_MAILING","A_PAGAR","USUARI",
    "IDPAG","PERENNE","CONEGUT","TIPUS_DESC","VALID_DESC",
    "USOC_PAYMENT_MODEL"]',
  '$[*]' COLUMNS (col_name VARCHAR(64) PATH '$')
) AS r
LEFT JOIN information_schema.COLUMNS AS c
  ON c.TABLE_SCHEMA='web_dev'
 AND c.TABLE_NAME='inscripcions'
 AND c.COLUMN_NAME=r.col_name
WHERE c.COLUMN_NAME IS NULL;

SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME='inscripcions'
  AND COLUMN_NAME IN (
    'ID','DATA_INSC','DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT',
    'Codi_Postal','TELEFON','USUARI','IDPAG','A_PAGAR',
    'FRACCIONAT','TIPUS_DESC','VALID_DESC','USOC_PAYMENT_MODEL'
  )
ORDER BY ORDINAL_POSITION;

-- Camps obligatoris que el writer CURS NO emplena, sense valor per defecte.
-- Una fila aqui pot causar ER_NO_DEFAULT_FOR_FIELD en MySQL strict mode.
SELECT COLUMN_NAME, COLUMN_TYPE, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='web_dev'
  AND TABLE_NAME='inscripcions'
  AND IS_NULLABLE='NO'
  AND COLUMN_DEFAULT IS NULL
  AND LOWER(EXTRA) NOT LIKE '%auto_increment%'
  AND COLUMN_NAME NOT IN (
    'ANY','MES','CURS','DATA_INSC','NOM','COGNOMS','CORREU','DNI',
    'TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','ADRECA','Codi_Postal',
    'POBLACIO','PERFIL','TITULACIO','TELEFON','OBSERVACIONS',
    'COMENTARIS','FRACCIONAT','INSC_MAILING','A_PAGAR','USUARI',
    'IDPAG','PERENNE','CONEGUT','TIPUS_DESC','VALID_DESC',
    'USOC_PAYMENT_MODEL'
  )
ORDER BY ORDINAL_POSITION;

SELECT TRIGGER_NAME, EVENT_MANIPULATION, ACTION_TIMING
FROM information_schema.TRIGGERS
WHERE EVENT_OBJECT_SCHEMA='web_dev' AND EVENT_OBJECT_TABLE='inscripcions'
ORDER BY TRIGGER_NAME;

SELECT STATUS, COUNT(*) AS total,
       SUM(IDPAG IS NOT NULL) AS with_idpag,
       SUM(ID_INSC IS NOT NULL) AS with_enrollment
FROM web_dev.uc107_enrollment_receipt
WHERE CHANNEL='CURS'
GROUP BY STATUS ORDER BY STATUS;

-- No fer DELETE ni UPDATE sobre rebuts, diaris, matricules o IDPAG.
