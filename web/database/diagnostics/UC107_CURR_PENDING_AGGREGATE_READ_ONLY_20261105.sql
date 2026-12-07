-- UC107 CURS / WEB-DEV: estat agregat, nomes lectura i sense dades personals.
-- No assumeix que un IDPAG concret encara existeix; no entra per GET/POST.
-- No inclou REQUEST_HASH, ACADEMIC_KEY, DNI, correus o tokens.
SELECT CHANNEL, STATUS, COUNT(*) AS rebuts,
       SUM(IDPAG IS NOT NULL) AS idpag_reservats,
       SUM(ID_INSC IS NOT NULL) AS amb_matricula,
       MIN(CREATED_AT) AS primer_rebut,
       MAX(UPDATED_AT) AS darrera_actualitzacio
FROM web_dev.uc107_enrollment_receipt
WHERE CHANNEL='CURS'
GROUP BY CHANNEL, STATUS
ORDER BY STATUS;

SELECT STATE, ERROR_KIND, COUNT(*) AS intents,
       SUM(IDPAG IS NOT NULL) AS amb_idpag,
       SUM(ID_INSC IS NOT NULL) AS amb_matricula,
       MIN(CREATED_AT) AS primer_intent,
       MAX(UPDATED_AT) AS darrera_actualitzacio
FROM web_dev.course_enrollment_attempt_journal
GROUP BY STATE, ERROR_KIND
ORDER BY STATE, ERROR_KIND;

-- Aquestes estadistiques no acrediten la identitat academica del cas.
-- No executar cap DELETE/UPDATE ni repetir POST per desbloquejar.
