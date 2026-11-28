-- #2063: run after migration on each WEB database; read-only, no personal data.
SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version, @@session.sql_mode AS sql_mode;
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, CHARACTER_MAXIMUM_LENGTH, CHARACTER_SET_NAME, COLLATION_NAME, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
AND ((TABLE_NAME = 'regal' AND COLUMN_NAME IN ('CPC','POBLEC','PAIS_DOMICILI'))
OR (TABLE_NAME = 'inscripcions' AND COLUMN_NAME IN ('Codi_Postal','Poblacio','PAIS_DOMICILI'))
OR (TABLE_NAME IN ('poblacions','poblacions_validar') AND COLUMN_NAME IN ('CP','POBLE')))
ORDER BY TABLE_NAME, ORDINAL_POSITION;
-- Expected: regal CPC=50 (NOT NULL), POBLEC=150 utf8mb4 (NOT NULL),
-- inscripcions Codi_Postal=50 (NULL), Poblacio=150 utf8mb4 (NOT NULL).
-- PAIS_DOMICILI=CHAR(2), ascii/ascii_bin, NULL, both tables.
-- Catalogs remain CP=5, POBLE=150; no historical rows are backfilled.
