-- UC-107 · diagnòstic read-only de possibles matrícules duplicades
-- Executar només a WEB DEV/PRE amb permís SELECT, sense PII a la sortida.
-- NO és una prova d'irregularitat: canvis de curs, reingressos i històrics
-- poden justificar coincidències. No executar cap reparació automàtica.
-- La comparació preserva l'edició: ANY + MES + CURS, no IDPAG (compartible).
-- No implica que s'hagi aplicat cap migració.
SELECT
  COUNT(*) AS grups_amb_mes_d_una_alta,
  COALESCE(SUM(n_altes - 1), 0) AS files_addicionals_possibles
FROM (
  SELECT DNI, CURS, ANY, MES, COUNT(*) AS n_altes
  FROM inscripcions
  WHERE UPPER(TRIM(COALESCE(`INSC CURS`, ''))) IN ('0', '1')
    AND TRIM(COALESCE(DNI, '')) <> ''
  GROUP BY DNI, CURS, ANY, MES
  HAVING COUNT(*) > 1
) AS candidats;

-- Distribució agregada, sense DNI, correu, ID d'inscripció ni IDPAG.
-- Les coincidències entre estats diferents s'han de revisar manualment
-- abans de definir si dues altes són simultàniament vigents.
SELECT n_altes, COUNT(*) AS grups
FROM (
  SELECT DNI, CURS, ANY, MES, COUNT(*) AS n_altes
  FROM inscripcions
  WHERE UPPER(TRIM(COALESCE(`INSC CURS`, ''))) IN ('0', '1')
    AND TRIM(COALESCE(DNI, '')) <> ''
  GROUP BY DNI, CURS, ANY, MES
  HAVING COUNT(*) > 1
) AS candidats
GROUP BY n_altes
ORDER BY n_altes;
