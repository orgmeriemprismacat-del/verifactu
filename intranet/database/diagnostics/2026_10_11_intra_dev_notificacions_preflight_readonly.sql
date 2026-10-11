-- DIAGNOSTIC NOMES LECTURA: executar abans de crear les taules.
SELECT DATABASE() AS base_seleccionada, VERSION() AS mysql_version;
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME IN ('usuaris', 'notificacions', 'notificacions_usuaris')
ORDER BY TABLE_NAME;
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME='usuaris' AND COLUMN_NAME='ID';
-- ESPERAT: usuaris existeix i te ENGINE=InnoDB i ID INT NOT NULL;
-- notificacions i notificacions_usuaris encara NO existeixen.
-- Si hi ha taules de notificacions, aturar: no executar el CREATE altre cop.
