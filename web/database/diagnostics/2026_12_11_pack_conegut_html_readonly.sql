-- #2170: Inventari de només lectura. Executar a la BD WEB corresponent.
-- No inferir el canal de captació ni modificar inscripcions històriques.
SELECT TIPUS_INSC, CONEGUT, COUNT(*) AS TOTAL
FROM inscripcions
WHERE CONEGUT LIKE '%Tria una opció%'
   OR CONEGUT LIKE '%<span%'
GROUP BY TIPUS_INSC, CONEGUT
ORDER BY TOTAL DESC;
