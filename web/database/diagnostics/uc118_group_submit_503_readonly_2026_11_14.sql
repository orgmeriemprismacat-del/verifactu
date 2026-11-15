-- UC-118 WEB-DEV · Diagnosi NOMES LECTURA del POST 503 de GRUP.
-- Executar a phpMyAdmin amb WEB web_dev SELECCIONADA.
-- NO executar al SIF (sif_dev), ni a produccio sense validar l'entorn.
-- No consulta VALOR, contrasenyes, DNI, correus, tokens ni dades personals.
-- phpMyAdmin pot canviar la BD seleccionada quan obre information_schema.
-- Tots els SELECT de dades i metadades fixen WEB-DEV: web_dev.
-- No altera cap esquema, estat, alta o cobrament.

SELECT DATABASE() AS base_dades_seleccionada,
       'web_dev' AS base_dades_diagnosticada,
       CURRENT_TIMESTAMP AS data_servidor;

-- Les 8 taules han d'existir i ser InnoDB abans d'IDPAG.
SELECT requerides.TABLE_NAME AS taula,
       COALESCE(actual.ENGINE, 'ABSENT') AS motor
FROM (
    SELECT 'respGrups' AS TABLE_NAME UNION ALL
    SELECT 'inscripcions' UNION ALL
    SELECT 'poblacions_validar' UNION ALL
    SELECT 'group_enrollment_attempts' UNION ALL
    SELECT 'curs' UNION ALL
    SELECT 'preu' UNION ALL
    SELECT 'descomptes_grup' UNION ALL
    SELECT 'uc091_group_quote_snapshot'
) AS requerides
LEFT JOIN information_schema.TABLES AS actual
  ON actual.TABLE_SCHEMA = 'web_dev'
 AND actual.TABLE_NAME = requerides.TABLE_NAME
ORDER BY requerides.TABLE_NAME;

-- Dependències següents del mateix writer, després del guard de 8 taules.
-- No formen part de les 8 taules del guard, però no cal repetir el POST
-- fins a verificar que existeixen (i que idpag_sequence té fila ID=1).
SELECT required.TABLE_NAME AS taula_dependencia,
       COALESCE(actual.ENGINE, 'ABSENT') AS motor
FROM (
    SELECT 'idpag_sequence' AS TABLE_NAME
    UNION ALL SELECT 'uc107_enrollment_receipt'
) AS required
LEFT JOIN information_schema.TABLES AS actual
  ON actual.TABLE_SCHEMA = 'web_dev'
 AND actual.TABLE_NAME = required.TABLE_NAME
ORDER BY required.TABLE_NAME;

-- UC118 i UC087 requereixen DNI >= 30 i document tipat; USUARI ha de ser INT signat.
SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_TYPE,
       CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'web_dev'
  AND (
    (TABLE_NAME = 'respGrups'
      AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'))
    OR
    (TABLE_NAME = 'inscripcions'
      AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','USUARI'))
  )
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- Exactament una fila VIGENT per tipus; nomes comptadors, cap credencial ni secret.
SELECT requerides.TIPUS,
       COUNT(p.TIPUS) AS files_totals,
       COALESCE(SUM(CASE
         WHEN p.DATAI <= CURRENT_TIMESTAMP
          AND (p.DATAF IS NULL OR p.DATAF >= CURRENT_TIMESTAMP)
         THEN 1 ELSE 0 END), 0) AS files_vigents
FROM (
    SELECT 'autentificacioInscripcioCopiaInscripcionsFormacio' AS TIPUS UNION ALL
    SELECT 'autentificacioInscripcio' UNION ALL
    SELECT 'keyEncriptar'
) AS requerides
LEFT JOIN web_dev.params AS p ON p.TIPUS = requerides.TIPUS
GROUP BY requerides.TIPUS
ORDER BY requerides.TIPUS;

-- Comprovacio exclusiva del FORMAT intern de credencials (no es mostren
-- mai usuari, contrasenya, nom de remitent ni text de les claus).
-- Uc118GroupSmtpCredentialsReader exigeix >= 2 separadors | i els
-- tres primers segments no buits. keyEncriptar es valida per mida, no valor.
SELECT TIPUS,
       COUNT(*) AS files_vigents,
       SUM(
           CASE
             WHEN TIPUS = 'keyEncriptar'
                  AND VALOR IS NOT NULL AND CHAR_LENGTH(VALOR) BETWEEN 1 AND 4096
             THEN 1
             WHEN TIPUS <> 'keyEncriptar'
                  AND VALOR IS NOT NULL
                  AND CHAR_LENGTH(VALOR) - CHAR_LENGTH(REPLACE(VALOR,'|','')) >= 2
                  AND SUBSTRING_INDEX(VALOR,'|',1) <> ''
                  AND SUBSTRING_INDEX(SUBSTRING_INDEX(VALOR,'|',2),'|',-1) <> ''
                  AND SUBSTRING_INDEX(SUBSTRING_INDEX(VALOR,'|',3),'|',-1) <> ''
             THEN 1
             ELSE 0
           END
       ) AS files_amb_format_valid
FROM web_dev.params
WHERE TIPUS IN (
    'autentificacioInscripcioCopiaInscripcionsFormacio',
    'autentificacioInscripcio',
    'keyEncriptar'
)
  AND DATAI <= CURRENT_TIMESTAMP()
  AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP())
GROUP BY TIPUS
ORDER BY TIPUS;

-- Si group_enrollment_attempts existeix, executar aquesta consulta APART
-- per veure si la prova ja va fer COMMIT. No prova la recepcio dels correus.
-- SELECT IDPAG, COMMITTED_AT, NOTIFICATION_STATUS, NOTIFICATION_CHECKED_AT
-- FROM web_dev.group_enrollment_attempts
-- ORDER BY COMMITTED_AT DESC LIMIT 10;
