-- UC-015 · Verificació manual de l'esquema allotjat, només lectura.
-- Executar a phpMyAdmin sobre WEB-DEV / WEB-PRE autoritzat, mai com a migració.
-- No inclou DNI, correus, noms, matrícules, secrets ni dades personals.
-- Les 6 definicions versionades fixen inscripcions.PAGAMENT DECIMAL(10,2)
-- DEFAULT '0.00', però això no acredita l'estat físic del hosting.
SELECT DATABASE() AS schema_consultat;

SELECT
    TABLE_SCHEMA, TABLE_NAME, COLUMN_NAME,
    DATA_TYPE, NUMERIC_PRECISION, NUMERIC_SCALE,
    IS_NULLABLE, COLUMN_DEFAULT, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'inscripcions'
  AND COLUMN_NAME IN ('A_PAGAR', 'PAGAMENT', 'IDPAG', 'TIPUS_INSC')
ORDER BY FIELD(COLUMN_NAME, 'A_PAGAR', 'PAGAMENT', 'IDPAG', 'TIPUS_INSC');

-- Interpretació:
-- PAGAMENT: decimal / 10 / 2 / DEFAULT 0.00 (la presentació pot ser '0.00');
-- A_PAGAR: decimal / 10 / 2 / IS_NULLABLE = NO.
-- Si falta la taula, alguna columna o el default és diferent, NO
-- modificar esquema automàticament ni habilitar el checkout.
-- Revisar el desfasament i documentar l'evidència abans d'E2E.
