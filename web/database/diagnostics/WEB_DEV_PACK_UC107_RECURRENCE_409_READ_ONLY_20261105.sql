-- UC-015 PACK · triatge d'un nou HTTP 409 UC107_PACK_REVIEW_REQUIRED.
-- NOMÉS LECTURA: cap mutació ni informació personal, hash, RID o token.
-- BASE EXPLÍCITA web_dev: independent de DATABASE() en phpMyAdmin.
-- Evitar nous POST del formulari, DROP/DELETE, reset IDPAG o esborrat de rebuts.

-- A. Metadades: PACK requereix NOMÉS tres taules InnoDB:
-- inscripcions, idpag_sequence, uc107_enrollment_receipt.
-- course_enrollment_attempt_journal és OPCIONAL PER PACK (UC106 només
-- és obligatori per CURS/USOC/TALLER). Inspeccionem si existeix,
-- però la seva absència no explica aquest error del PACK.
SELECT required.table_name,
       COALESCE(t.ENGINE,'ABSENT') AS engine,
       CASE WHEN t.TABLE_NAME IS NULL THEN 'ABSENT'
            WHEN UPPER(t.ENGINE) <> 'INNODB' THEN 'INCOMPATIBLE_ENGINE'
            ELSE 'OK' END AS status
FROM (
  SELECT 'inscripcions' AS table_name
  UNION ALL SELECT 'idpag_sequence'
  UNION ALL SELECT 'uc107_enrollment_receipt'
  UNION ALL SELECT 'course_enrollment_attempt_journal'
) AS required
LEFT JOIN information_schema.TABLES AS t
  ON t.TABLE_SCHEMA='web_dev' AND t.TABLE_NAME=required.table_name
ORDER BY required.table_name;

-- B. Cursor i màxim d'IDPAG de la taula acadèmica (sense mostrar
-- cap número de document o token); després de l'alta 2000001,
-- el cursor pot haver avançat per intents interromputs.
SELECT s.LAST_IDPAG AS last_reserved,
       (SELECT COALESCE(MAX(i.IDPAG),0) FROM web_dev.inscripcions i) AS max_enrollment_idpag,
       (SELECT COUNT(*) FROM web_dev.inscripcions i
        WHERE i.IDPAG=2000001 AND i.TIPUS_INSC='P') AS known_pack_components
FROM web_dev.idpag_sequence s WHERE s.ID=1;

-- C i E requereixen les tres taules PACK InnoDB.
-- D és només una consulta OPCIONAL per correlacionar intents
-- d'altres canals; si no existeix la taula UC106, OMITIR D.
-- No bloquejar un PACK per una taula UC106 absent.

-- C. Intents de PACK per estat, darreres 72 h; agregats, sense
-- REQUEST_HASH/ACADEMIC_KEY/PAYLOAD_HASH ni identificadors d'alumne.
SELECT CHANNEL, STATUS, COUNT(*) AS total,
       SUM(ID_INSC IS NULL) AS no_enrollment_link,
       SUM(IDPAG IS NOT NULL) AS reserved_idpag
FROM web_dev.uc107_enrollment_receipt
WHERE CHANNEL='PACK'
  AND CREATED_AT >= CURRENT_TIMESTAMP - INTERVAL 72 HOUR
GROUP BY CHANNEL, STATUS
ORDER BY STATUS;

-- D. NOMÉS SI EXISTEIX: journal operacional UC106 (CURS/USOC/TALLER).
-- Per PACK no és prerequisit; aquesta consulta és auxiliar i opcional.
-- ERROR_KIND és una classe tècnica, no el missatge SQL ni PII.
SELECT STATE,
       COALESCE(ERROR_KIND,'(sense error)') AS error_kind,
       COUNT(*) AS total,
       SUM(IDPAG IS NOT NULL) AS with_idpag,
       SUM(ID_INSC IS NOT NULL) AS with_enrollment
FROM web_dev.course_enrollment_attempt_journal
WHERE CREATED_AT >= CURRENT_TIMESTAMP - INTERVAL 72 HOUR
GROUP BY STATE, ERROR_KIND
ORDER BY STATE, ERROR_KIND;

-- E. L'únic PACK prèviament confirmat. Esperat: 2 cursos, 160 €,
-- 0 € pagats, 2 rebuts COMMITTED. No exposar noms, DNI ni hashes.
SELECT COUNT(*) AS components,
       COALESCE(SUM(A_PAGAR),0) AS total_due,
       COALESCE(SUM(PAGAMENT),0) AS total_paid
FROM web_dev.inscripcions
WHERE IDPAG=2000001 AND TIPUS_INSC='P';

SELECT STATUS, COUNT(*) AS total
FROM web_dev.uc107_enrollment_receipt
WHERE CHANNEL='PACK' AND IDPAG=2000001
GROUP BY STATUS;

-- Amb STATUS='STARTED' o 'ID_RESERVED' sense inscripció
-- cal revisar/reconciliar l'intent, NO eliminar-lo.
-- Si no hi ha rebuts pendents i la mateixa persona ja està matriculada
-- en IA 2026/11 o TSA 2026/12, UC107_EXISTING_ACTIVE_ENROLLMENT
-- és un bloqueig intencionat, no motiu per crear una matrícula nova.
-- Per discriminar causa exacta: error_log PHP, buscar
-- UC107_PACK_REVIEW_REQUIRED class=... reason=... code=...
-- (els markers apareixeran després de desplegar la branca diagnòstica).
