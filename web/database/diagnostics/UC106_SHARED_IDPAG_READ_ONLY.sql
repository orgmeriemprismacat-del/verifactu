-- UC-106 · Inventari agregat d'IDPAG compartits abans del cutover PAY/SIF.
-- NOMÉS LECTURA: cap DDL, migració, UPDATE, DELETE o accés fiscal.
-- No mostra IDPAG, DNI ni altres dades de les persones.
-- Atenció: PACK/GRUP poden compartir IDPAG legítimament; no són errors
-- automàtics ni s'han de corregir sense traçar el canal i el titular.
-- Executar NOMÉS amb accés autoritzat en un entorn de consulta validat;
-- no s'ha executat durant la consolidació de la PR #933.

WITH per_idpag AS (
    SELECT
        IDPAG,
        COUNT(*) AS enrollment_rows,
        SUM(CASE WHEN `INSC CURS` IN ('0','1','M') THEN 1 ELSE 0 END) AS eligible_rows,
        SUM(CASE WHEN `INSC CURS` NOT IN ('0','1','M')
                   OR `INSC CURS` IS NULL THEN 1 ELSE 0 END) AS other_rows
    FROM inscripcions
    WHERE IDPAG IS NOT NULL AND IDPAG > 0
    GROUP BY IDPAG
    HAVING COUNT(*) > 1
)
SELECT
    CASE
        WHEN eligible_rows > 1 THEN 'MULTIPLE_ELIGIBLE'
        WHEN eligible_rows = 1 AND other_rows > 0 THEN 'ELIGIBLE_PLUS_INACTIVE'
        ELSE 'NO_ELIGIBLE'
    END AS shared_class,
    COUNT(*) AS shared_idpag_count,
    SUM(enrollment_rows) AS affected_enrollment_rows
FROM per_idpag
GROUP BY shared_class
ORDER BY shared_class;

-- RESULTAT NO CERTIFICA QUE SIGUIN CURS INDIVIDUALS.
-- Abans d'activar el lector nou: conciliar cada grup d'IDPAG amb la seva
-- operació comercial i ruta CURS/PACK/GRUP, sense assumir que un IDPAG
-- compartit es pot convertir silenciosament en una matrícula única.
