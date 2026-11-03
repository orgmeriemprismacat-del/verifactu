-- PROPOSTA, PENDENT D'APROVACIO COMERCIAL. NO EXECUTAR ENCARA.
-- Només WEB-DEV, després d'exportar/guardar les files originals de descomptes_grup.
-- El resultat de la consulta 2026-11-03 acredita ID 17, ID_PREU 4,
-- TOTS/TOTS, min 9, max NULL, preu 70.00, datai 2023-05-23 13:42:00.
-- L'original mostrava 5-9 persones (76 EUR) i >9 persones (70 EUR).
-- Els guards actuals interpreten els extrems com a inclusius; per tant
-- els 70 EUR han de començar al membre 10, NO al 9.
-- ATENCIO: l'ID_PREU 4 es pot reutilitzar en mes d'un curs.
-- NO executar sense revisar totes les edicions amb ID_PREU = 4.
-- Si descomptes_grup es MyISAM, la modificacio no es reversible amb ROLLBACK.

-- PRECHECK (NO MODIFICA RES)
SELECT DATABASE() AS esquema_actiu;
SELECT TABLE_NAME, ENGINE
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'descomptes_grup';
SELECT CURS, HORES, ID_PREU, COUNT(*) AS edicions
  FROM curs WHERE ID_PREU = 4
 GROUP BY CURS, HORES, ID_PREU
 ORDER BY CURS, HORES;
SELECT ID, ID_PREU, CURS, MES, NUM_ALUMN_MIN, NUM_ALUMN_MAX,
       PREU, DATAI, DATAF
  FROM descomptes_grup
 WHERE ID_PREU = 4
 ORDER BY NUM_ALUMN_MIN, ID;

-- CANVI PROPOSAT: DESCOMENTAR EXCLUSIVAMENT DESPRES D'APROVACIO.
-- El predicat exacte evita canvis si la fila/valor/entorn han variat.
-- UPDATE descomptes_grup
--    SET NUM_ALUMN_MIN = 10
--  WHERE DATABASE() = 'web_dev'
--    AND ID = 17
--    AND ID_PREU = 4
--    AND CURS = 'TOTS' AND MES = 'TOTS'
--    AND NUM_ALUMN_MIN = 9 AND NUM_ALUMN_MAX IS NULL
--    AND PREU = 70.00
--    AND DATAI = '2023-05-23 13:42:00'
--    AND DATAF IS NULL;
-- SELECT ROW_COUNT() AS files_modificades;  -- exigim exactament 1

-- POSTCHECK (NO MODIFICA RES)
SELECT ID, ID_PREU, CURS, MES, NUM_ALUMN_MIN, NUM_ALUMN_MAX,
       PREU, DATAI, DATAF
  FROM descomptes_grup
 WHERE ID_PREU = 4
 ORDER BY NUM_ALUMN_MIN, ID;
