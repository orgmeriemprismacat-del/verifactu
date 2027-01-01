-- Executar separadament a WEB PROD (web) i GESTIO PROD (gestio).
-- Són només claus, no files de negoci. No és un script d'INSERT.
-- Preferir missing-web-selects.sql generat pel cron, que contrasta els dos servidors.
SELECT ID FROM amigable ORDER BY ID;
SELECT ID FROM canonica ORDER BY ID;
SELECT ID FROM contingut ORDER BY ID;
SELECT id_Curs, `ANY`, MES, CURS FROM cursos ORDER BY id_Curs, `ANY`, MES, CURS;
SELECT ID FROM descomptes ORDER BY ID;
SELECT ID FROM festius_text ORDER BY ID;
SELECT id FROM festius_dates ORDER BY id;
SELECT ID FROM recent_titulat ORDER BY ID;
SELECT ID FROM reptes ORDER BY ID;
SELECT ID FROM inscripcions_reptes ORDER BY ID;
