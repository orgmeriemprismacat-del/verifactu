-- UC-017/087: read-only preflight and postflight in the selected WEB schema.
-- No data values or individual identifiers are exported.
SELECT DATABASE() AS selected_database;
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('regal','inscripcions');
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT,
       CHARACTER_SET_NAME, COLLATION_NAME, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
  AND ((TABLE_NAME='regal' AND COLUMN_NAME IN ('NIFC','TIPUS_DOCUMENT_COMPRADOR','PAIS_EMISSOR_DOCUMENT_COMPRADOR'))
    OR (TABLE_NAME='inscripcions' AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')))
ORDER BY TABLE_NAME, ORDINAL_POSITION;
SELECT TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART, NON_UNIQUE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('regal','inscripcions')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;
SELECT COUNT(*) AS gift_rows, MAX(CHAR_LENGTH(NIFC)) AS max_buyer_document_length
FROM regal;
-- After authorized migration, compare schema against the captured preflight.
-- Keep historical metadata NULL; never infer country or type from NIFC.
