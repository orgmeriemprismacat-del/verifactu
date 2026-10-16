-- UC-020d · inventari agregat promocions WEB, nomès lectura (16/10/2026)
-- No executat al hosting; només executar sobre un entorn i credencials aprovats.
-- No retorna codis, DNI, imports, IDs individuals ni dades de matrícules.
-- Validesa de dates: rellotge i timezone DE LA SESSIÓ MYSQL, no el navegador.
-- L'anàlisi del dump del 16/10 no demostra l'estat físic posterior del servidor.

SELECT DATABASE() AS schema_name,
       @@session.time_zone AS session_time_zone,
       CURRENT_TIMESTAMP AS session_now;

SELECT COUNT(*) AS promo_rows,
       COALESCE(SUM(CASE WHEN USED = 0 THEN 1 ELSE 0 END), 0) AS unused_rows,
       COALESCE(SUM(CASE WHEN USED = 1 THEN 1 ELSE 0 END), 0) AS used_rows,
       COALESCE(SUM(CASE WHEN CODI_DESCOMPTE LIKE '%#%' THEN 1 ELSE 0 END), 0) AS rows_with_hash_separator,
       COALESCE(SUM(CASE WHEN REGEXP_LIKE(CODI_DESCOMPTE,
                                '^[A-Za-z0-9_-]{1,25}$', 'c') THEN 1 ELSE 0 END), 0) AS supported_format_rows,
       COALESCE(SUM(CASE WHEN DATAI <= CURRENT_TIMESTAMP
                                AND DATAF >= CURRENT_TIMESTAMP THEN 1 ELSE 0 END), 0) AS valid_at_session_time,
       COALESCE(SUM(CASE WHEN USED = 0 AND DATAI <= CURRENT_TIMESTAMP
                                AND DATAF >= CURRENT_TIMESTAMP THEN 1 ELSE 0 END), 0) AS unused_and_valid_now,
       COALESCE(SUM(CASE WHEN USED = 0 AND DATAI <= CURRENT_TIMESTAMP
                                AND DATAF >= CURRENT_TIMESTAMP
                                AND REGEXP_LIKE(CODI_DESCOMPTE,
                                    '^[A-Za-z0-9_-]{1,25}$', 'c')
                         THEN 1 ELSE 0 END), 0) AS unused_valid_supported_format
FROM promocions;

-- La col·lació efectiva defineix quines cadenes són equivalents als efectes d'un índex.
-- No retornar la clau CODI_DESCOMPTE; únicament cardinalitats agregades.
SELECT COUNT(*) AS duplicate_code_groups,
       COALESCE(SUM(row_count - 1), 0) AS duplicate_extra_rows
FROM (
    SELECT COUNT(*) AS row_count
    FROM promocions
    GROUP BY CODI_DESCOMPTE
    HAVING COUNT(*) > 1
) AS repeated_codes;

-- Duplicats simultàniament elegibles temporalment que són crítics per a un claim nou.
SELECT COUNT(*) AS concurrently_valid_duplicate_code_groups
FROM (
    SELECT COUNT(*) AS row_count
    FROM promocions
    WHERE USED = 0
      AND DATAI <= CURRENT_TIMESTAMP
      AND DATAF >= CURRENT_TIMESTAMP
    GROUP BY CODI_DESCOMPTE
    HAVING COUNT(*) > 1
) AS concurrently_valid_codes;
