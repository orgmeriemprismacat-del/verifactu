-- UC-118. Només lectura. Executar exclusivament contra WEB-DEV o TEST
-- (via phpMyAdmin), mai com a migració ni sense autorització d'entorn.
-- No conté INSERT/UPDATE/DELETE/ALTER ni dades personals.
-- Resultats a incorporar a la issue #887; cap evidència d'execució encara.

-- P01: versions i configuració efectiva de l'aïllament MySQL.
SELECT VERSION() AS mysql_version,
       @@SESSION.transaction_isolation AS current_connection_isolation,
       @@GLOBAL.transaction_isolation AS default_isolation,
       DATABASE() AS active_schema;

-- P02: les taules de matrícula i de tarifa han de ser InnoDB.
-- Un resultat absent o engine diferent de InnoDB impedeix activar la UC-118.
SELECT t.TABLE_NAME, t.ENGINE
FROM information_schema.TABLES AS t
WHERE t.TABLE_SCHEMA = DATABASE()
  AND t.TABLE_NAME IN (
      'respGrups', 'inscripcions', 'poblacions_validar',
      'group_enrollment_attempts', 'curs', 'preu', 'descomptes_grup'
  )
ORDER BY t.TABLE_NAME;

-- P03: índexs REALEMENT disponibles sobre preu i trams.
-- L'esquema candidat del 11/10 només tenia PK(ID) a descomptes_grup;
-- no assumir índexos o bloquejos de rang de l'entorn real.
SELECT s.TABLE_NAME, s.INDEX_NAME, s.NON_UNIQUE,
       GROUP_CONCAT(s.COLUMN_NAME ORDER BY s.SEQ_IN_INDEX SEPARATOR ', ') AS indexed_columns
FROM information_schema.STATISTICS AS s
WHERE s.TABLE_SCHEMA = DATABASE()
  AND s.TABLE_NAME IN ('curs', 'preu', 'descomptes_grup')
GROUP BY s.TABLE_NAME, s.INDEX_NAME, s.NON_UNIQUE
ORDER BY s.TABLE_NAME, s.INDEX_NAME;

-- P04: tarifes vigents agrupades per ID_PREU. Més d'una fila per ID_PREU
-- pot ser LEGÍTIMA (trams diferents), però cal revisar solapaments.
-- Només identifica les claus comercials; no consulta alumnes.
SELECT d.ID_PREU,
       COUNT(*) AS active_tier_count,
       MIN(d.NUM_ALUMN_MIN) AS min_members,
       MAX(d.NUM_ALUMN_MIN) AS max_start
FROM descomptes_grup AS d
WHERE d.DATAI <= CURRENT_TIMESTAMP
  AND (d.DATAF IS NULL OR d.DATAF >= CURRENT_TIMESTAMP)
GROUP BY d.ID_PREU
ORDER BY active_tier_count DESC, d.ID_PREU
LIMIT 50;

-- P05: dos trams vigents amb intervals de participants solapats
-- per al mateix ID_PREU (revisar CURS/MES: poden representar polítiques
-- diferenciades, NO esborrar ni actualitzar sense decisió comercial).
SELECT a.ID_PREU,
       a.ID AS first_tier_id, a.CURS AS first_course, a.MES AS first_edition,
       a.NUM_ALUMN_MIN AS first_min, a.NUM_ALUMN_MAX AS first_max,
       b.ID AS second_tier_id, b.CURS AS second_course, b.MES AS second_edition,
       b.NUM_ALUMN_MIN AS second_min, b.NUM_ALUMN_MAX AS second_max
FROM descomptes_grup AS a
INNER JOIN descomptes_grup AS b
  ON a.ID_PREU = b.ID_PREU
 AND a.ID < b.ID
 AND a.NUM_ALUMN_MIN <= CASE
       WHEN b.NUM_ALUMN_MAX IS NULL OR b.NUM_ALUMN_MAX = 0
       THEN 2147483647 ELSE b.NUM_ALUMN_MAX END
 AND b.NUM_ALUMN_MIN <= CASE
       WHEN a.NUM_ALUMN_MAX IS NULL OR a.NUM_ALUMN_MAX = 0
       THEN 2147483647 ELSE a.NUM_ALUMN_MAX END
WHERE a.DATAI <= CURRENT_TIMESTAMP
  AND (a.DATAF IS NULL OR a.DATAF >= CURRENT_TIMESTAMP)
  AND b.DATAI <= CURRENT_TIMESTAMP
  AND (b.DATAF IS NULL OR b.DATAF >= CURRENT_TIMESTAMP)
ORDER BY a.ID_PREU, a.ID, b.ID
LIMIT 50;

-- P06 manual de concurrència (NO EXECUTAT): fer dues connexions,
-- iniciar una alta UC118 transaccional a la primera i des de l'altra
-- intentar UPDATE d'una fila de preu i INSERT d'un tram amb el mateix
-- ID_PREU. Comprovar bloquejos, rollback, phantom, lock wait i reintents.
-- Abans de fer canvis de prova cal fer-ho en una BD disposable i
-- amb transaccions de prova controlades; AQUEST script no fa cap mutació.
