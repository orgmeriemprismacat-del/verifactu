-- UC-118 / UC-091: diagnostic focal de tarifes de grup (03/11/2026).
-- NOMES LECTURA; seleccionar manualment WEB-DEV a phpMyAdmin.
-- No executar com a migracio. Sense dades personals, sense escriptures.
-- URL: /descompte-curs-grup/acompanyar-infants-adolescents-perdues-dol
-- No s'inventa cap precedencia entre les regles TOTS i les especifiques.

-- 0. Verificar la BD seleccionada i el rellotge de les tarifes.
SELECT DATABASE() AS schema_checked, CURRENT_DATE() AS date_checked,
       CURRENT_TIMESTAMP() AS time_checked;

-- 1. El slug resol algun codi de curs actiu?
SELECT a.URL, i.CODI_CURS, i.ESTAT AS estat_informacio
FROM amigable AS a
JOIN informacio AS i ON i.ID_AMIGABLE = a.ID
WHERE a.URL = '/cursos/acompanyar-infants-adolescents-perdues-dol'
ORDER BY i.ESTAT DESC, i.CODI_CURS;

-- 2. Edicio inicial candidata. Reprodueix el cami del pas 2 per codis
-- de curs alfanumerics: primera edicio publica amb la finestra de +8 dies.
-- Nota: aquest pas legacy NO descarta ESTAT 0/T (la cotitzacio final si).
WITH mapped AS (
    SELECT DISTINCT i.CODI_CURS AS codi
    FROM amigable AS a
    JOIN informacio AS i ON i.ID_AMIGABLE = a.ID
    WHERE a.URL = '/cursos/acompanyar-infants-adolescents-perdues-dol'
      AND i.ESTAT = 1
), selected AS (
    SELECT c.CURS, c.ANY AS any_edicio, c.MES, c.HORES, c.ID_PREU,
           c.DATAI, c.DATAF, c.ESTAT, c.PUBLIC,
           ROW_NUMBER() OVER (PARTITION BY c.CURS ORDER BY c.ANY, c.MES) AS rn
    FROM curs AS c JOIN mapped AS m ON m.codi = c.CURS
    WHERE DATE_ADD(c.DATAI, INTERVAL 8 DAY) > CURRENT_DATE()
      AND c.PUBLIC = 1 AND c.CURS NOT LIKE '%JOR%'
      AND c.CURS NOT LIKE '%0%'
)
SELECT c.CURS, c.any_edicio, c.MES, c.HORES, c.ID_PREU,
       c.DATAI, c.ESTAT, p.IMPORT AS import_base,
       p.DATAI AS base_inici, p.DATAF AS base_fi,
       CASE WHEN p.ID IS NULL THEN 'SENSE_PREU_BASE'
            WHEN p.DATAI > CURRENT_TIMESTAMP()
              OR (p.DATAF IS NOT NULL AND p.DATAF < CURRENT_TIMESTAMP())
            THEN 'BASE_FORA_VIGENCIA'
            ELSE 'BASE_VIGENT' END AS diagnosi_base
FROM selected AS c
LEFT JOIN preu AS p ON p.ID = c.ID_PREU
WHERE c.rn = 1;

-- 3. Tots els trams ACTIUS per ID_PREU: quin CURS/MES cobreixen?
-- El pas 2 actual carrega tots els trams vigents amb el mateix ID_PREU,
-- encara que siguin d'altres cursos/edicions. Un solapament entre
-- abasts diferents pot causar fals positiu de 'ambiguous'.
WITH mapped AS (
    SELECT DISTINCT i.CODI_CURS AS codi
    FROM amigable AS a JOIN informacio AS i ON i.ID_AMIGABLE = a.ID
    WHERE a.URL = '/cursos/acompanyar-infants-adolescents-perdues-dol'
      AND i.ESTAT = 1
), selected AS (
    SELECT c.CURS, c.ANY AS any_edicio, c.MES, c.HORES, c.ID_PREU,
           ROW_NUMBER() OVER (PARTITION BY c.CURS ORDER BY c.ANY, c.MES) AS rn
    FROM curs AS c JOIN mapped AS m ON m.codi = c.CURS
    WHERE DATE_ADD(c.DATAI, INTERVAL 8 DAY) > CURRENT_DATE()
      AND c.PUBLIC = 1 AND c.CURS NOT LIKE '%JOR%'
      AND c.CURS NOT LIKE '%0%'
)
SELECT c.CURS AS curs_escollit, c.any_edicio, c.MES AS edicio_escollida,
       c.ID_PREU, c.HORES, d.ID AS id_tram,
       d.CURS AS tram_curs, d.MES AS tram_edicio,
       d.NUM_ALUMN_MIN, d.NUM_ALUMN_MAX, d.PREU,
       d.DATAI AS tram_inici, d.DATAF AS tram_fi,
       CASE WHEN d.ID IS NULL THEN 'SENSE_TRAMS_VIGENTS'
            WHEN (UPPER(d.CURS) = 'TOTS' OR UPPER(d.CURS) = UPPER(c.CURS)
                  OR d.CURS = CAST(c.HORES AS CHAR))
             AND (UPPER(d.MES) = 'TOTS' OR UPPER(d.MES) = UPPER(c.MES))
            THEN 'ABAST_APLICABLE'
            ELSE 'ABAST_ALIE_A_LA_CANDIDATA'
       END AS diagnosi_abast
FROM selected AS c
LEFT JOIN descomptes_grup AS d ON d.ID_PREU = c.ID_PREU
  AND d.DATAI <= CURRENT_TIMESTAMP()
  AND (d.DATAF IS NULL OR d.DATAF >= CURRENT_TIMESTAMP())
WHERE c.rn = 1
ORDER BY c.CURS, d.NUM_ALUMN_MIN, d.NUM_ALUMN_MAX, d.ID;

-- 4. Parelles de trams vigents que se solapen per participants.
-- NULL/0 a NUM_ALUMN_MAX vol dir interval obert; els extrems
-- son inclusius. Diferenciar si AMBDOS serien aplicables al
-- curs+edicio candidata o si l'error deriva d'abasts diferents.
WITH mapped AS (
    SELECT DISTINCT i.CODI_CURS AS codi
    FROM amigable AS a JOIN informacio AS i ON i.ID_AMIGABLE = a.ID
    WHERE a.URL = '/cursos/acompanyar-infants-adolescents-perdues-dol'
      AND i.ESTAT = 1
), selected AS (
    SELECT c.CURS, c.ANY AS any_edicio, c.MES, c.HORES, c.ID_PREU,
           ROW_NUMBER() OVER (PARTITION BY c.CURS ORDER BY c.ANY, c.MES) AS rn
    FROM curs AS c JOIN mapped AS m ON m.codi = c.CURS
    WHERE DATE_ADD(c.DATAI, INTERVAL 8 DAY) > CURRENT_DATE()
      AND c.PUBLIC = 1 AND c.CURS NOT LIKE '%JOR%'
      AND c.CURS NOT LIKE '%0%'
)
SELECT c.CURS AS curs_escollit, c.MES AS edicio_escollida, c.ID_PREU,
       a.ID AS tram_a, a.CURS AS curs_a, a.MES AS mes_a,
       a.NUM_ALUMN_MIN AS min_a, a.NUM_ALUMN_MAX AS max_a,
       b.ID AS tram_b, b.CURS AS curs_b, b.MES AS mes_b,
       b.NUM_ALUMN_MIN AS min_b, b.NUM_ALUMN_MAX AS max_b,
       CASE WHEN (UPPER(a.CURS)='TOTS' OR UPPER(a.CURS)=UPPER(c.CURS)
                         OR a.CURS=CAST(c.HORES AS CHAR))
                  AND (UPPER(a.MES)='TOTS' OR UPPER(a.MES)=UPPER(c.MES))
                  AND (UPPER(b.CURS)='TOTS' OR UPPER(b.CURS)=UPPER(c.CURS)
                         OR b.CURS=CAST(c.HORES AS CHAR))
                  AND (UPPER(b.MES)='TOTS' OR UPPER(b.MES)=UPPER(c.MES))
            THEN 'DOS_TRAMS_APLICABLES_VERIFICAR_AMBIGUITAT'
            ELSE 'SOLAPAMENT_ENTRE_ABASTS_REVISAR_LECTOR'
       END AS diagnosi_solapament
FROM selected AS c
JOIN descomptes_grup AS a ON a.ID_PREU = c.ID_PREU
JOIN descomptes_grup AS b ON b.ID_PREU = a.ID_PREU AND b.ID > a.ID
WHERE c.rn = 1
  AND a.DATAI <= CURRENT_TIMESTAMP()
  AND (a.DATAF IS NULL OR a.DATAF >= CURRENT_TIMESTAMP())
  AND b.DATAI <= CURRENT_TIMESTAMP()
  AND (b.DATAF IS NULL OR b.DATAF >= CURRENT_TIMESTAMP())
  AND a.NUM_ALUMN_MIN <= COALESCE(NULLIF(b.NUM_ALUMN_MAX, 0), 2147483647)
  AND b.NUM_ALUMN_MIN <= COALESCE(NULLIF(a.NUM_ALUMN_MAX, 0), 2147483647)
ORDER BY c.CURS, a.ID, b.ID;

-- El preu final requereix una edicio concreta i la quantitat real de
-- participants. Aquest script no substitueix validacio UC-091/UC-118.
