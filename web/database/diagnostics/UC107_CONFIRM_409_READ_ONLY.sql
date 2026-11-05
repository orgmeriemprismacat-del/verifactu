-- WEB-DEV · diagnòstic de 409 UC-107 de confirmació d'inscripció
-- NOMÉS LECTURA, sense ID personals, secrets, respostes SMTP ni canvis d'estat.
-- Executar a phpMyAdmin amb la BD web_dev seleccionada (després de còpia si escau).
-- El resultat de SELECT DATABASE() ha de ser web_dev; si no ho és, corregir la selecció
-- de phpMyAdmin, no modificar el codi d'UC-107 ni executar migracions.
-- Aquesta fotografia NO acredita la BD efectiva del procés PHP ni el seu @@autocommit.

SELECT DATABASE() AS base_activa,
       CASE WHEN DATABASE()='web_dev' THEN 'OK_WEB_DEV'
            ELSE 'ATURAR_BASE_INCORRECTA' END AS verificacio_base,
       @@SESSION.autocommit AS autocommit_sessio_phpmyadmin;

-- Les quatre dependències que Uc107EnrollmentReceipt::assertDurableJournalContext()
-- exigeix que existeixin en el mateix esquema WEB i siguin InnoDB.
SELECT requisits.taula,
       COALESCE(meta.ENGINE, 'ABSENT') AS motor,
       CASE
         WHEN DATABASE()<>'web_dev' THEN 'BASE_INCORRECTA'
         WHEN meta.TABLE_NAME IS NULL THEN 'FALTA'
         WHEN UPPER(meta.ENGINE)<>'INNODB' THEN 'MOTOR_NO_INNODB'
         ELSE 'OK'
       END AS estat
FROM (
  SELECT 'inscripcions' AS taula
  UNION ALL SELECT 'uc107_enrollment_receipt'
  UNION ALL SELECT 'idpag_sequence'
  UNION ALL SELECT 'course_enrollment_attempt_journal'
) AS requisits
LEFT JOIN information_schema.TABLES AS meta
  ON meta.TABLE_SCHEMA = 'web_dev' AND meta.TABLE_NAME = requisits.taula
ORDER BY requisits.taula;

-- Aquesta consulta revisa únicament metadades (no retorna números de document).
-- Les tres columnes UC-087 són obligatòries abans d'UC-107; USOC_PAYMENT_MODEL
-- també és referenciada per l'INSERT CURS i podria faltar en esquemes incomplets.
SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH,
       IS_NULLABLE, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME='inscripcions'
  AND COLUMN_NAME IN (
    'DNI', 'TIPUS_DOCUMENT', 'PAIS_EMISSOR_DOCUMENT',
    'USOC_PAYMENT_MODEL', 'USUARI', 'IDPAG'
  )
ORDER BY ORDINAL_POSITION;

-- Si la segona consulta confirma idpag_sequence existent, executar a part:
-- SELECT EXISTS(SELECT 1 FROM web_dev.idpag_sequence WHERE ID=1)
--        AS idpag_singleton_inicialitzat;
-- IMPORTANT: no fer INSERT de l'ID=1 ni executar l'ALTER UC087 sense
-- revisar migracions versionades, escritures en curs i dependències.
